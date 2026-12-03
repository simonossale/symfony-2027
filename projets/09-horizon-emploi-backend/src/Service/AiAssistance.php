<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\Role;
use App\Enum\ServiceCode;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class AiAssistance
{
    public function __construct(
        private Connection $db,
        private Access $access,
        private ClockInterface $clock,
        private PlatformPolicy $policy,
        private CreditLedger $ledger,
        private Recruitment $recruitment,
        private AiProvider $provider,
    ) {
    }

    public function request(
        int $actor,
        string $reference,
        string $kind,
        ?int $resume = null,
        ?int $offer = null,
        ?int $application = null,
    ): int {
        if (!preg_match('/\A[A-Za-z0-9:_-]{1,100}\z/', $reference)) {
            throw new DomainViolation('Invalid analysis reference.');
        }

        return $this->db->transactional(function () use ($actor, $reference, $kind, $resume, $offer, $application): int {
            $role = $this->access->role($actor);
            $candidate = $role === Role::CANDIDATE ? $this->access->candidate($actor, lock: true) : null;
            if ($application !== null) {
                $target = $this->recruitment->application($application);
                if ($role === Role::RECRUITER) {
                    $this->access->recruiter($actor, $target);
                } elseif ($candidate !== (int) $target['candidate_id']) {
                    throw new AccessDeniedException('Analysis is outside this application scope.');
                }
                $resume ??= (int) $target['resume_id'];
                $offer ??= (int) $target['job_offer_id'];
                if ($resume !== (int) $target['resume_id'] || $offer !== (int) $target['job_offer_id']) {
                    throw new DomainViolation('Analysis targets must match the application.');
                }
            }
            $key = hash('sha256', $actor.':'.$reference);
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(905, hashtext(?))', [$key]);
            $existing = $this->db->fetchAssociative('SELECT id, kind, resume_id, job_offer_id, application_id FROM ai_analysis WHERE request_key=?', [$key]);
            if ($existing !== false) {
                $existingTargets = array_map(static fn ($id): ?int => $id === null ? null : (int) $id,
                    [$existing['resume_id'], $existing['job_offer_id'], $existing['application_id']]);
                if ($existing['kind'] !== $kind || $existingTargets !== [$resume, $offer, $application]) {
                    throw new DomainViolation('Conflicting analysis request.');
                }

                return (int) $existing['id'];
            }
            $now = $this->clock->now();
            $cost = 0;
            $tariff = null;
            $lots = [];
            if ($candidate !== null) {
                $service = ServiceCode::tryFrom($kind);
                $settings = $this->policy->read('candidate_ai', lock: true);
                if ($service === null || ($settings['enabled'] ?? false) !== true || ($settings['legally_approved'] ?? false) !== true
                    || !in_array($kind, $settings['services'] ?? [], true)) {
                    throw new DomainViolation('Candidate AI service is unavailable.');
                }
                if (($resume === null && in_array($kind, ['CV_ANALYSIS', 'CV_ADVICE', 'MATCH_FACTS'], true))
                    || ($offer === null && $kind === 'MATCH_FACTS')) {
                    throw new DomainViolation('This analysis requires a resume or job offer.');
                }
                if ($resume !== null && $this->db->fetchOne('SELECT id FROM resume WHERE id=? AND candidate_id=?', [$resume, $candidate]) === false) {
                    throw new AccessDeniedException('Resume belongs to another candidate.');
                }
                $price = $this->ledger->tariff($service, $now);
                $tariff = (int) $price['id'];
                $cost = (int) $price['credit_cost'];
                $lots = $this->ledger->universalLots($candidate, $cost, $now);
            } else {
                $this->validateAgency($actor, $role, $kind, $resume, $offer, $application, $now);
            }

            $id = (int) $this->db->fetchOne("INSERT INTO ai_analysis
                (requested_by, resume_id, job_offer_id, kind, status, request_key, input, created_at, application_id, tariff_id, charged_credits)
                VALUES (?, ?, ?, ?, 'PENDING', ?, '{}', ?, ?, ?, ?) RETURNING id",
                [$actor, $resume, $offer, $kind, $key, DateSql::timestamp($now), $application, $tariff, $cost]);
            $this->ledger->apply($lots, 'analysis:'.$key, $now, analysis: $id);

            return $id;
        });
    }

    /** The deterministic local provider may run in this transaction. */
    public function process(int $analysis): string
    {
        return $this->db->transactional(function () use ($analysis): string {
            $row = $this->analysis($analysis, lock: true);
            if (!in_array($row['status'], ['PENDING', 'RUNNING'], true)) {
                return $row['status'];
            }
            $attempt = (int) $this->db->fetchOne('SELECT COALESCE(MAX(attempt_no), 0)+1 FROM ai_usage WHERE analysis_id=?', [$analysis]);
            $response = $this->provider->analyze($row['kind'], [], $row['request_key'].':'.$attempt);
            $now = $this->clock->now();
            $this->db->insert('ai_usage', [
                'analysis_id' => $analysis, 'attempt_no' => $attempt, 'provider' => 'demo', 'model' => 'demo-v1',
                'input_tokens' => 0, 'output_tokens' => 0, 'cost_minor_estimate' => 0, 'currency' => 'EUR',
                'created_at' => DateSql::timestamp($now),
            ]);
            if ($response['outcome'] === 'retry' && $attempt < 3) {
                $this->db->update('ai_analysis', ['status' => 'RUNNING', 'error_code' => 'temporary_failure'], ['id' => $analysis]);

                return 'RUNNING';
            }
            $success = $response['outcome'] === 'success';
            $status = $success ? 'COMPLETED' : 'FAILED';
            $this->ledger->settle($analysis, $success, $now);
            $this->db->update('ai_analysis', [
                'status' => $status, 'completed_at' => DateSql::timestamp($now),
                'error_code' => $success ? null : 'provider_failure', 'result' => $success ? json_encode($response['result'], JSON_THROW_ON_ERROR) : null,
            ], ['id' => $analysis]);

            return $status;
        });
    }

    public function cancel(int $actor, int $analysis): void
    {
        $this->access->role($actor);
        $this->db->transactional(function () use ($actor, $analysis): void {
            $row = $this->analysis($analysis, lock: true);
            if ((int) $row['requested_by'] !== $actor) {
                throw new AccessDeniedException('Analysis belongs to another user.');
            }
            if ($row['status'] === 'CANCELLED') {
                return;
            }
            if (!in_array($row['status'], ['PENDING', 'RUNNING'], true)) {
                throw new DomainViolation('Analysis is already final.');
            }
            $now = $this->clock->now();
            $this->ledger->settle($analysis, false, $now);
            $this->db->update('ai_analysis', ['status' => 'CANCELLED', 'completed_at' => DateSql::timestamp($now)], ['id' => $analysis]);
        });
    }

    public function review(int $actor, int $analysis): array
    {
        $role = $this->access->role($actor);
        if ($role === Role::CANDIDATE) {
            throw new AccessDeniedException('A human staff reviewer is required.');
        }

        return $this->db->transactional(function () use ($actor, $analysis, $role): array {
            $row = $this->analysis($analysis, lock: true);
            if ($role === Role::RECRUITER && (int) $row['requested_by'] !== $actor) {
                throw new AccessDeniedException('Analysis is outside this recruiter scope.');
            }
            if ($row['status'] !== 'COMPLETED') {
                throw new DomainViolation('Only a completed analysis can be reviewed.');
            }
            if ($row['reviewed_at'] === null) {
                $this->db->update('ai_analysis', ['reviewed_by' => $actor, 'reviewed_at' => DateSql::timestamp($this->clock->now())], ['id' => $analysis]);
            }

            return json_decode($row['result'], true, flags: JSON_THROW_ON_ERROR);
        });
    }

    public function result(int $actor, int $analysis): array
    {
        $this->access->role($actor);
        $row = $this->analysis($analysis);
        if ((int) $row['requested_by'] !== $actor) {
            throw new AccessDeniedException('Analysis belongs to another user.');
        }

        return ['status' => $row['status'], 'result' => $row['reviewed_at'] === null ? null
            : json_decode($row['result'], true, flags: JSON_THROW_ON_ERROR)];
    }

    private function validateAgency(int $actor, Role $role, string $kind, ?int $resume, ?int $offer, ?int $application, \DateTimeImmutable $now): void
    {
        $settings = $this->policy->read('agency_ai', lock: true);
        $allowed = $role === Role::RECRUITER ? ['OFFER_DRAFT', 'EMAIL_DRAFT', 'CV_SUMMARY', 'INTERVIEW_GUIDE'] : ['REPORT', 'STATISTICS'];
        if (($settings['enabled'] ?? false) !== true || !in_array($kind, $allowed, true)
            || ($resume !== null && $application === null) || ($kind === 'CV_SUMMARY' && $application === null)
            || ($role === Role::ADMIN && ($resume !== null || $offer !== null || $application !== null))) {
            throw new DomainViolation('Agency AI service or request scope is unavailable.');
        }
        if ($offer !== null && $this->db->fetchOne('SELECT id FROM job_offer WHERE id=? AND responsible_recruiter_id=?', [$offer, $actor]) === false) {
            throw new AccessDeniedException('Offer is outside this recruiter scope.');
        }
        $this->db->executeQuery('SELECT pg_advisory_xact_lock(906, 1)');
        $start = $now->setTimezone(new \DateTimeZone('UTC'))->setTime(0, 0);
        $today = (int) $this->db->fetchOne('SELECT count(*) FROM ai_analysis a JOIN app_user u ON u.id=a.requested_by
            WHERE u.role IN (\'ADMIN\', \'RECRUITER\') AND a.created_at>=? AND a.created_at<?',
            [DateSql::timestamp($start), DateSql::timestamp($start->modify('+1 day'))]);
        if ($today >= $settings['daily_limit']) {
            throw new DomainViolation('Agency AI daily limit reached.');
        }
    }

    private function analysis(int $id, bool $lock = false): array
    {
        return $this->db->fetchAssociative('SELECT * FROM ai_analysis WHERE id=?'.($lock ? ' FOR UPDATE' : ''), [$id])
            ?: throw new DomainViolation('Unknown analysis.');
    }
}
