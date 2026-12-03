<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AiAnalysis;
use App\Entity\AiUsage;
use App\Entity\Application;
use App\Entity\JobOffer;
use App\Entity\Resume;
use App\Entity\User;
use App\Enum\AnalysisStatus;
use App\Enum\Role;
use App\Enum\ServiceCode;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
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
        private OrmTransaction $transaction,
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

        $record = $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $reference, $kind, $resume, $offer, $application): AiAnalysis {
            $role = $this->access->role($actor);
            $candidate = $role === Role::CANDIDATE ? $this->access->candidate($actor, lock: true) : null;
            if ($application !== null) {
                $target = $this->recruitment->application($application);
                if ($role === Role::RECRUITER) {
                    $this->access->recruiter($actor, (int) $target['responsible_recruiter_id']);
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

                return $em->find(AiAnalysis::class, (int) $existing['id']);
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
                $tariff = $this->ledger->tariff($em, $service, $now);
                $cost = $tariff->getCreditCost();
                $lots = $this->ledger->universalLots($em, $candidate, $cost, $now);
            } else {
                $this->validateAgency($actor, $role, $kind, $resume, $offer, $application, $now);
            }

            $record = new AiAnalysis($em->getReference(User::class, $actor), $kind, AnalysisStatus::PENDING, $key, [], $now, $cost,
                resume: $resume === null ? null : $em->getReference(Resume::class, $resume),
                jobOffer: $offer === null ? null : $em->getReference(JobOffer::class, $offer),
                application: $application === null ? null : $em->getReference(Application::class, $application), tariff: $tariff);
            $em->persist($record);
            $this->ledger->apply($em, $lots, 'analysis:'.$key, $now, $record);

            return $record;
        });

        return $record->getId();
    }

    /** The deterministic local provider may run in this transaction. */
    public function process(int $analysis): string
    {
        return $this->transaction->run(function (EntityManagerInterface $em) use ($analysis): string {
            $record = $this->lockedAnalysis($em, $analysis);
            if (!in_array($record->getStatus(), [AnalysisStatus::PENDING, AnalysisStatus::RUNNING], true)) {
                return $record->getStatus()->value;
            }
            $record->start();
            $attempt = (int) $this->db->fetchOne('SELECT COALESCE(MAX(attempt_no), 0)+1 FROM ai_usage WHERE analysis_id=?', [$analysis]);
            $response = $this->provider->analyze($record->getKind(), [], $record->getRequestKey().':'.$attempt);
            $now = $this->clock->now();
            $em->persist(new AiUsage($record, $attempt, 'demo', 'demo-v1', $now, 0, 0, 0, 'EUR'));
            if ($response['outcome'] === 'retry' && $attempt < 3) {
                $record->recordRetry('temporary_failure');

                return $record->getStatus()->value;
            }
            $success = $response['outcome'] === 'success';
            $this->ledger->settle($em, $analysis, $success, $now);
            if ($success) {
                $record->complete($response['result'], $now);
            } else {
                $record->fail('provider_failure', $now);
            }

            return $record->getStatus()->value;
        });
    }

    public function cancel(int $actor, int $analysis): void
    {
        $this->access->role($actor);
        $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $analysis): void {
            $record = $this->lockedAnalysis($em, $analysis);
            if ($record->getRequestedBy()->getId() !== $actor) {
                throw new AccessDeniedException('Analysis belongs to another user.');
            }
            if ($record->getStatus() === AnalysisStatus::CANCELLED) {
                return;
            }
            $now = $this->clock->now();
            $record->cancel($now);
            $this->ledger->settle($em, $analysis, false, $now);
        });
    }

    public function review(int $actor, int $analysis): array
    {
        $role = $this->access->role($actor);
        if ($role === Role::CANDIDATE) {
            throw new AccessDeniedException('A human staff reviewer is required.');
        }

        return $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $analysis, $role): array {
            $record = $this->lockedAnalysis($em, $analysis);
            if ($role === Role::RECRUITER && $record->getRequestedBy()->getId() !== $actor) {
                throw new AccessDeniedException('Analysis is outside this recruiter scope.');
            }
            $record->review($em->find(User::class, $actor, LockMode::PESSIMISTIC_READ), $this->clock->now());

            return $record->getReviewedResult();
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

    private function lockedAnalysis(EntityManagerInterface $em, int $id): AiAnalysis
    {
        return $em->find(AiAnalysis::class, $id, LockMode::PESSIMISTIC_WRITE)
            ?? throw new DomainViolation('Unknown analysis.');
    }

    private function analysis(int $id): array
    {
        return $this->db->fetchAssociative('SELECT requested_by, status, reviewed_at, result FROM ai_analysis WHERE id=?', [$id])
            ?: throw new DomainViolation('Unknown analysis.');
    }
}
