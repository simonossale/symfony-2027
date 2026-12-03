<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\InterviewMode;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

final readonly class Interviews
{
    public function __construct(
        private Connection $db,
        private Recruitment $recruitment,
        private Access $access,
        private ClockInterface $clock,
        private Notifications $notifications,
    ) {
    }

    public function schedule(
        int $actor,
        int $application,
        \DateTimeImmutable $start,
        int $minutes,
        InterviewMode $mode,
        string $location,
        ?int $interview = null,
    ): int {
        return $this->db->transactional(function () use ($actor, $application, $start, $minutes, $mode, $location, $interview): int {
            $row = $this->recruitment->application($application, lock: true);
            $this->access->recruiter($actor, $row);
            $this->db->fetchOne('SELECT id FROM app_user WHERE id=? FOR NO KEY UPDATE', [$actor]);
            $now = $this->clock->now();
            if ($start <= $now || $minutes < 1 || $minutes > 1440 || trim($location) === ''
                || !in_array($row['status'], ['IN_REVIEW', 'SHORTLISTED'], true)) {
                throw new DomainViolation('Interview needs an active review, a future time and a valid duration and location.');
            }
            $from = DateSql::timestamp($start);
            $to = DateSql::timestamp($start->modify('+'.$minutes.' minutes'));
            $overlap = $this->db->fetchOne("SELECT id FROM interview WHERE recruiter_id=? AND status='SCHEDULED'
                AND scheduled_at < ? AND scheduled_at + duration_minutes * interval '1 minute' > ?
                AND id IS DISTINCT FROM CAST(? AS bigint)", [$actor, $to, $from, $interview]);
            if ($overlap !== false) {
                throw new DomainViolation('The recruiter has an overlapping interview.');
            }
            if ($interview === null) {
                $interview = (int) $this->db->fetchOne("INSERT INTO interview
                    (application_id, recruiter_id, scheduled_at, duration_minutes, mode, location_or_url, status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, 'SCHEDULED', ?) RETURNING id",
                    [$application, $actor, $from, $minutes, $mode->value, $location, DateSql::timestamp($now)]);
            } elseif ($this->db->executeStatement("UPDATE interview SET scheduled_at=?, duration_minutes=?, mode=?, location_or_url=?
                WHERE id=? AND application_id=? AND recruiter_id=? AND status='SCHEDULED'",
                [$from, $minutes, $mode->value, $location, $interview, $application, $actor]) !== 1) {
                throw new DomainViolation('Interview cannot be rescheduled.');
            }
            $this->notifications->enqueue((int) $row['candidate_user_id'], 'interview:'.$interview.':'.$from.':'.$minutes.':'.$mode->value.':'.$location,
                'INTERVIEW', 'Entretien planifié', 'Consultez les détails de votre rendez-vous.');

            return $interview;
        });
    }

    public function finish(int $actor, int $application, int $interview, bool $completed): void
    {
        $this->db->transactional(function () use ($actor, $application, $interview, $completed): void {
            $row = $this->recruitment->application($application, lock: true);
            $this->access->recruiter($actor, $row);
            $status = $completed ? 'COMPLETED' : 'CANCELLED';
            $sql = "UPDATE interview SET status=? WHERE id=? AND application_id=? AND recruiter_id=? AND status='SCHEDULED'";
            $params = [$status, $interview, $application, $actor];
            if ($completed) {
                $sql .= ' AND scheduled_at <= ?';
                $params[] = DateSql::timestamp($this->clock->now());
            }
            if ($this->db->executeStatement($sql, $params) !== 1) {
                throw new DomainViolation('Interview transition is unavailable.');
            }
            $this->notifications->enqueue((int) $row['candidate_user_id'], 'interview:'.$interview.':'.$status,
                'INTERVIEW', 'Entretien mis à jour', 'Consultez le statut de votre rendez-vous.');
        });
    }

    public function candidateAppointments(int $actor): array
    {
        return $this->db->fetchAllAssociative('SELECT i.id, i.application_id, i.scheduled_at, i.duration_minutes, i.mode, i.location_or_url, i.status
            FROM interview i JOIN application a ON a.id=i.application_id WHERE a.candidate_id=? ORDER BY i.scheduled_at, i.id',
            [$this->access->candidate($actor)]);
    }

    public function reminders(): int
    {
        return $this->db->transactional(function (): int {
            $now = $this->clock->now();
            $rows = $this->db->fetchAllAssociative(<<<'SQL'
                SELECT c.user_id, reminder.event FROM interview i
                JOIN application a ON a.id=i.application_id JOIN candidate_profile c ON c.id=a.candidate_id
                CROSS JOIN LATERAL (SELECT concat('reminder:', i.id, ':', extract(epoch FROM i.scheduled_at)) AS event) reminder
                WHERE i.status='SCHEDULED' AND i.scheduled_at>? AND i.scheduled_at<=?
                    AND NOT EXISTS (SELECT FROM notification n WHERE n.event_key =
                        encode(sha256(convert_to(c.user_id::text || ':' || reminder.event, 'UTF8')), 'hex'))
                ORDER BY i.id LIMIT 500 FOR SHARE OF i SKIP LOCKED
                SQL, [DateSql::timestamp($now), DateSql::timestamp($now->modify('+24 hours'))]);
            $count = 0;
            foreach ($rows as $row) {
                $count += (int) ($this->notifications->enqueue((int) $row['user_id'], $row['event'],
                    'INTERVIEW_REMINDER', 'Rappel d’entretien', 'Un entretien est prévu dans les prochaines 24 heures.') !== null);
            }

            return $count;
        });
    }
}
