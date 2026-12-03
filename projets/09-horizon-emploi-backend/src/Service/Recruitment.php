<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Application;
use App\Entity\ApplicationActivity;
use App\Entity\CandidateProfile;
use App\Entity\Interview;
use App\Entity\JobOffer;
use App\Entity\Resume;
use App\Entity\User;
use App\Enum\ActivityType;
use App\Enum\ActivityVisibility;
use App\Enum\ApplicationStatus;
use App\Enum\InterviewStatus;
use App\Enum\Role;
use App\Enum\ServiceCode;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class Recruitment
{
    public function __construct(
        private Connection $db,
        private Access $access,
        private ClockInterface $clock,
        private CreditLedger $ledger,
        private PlatformPolicy $policy,
        private Notifications $notifications,
        private OrmTransaction $transaction,
    ) {
    }

    public function submit(int $actor, int $offer, int $resume, ?string $letter = null): int
    {
        return $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $offer, $resume, $letter): int {
            $candidate = $this->access->candidate($actor, lock: true);
            $key = hash('sha256', 'application:'.$candidate.':'.$offer);
            $existing = $em->getRepository(Application::class)->findOneBy(['submissionKey' => $key]);
            if ($existing !== null) {
                if ($existing->getResume()->getId() !== $resume || $existing->getCoverLetter() !== $letter) {
                    throw new DomainViolation('A different application already exists for this offer.');
                }

                return $existing->getId();
            }

            $now = $this->clock->now();
            $job = $em->find(JobOffer::class, $offer, LockMode::PESSIMISTIC_READ);
            if ($job !== null && $job->getExternalSource() === null) {
                $em->refresh($job->getCompany(), LockMode::PESSIMISTIC_READ);
                $em->refresh($job->getCategory(), LockMode::PESSIMISTIC_READ);
                $em->refresh($job->getResponsibleRecruiter(), LockMode::PESSIMISTIC_READ);
            }
            $document = $em->find(Resume::class, $resume, LockMode::PESSIMISTIC_READ);
            if ($job?->acceptsApplications($now) !== true || $document === null
                || $document->getCandidate()->getId() !== $candidate || $document->getArchivedAt() !== null) {
                throw new DomainViolation('An open internal offer and a current resume of the candidate are required.');
            }

            $lots = [];
            $tariff = null;
            $cost = 0;
            $free = $this->ledger->freeLot($em, $candidate, $now);
            if ($free !== null) {
                $lots = [[$free, 1]];
            } elseif ($this->policy->allows('application_fees', lock: true)) {
                $tariff = $this->ledger->tariff($em, ServiceCode::APPLICATION_EXTRA, $now);
                $cost = $tariff->getCreditCost();
                $lots = $this->ledger->universalLots($em, $candidate, $cost, $now);
            }

            $record = new Application($em->getReference(CandidateProfile::class, $candidate), $job, $document,
                ApplicationStatus::SUBMITTED, $now, $now, $key, $cost, $letter, $tariff);
            $em->persist($record);
            $this->ledger->apply($em, $lots, $key, $now, $record);
            $em->persist(new ApplicationActivity($record, ActivityType::STATUS_CHANGE, ActivityVisibility::CANDIDATE, $now,
                actor: $em->getReference(User::class, $actor), newStatus: ApplicationStatus::SUBMITTED));
            $em->flush();
            $id = $record->getId();
            $this->notifications->enqueue($actor, 'application:'.$id.':submitted', 'APPLICATION_STATUS',
                'Candidature déposée', 'Votre candidature a été enregistrée.');

            return $id;
        });
    }

    public function transition(int $actor, int $application, string $transition, ?string $internalReason = null): void
    {
        $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $application, $transition, $internalReason): void {
            $record = $this->lockedApplication($em, $application);
            $before = $record->getStatus();
            $now = $this->clock->now();
            $candidate = $record->getCandidate();
            if ($transition === 'withdraw') {
                $this->requireOwner($actor, $candidate->getId());
                if ($internalReason !== null) {
                    throw new AccessDeniedException('Internal notes require the responsible recruiter.');
                }
                $record->withdraw($now);
            } else {
                $this->access->recruiter($actor, $record->getJobOffer()->getResponsibleRecruiter()?->getId());
                $target = match ($transition) {
                    'examine' => ApplicationStatus::IN_REVIEW,
                    'shortlist' => ApplicationStatus::SHORTLISTED,
                    'accept' => ApplicationStatus::ACCEPTED,
                    'reject' => ApplicationStatus::REJECTED,
                    default => throw new DomainViolation('Application transition is unavailable.'),
                };
                $record->transitionTo($target, $now);
            }

            $status = $record->getStatus();
            $author = $em->getReference(User::class, $actor);
            $em->persist(new ApplicationActivity($record, ActivityType::STATUS_CHANGE, ActivityVisibility::CANDIDATE, $now,
                $author, previousStatus: $before, newStatus: $status));
            if ($internalReason !== null && trim($internalReason) !== '') {
                $em->persist(new ApplicationActivity($record, ActivityType::NOTE, ActivityVisibility::INTERNAL, $now,
                    $author, trim($internalReason)));
            }
            if (in_array($status, [ApplicationStatus::ACCEPTED, ApplicationStatus::REJECTED, ApplicationStatus::WITHDRAWN], true)) {
                $interviews = $em->getRepository(Interview::class)->findBy(['application' => $record, 'status' => InterviewStatus::SCHEDULED]);
                foreach ($interviews as $interview) {
                    $interview->cancel();
                }
            }
            $this->notifications->enqueue($candidate->getUser()->getId(), 'application:'.$application.':'.$status->value,
                'APPLICATION_STATUS', 'Candidature mise à jour', 'Le statut de votre candidature a changé.');
        });
    }

    public function note(int $actor, int $application, string $note): void
    {
        if (trim($note) === '') {
            throw new DomainViolation('An internal note cannot be empty.');
        }
        $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $application, $note): void {
            $record = $this->lockedApplication($em, $application);
            $this->access->recruiter($actor, $record->getJobOffer()->getResponsibleRecruiter()?->getId());
            $em->persist(new ApplicationActivity($record, ActivityType::NOTE, ActivityVisibility::INTERNAL, $this->clock->now(),
                $em->getReference(User::class, $actor), trim($note)));
        });
    }

    public function history(int $actor, int $application): array
    {
        $row = $this->application($application);
        if ($this->access->role($actor) === Role::CANDIDATE) {
            $this->requireOwner($actor, (int) $row['candidate_id']);
            $activities = $this->db->fetchAllAssociative("SELECT type, previous_status, new_status, created_at
                FROM application_activity WHERE application_id=? AND visibility='CANDIDATE' AND type='STATUS_CHANGE'
                ORDER BY created_at, id", [$application]);
        } else {
            $this->access->recruiter($actor, (int) $row['responsible_recruiter_id']);
            $activities = $this->db->fetchAllAssociative('SELECT type, message, previous_status, new_status, created_at
                FROM application_activity WHERE application_id=? ORDER BY created_at, id', [$application]);
        }

        return ['status' => $row['status'], 'activities' => $activities];
    }

    public function notify(int $recruiter, int $application, string $reference, string $subject, string $body): ?int
    {
        return $this->db->transactional(function () use ($recruiter, $application, $reference, $subject, $body): ?int {
            $row = $this->application($application, lock: true);
            $this->access->recruiter($recruiter, (int) $row['responsible_recruiter_id']);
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

    private function requireOwner(int $actor, int $candidate): void
    {
        if ($this->access->candidate($actor) !== $candidate) {
            throw new AccessDeniedException('Application belongs to another candidate.');
        }
    }

    private function lockedApplication(EntityManagerInterface $em, int $id): Application
    {
        return $em->find(Application::class, $id, LockMode::PESSIMISTIC_WRITE)
            ?? throw new DomainViolation('Unknown application.');
    }
}
