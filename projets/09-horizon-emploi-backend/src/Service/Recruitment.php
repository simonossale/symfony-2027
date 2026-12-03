<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\ApplicationStatus;
use App\Enum\Role;
use App\Enum\ServiceCode;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Workflow\WorkflowInterface;

final readonly class Recruitment
{
    public function __construct(
        private Connection $db,
        private Access $access,
        private ClockInterface $clock,
        private CreditLedger $ledger,
        private PlatformPolicy $policy,
        private Notifications $notifications,
        #[Autowire(service: 'state_machine.application')] private WorkflowInterface $workflow,
    ) {
    }

    public function submit(int $actor, int $offer, int $resume, ?string $letter = null): int
    {
        return $this->db->transactional(function () use ($actor, $offer, $resume, $letter): int {
            $candidate = $this->access->candidate($actor, lock: true);
            $key = hash('sha256', 'application:'.$candidate.':'.$offer);
            $existing = $this->db->fetchAssociative('SELECT id, resume_id, cover_letter FROM application WHERE submission_key=?', [$key]);
            if ($existing !== false) {
                if ((int) $existing['resume_id'] !== $resume || $existing['cover_letter'] !== $letter) {
                    throw new DomainViolation('A different application already exists for this offer.');
                }

                return (int) $existing['id'];
            }
            $now = $this->clock->now();
            $time = DateSql::timestamp($now);
            $job = $this->db->fetchOne(<<<'SQL'
                SELECT j.id FROM job_offer j JOIN company c ON c.id=j.company_id AND c.is_active
                JOIN category category ON category.id=j.category_id AND category.is_active
                JOIN app_user recruiter ON recruiter.id=j.responsible_recruiter_id AND recruiter.is_active
                WHERE j.id=? AND j.external_source_id IS NULL AND j.status='PUBLISHED' AND j.deadline_at>?
                FOR SHARE OF j, c, category, recruiter
                SQL, [$offer, $time]);
            if ($job === false || $this->db->fetchOne('SELECT id FROM resume WHERE id=? AND candidate_id=?
                AND archived_at IS NULL FOR SHARE', [$resume, $candidate]) === false) {
                throw new DomainViolation('An open internal offer and a current resume of the candidate are required.');
            }

            $lots = [];
            $tariff = null;
            $cost = 0;
            $free = $this->ledger->freeLot($candidate, $now);
            if ($free !== null) {
                $lots = [$free => 1];
            } elseif ($this->policy->allows('application_fees', lock: true)) {
                $price = $this->ledger->tariff(ServiceCode::APPLICATION_EXTRA, $now);
                $tariff = (int) $price['id'];
                $cost = (int) $price['credit_cost'];
                $lots = $this->ledger->universalLots($candidate, $cost, $now);
            }

            $id = (int) $this->db->fetchOne("INSERT INTO application
                (candidate_id, job_offer_id, resume_id, cover_letter, status, submitted_at, updated_at, submission_key, tariff_id, charged_credits)
                VALUES (?, ?, ?, ?, 'SUBMITTED', ?, ?, ?, ?, ?) RETURNING id",
                [$candidate, $offer, $resume, $letter, $time, $time, $key, $tariff, $cost]);
            $this->ledger->apply($lots, $key, $now, application: $id);
            $this->recordStatus($id, $actor, null, ApplicationStatus::SUBMITTED->value, $time);
            $this->notifications->enqueue($actor, 'application:'.$id.':submitted', 'APPLICATION_STATUS',
                'Candidature déposée', 'Votre candidature a été enregistrée.');

            return $id;
        });
    }

    public function transition(int $actor, int $application, string $transition, ?string $internalReason = null): void
    {
        $this->db->transactional(function () use ($actor, $application, $transition, $internalReason): void {
            $row = $this->application($application, lock: true);
            if ($transition === 'withdraw') {
                $this->requireOwner($actor, $row);
                if ($internalReason !== null) {
                    throw new AccessDeniedException('Internal notes require the responsible recruiter.');
                }
            } else {
                $this->access->recruiter($actor, $row);
            }
            $status = new WorkflowStatus($row['status']);
            if (!$this->workflow->can($status, $transition)) {
                throw new DomainViolation('Application transition is unavailable.');
            }
            $this->workflow->apply($status, $transition);
            $now = DateSql::timestamp($this->clock->now());
            $this->db->update('application', ['status' => $status->status, 'updated_at' => $now], ['id' => $application]);
            $this->recordStatus($application, $actor, $row['status'], $status->status, $now);
            if ($internalReason !== null && trim($internalReason) !== '') {
                $this->insertNote($application, $actor, trim($internalReason), $now);
            }
            if (in_array($status->status, ['ACCEPTED', 'REJECTED', 'WITHDRAWN'], true)) {
                $this->db->executeStatement("UPDATE interview SET status='CANCELLED' WHERE application_id=? AND status='SCHEDULED'", [$application]);
            }
            $this->notifications->enqueue((int) $row['candidate_user_id'], 'application:'.$application.':'.$status->status,
                'APPLICATION_STATUS', 'Candidature mise à jour', 'Le statut de votre candidature a changé.');
        });
    }

    public function note(int $actor, int $application, string $note): void
    {
        if (trim($note) === '') {
            throw new DomainViolation('An internal note cannot be empty.');
        }
        $this->db->transactional(function () use ($actor, $application, $note): void {
            $this->access->recruiter($actor, $this->application($application, lock: true));
            $this->insertNote($application, $actor, trim($note), DateSql::timestamp($this->clock->now()));
        });
    }

    public function history(int $actor, int $application): array
    {
        $row = $this->application($application);
        if ($this->access->role($actor) === Role::CANDIDATE) {
            $this->requireOwner($actor, $row);
            $activities = $this->db->fetchAllAssociative("SELECT type, previous_status, new_status, created_at
                FROM application_activity WHERE application_id=? AND visibility='CANDIDATE' AND type='STATUS_CHANGE'
                ORDER BY created_at, id", [$application]);
        } else {
            $this->access->recruiter($actor, $row);
            $activities = $this->db->fetchAllAssociative('SELECT type, message, previous_status, new_status, created_at
                FROM application_activity WHERE application_id=? ORDER BY created_at, id', [$application]);
        }

        return ['status' => $row['status'], 'activities' => $activities];
    }

    public function notify(int $recruiter, int $application, string $reference, string $subject, string $body): ?int
    {
        return $this->db->transactional(function () use ($recruiter, $application, $reference, $subject, $body): ?int {
            $row = $this->application($application, lock: true);
            $this->access->recruiter($recruiter, $row);
            if (trim($subject) === '' || mb_strlen($subject) > 200 || trim($body) === '' || trim($reference) === '') {
                throw new DomainViolation('Notification reference, subject and body are required.');
            }

            return $this->notifications->enqueue((int) $row['candidate_user_id'], 'manual:'.$application.':'.$reference, 'RECRUITER_MESSAGE', $subject, $body);
        });
    }

    public function forCandidate(int $actor): array
    {
        return $this->db->fetchAllAssociative('SELECT a.id, a.status, a.submitted_at, j.title, j.slug
            FROM application a JOIN job_offer j ON j.id=a.job_offer_id WHERE a.candidate_id=?
            ORDER BY a.submitted_at DESC, a.id DESC', [$this->access->candidate($actor)]);
    }

    public function forRecruiter(int $actor, ?ApplicationStatus $status = null): array
    {
        $this->access->requireRole($actor, Role::RECRUITER);

        return $this->db->fetchAllAssociative('SELECT a.id, a.status, a.submitted_at, u.first_name, u.last_name, j.title
            FROM application a JOIN job_offer j ON j.id=a.job_offer_id
            JOIN candidate_profile c ON c.id=a.candidate_id JOIN app_user u ON u.id=c.user_id
            WHERE j.responsible_recruiter_id=? AND (CAST(? AS varchar) IS NULL OR a.status=?)
            ORDER BY a.submitted_at DESC, a.id DESC', [$actor, $status?->value, $status?->value]);
    }

    public function application(int $id, bool $lock = false): array
    {
        $sql = 'SELECT a.*, j.responsible_recruiter_id, c.user_id AS candidate_user_id
            FROM application a JOIN job_offer j ON j.id=a.job_offer_id JOIN candidate_profile c ON c.id=a.candidate_id WHERE a.id=?';

        return $this->db->fetchAssociative($sql.($lock ? ' FOR UPDATE OF a' : ''), [$id])
            ?: throw new DomainViolation('Unknown application.');
    }

    private function requireOwner(int $actor, array $application): void
    {
        if ($this->access->candidate($actor) !== (int) $application['candidate_id']) {
            throw new AccessDeniedException('Application belongs to another candidate.');
        }
    }

    private function recordStatus(int $application, int $actor, ?string $before, string $after, string $at): void
    {
        $this->db->insert('application_activity', [
            'application_id' => $application, 'actor_id' => $actor, 'type' => 'STATUS_CHANGE', 'visibility' => 'CANDIDATE',
            'previous_status' => $before, 'new_status' => $after, 'created_at' => $at,
        ]);
    }

    private function insertNote(int $application, int $actor, string $note, string $at): void
    {
        $this->db->insert('application_activity', [
            'application_id' => $application, 'actor_id' => $actor, 'type' => 'NOTE', 'visibility' => 'INTERNAL',
            'message' => $note, 'created_at' => $at,
        ]);
    }
}
