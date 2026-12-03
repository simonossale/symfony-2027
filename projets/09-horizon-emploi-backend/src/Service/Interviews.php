<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Application;
use App\Entity\Interview;
use App\Entity\User;
use App\Enum\ApplicationStatus;
use App\Enum\InterviewMode;
use App\Enum\InterviewStatus;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class Interviews
{
    public function __construct(
        private Connection $db,
        private OrmTransaction $transaction,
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
        $record = $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $application, $start, $minutes, $mode, $location, $interview): Interview {
            $applicationRecord = $this->scopedApplication($em, $actor, $application);
            $this->db->fetchOne('SELECT id FROM app_user WHERE id=? FOR NO KEY UPDATE', [$actor]);
            $now = $this->clock->now();
            if (!in_array($applicationRecord->getStatus(), [ApplicationStatus::IN_REVIEW, ApplicationStatus::SHORTLISTED], true)) {
                throw new DomainViolation('Interview needs an active review.');
            }
            if ($interview === null) {
                $record = new Interview($applicationRecord, $em->getReference(User::class, $actor), $start, $minutes,
                    $mode, $location, InterviewStatus::SCHEDULED, $now);
                $em->persist($record);
            } else {
                $record = $em->find(Interview::class, $interview, LockMode::PESSIMISTIC_WRITE);
                if ($record === null || $record->getApplication() !== $applicationRecord || $record->getRecruiter()->getId() !== $actor) {
                    throw new DomainViolation('Interview cannot be rescheduled.');
                }
                $record->reschedule($start, $minutes, $mode, $location, $now);
            }
            $from = DateSql::timestamp($start);
            $to = DateSql::timestamp($start->setTimezone(new \DateTimeZone('UTC'))->modify('+'.$minutes.' minutes'));
            $overlap = $this->db->fetchOne("SELECT id FROM interview WHERE recruiter_id=? AND status='SCHEDULED'
                AND scheduled_at < ? AND scheduled_at + duration_minutes * interval '1 minute' > ?
                AND id IS DISTINCT FROM CAST(? AS bigint)", [$actor, $to, $from, $interview]);
            if ($overlap !== false) {
                throw new DomainViolation('The recruiter has an overlapping interview.');
            }
            $em->flush();
            $this->notifications->enqueue($applicationRecord->getCandidate()->getUser()->getId(),
                'interview:'.$record->getId().':'.$from.':'.$minutes.':'.$mode->value.':'.$location,
                'INTERVIEW', 'Entretien planifié', 'Consultez les détails de votre rendez-vous.');

            return $record;
        });

        return $record->getId();
    }

    public function finish(int $actor, int $application, int $interview, bool $completed): void
    {
        $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $application, $interview, $completed): void {
            $record = $this->scopedApplication($em, $actor, $application);
            $appointment = $em->find(Interview::class, $interview, LockMode::PESSIMISTIC_WRITE);
            if ($appointment === null || $appointment->getApplication() !== $record || $appointment->getRecruiter()->getId() !== $actor) {
                throw new DomainViolation('Interview transition is unavailable.');
            }
            $completed ? $appointment->complete($this->clock->now()) : $appointment->cancel();
            $this->notifications->enqueue($record->getCandidate()->getUser()->getId(), 'interview:'.$interview.':'.$appointment->getStatus()->value,
                'INTERVIEW', 'Entretien mis à jour', 'Consultez le statut de votre rendez-vous.');
        });
    }

    private function scopedApplication(EntityManagerInterface $em, int $actor, int $id): Application
    {
        $application = $em->find(Application::class, $id, LockMode::PESSIMISTIC_WRITE)
            ?? throw new DomainViolation('Unknown application.');
        $this->access->recruiter($actor, $application->getJobOffer()->getResponsibleRecruiter()?->getId());

        return $application;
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
