<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CandidateProfile;
use App\Entity\CareerEntry;
use App\Entity\Favorite;
use App\Entity\JobOffer;
use App\Entity\Skill;
use App\Enum\CareerEntryType;
use App\Enum\JobOfferStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class CandidateAccount
{
    public function __construct(
        private Access $access,
        private ClockInterface $clock,
        private OrmTransaction $transaction,
    ) {
    }

    public function updateProfile(int $actor, ?string $city, ?string $headline, ?string $summary): void
    {
        $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $city, $headline, $summary): void {
            $candidate = $em->find(CandidateProfile::class, $this->access->candidate($actor, lock: true));
            $em->refresh($candidate);
            $candidate->updateProfile($city, $headline, $summary, $this->clock->now());
        });
    }

    public function updateIdentity(int $actor, string $email, string $firstName, string $lastName, ?string $phone): void
    {
        $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $email, $firstName, $lastName, $phone): void {
            $candidate = $em->find(CandidateProfile::class, $this->access->candidate($actor, lock: true));
            $user = $candidate->getUser();
            $em->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $user->updateIdentity($email, $firstName, $lastName, $phone);
        });
    }

    public function saveCareerEntry(
        int $actor,
        CareerEntryType $type,
        string $organization,
        string $title,
        \DateTimeImmutable $start,
        ?\DateTimeImmutable $end = null,
        ?string $description = null,
        ?int $entry = null,
    ): int {
        $career = $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $type, $organization, $title, $start, $end, $description, $entry): CareerEntry {
            $candidate = $em->find(CandidateProfile::class, $this->access->candidate($actor, lock: true));
            if ($entry === null) {
                $career = new CareerEntry($candidate, $type, $organization, $title, $start, $end, $description);
                $em->persist($career);

                return $career;
            }

            $career = $em->find(CareerEntry::class, $entry, LockMode::PESSIMISTIC_WRITE);
            if ($career === null || $career->getCandidate() !== $candidate) {
                throw new DomainViolation('Unknown career entry for this candidate.');
            }
            $career->edit($type, $organization, $title, $start, $end, $description);

            return $career;
        });

        return $career->getId();
    }

    public function changeSkill(int $actor, string $name, bool $selected): void
    {
        $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $name, $selected): void {
            $candidate = $em->find(CandidateProfile::class, $this->access->candidate($actor, lock: true));
            $em->refresh($candidate);
            $skill = $em->getRepository(Skill::class)->findOneBy(['name' => Skill::normalize($name)])
                ?? throw new DomainViolation('Unknown skill.');
            if ($selected) {
                $candidate->addSkill($skill);
            } else {
                $candidate->removeSkill($skill);
            }
        });
    }

    public function favorite(int $actor, int $offer, bool $selected): void
    {
        $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $offer, $selected): void {
            $candidate = $this->access->candidate($actor, lock: true);
            $repository = $em->getRepository(Favorite::class);
            $favorite = $repository->findOneBy(['candidate' => $candidate, 'jobOffer' => $offer]);
            if (!$selected) {
                if ($favorite !== null) {
                    $em->remove($favorite);
                }

                return;
            }

            $job = $em->find(JobOffer::class, $offer, LockMode::PESSIMISTIC_READ);
            $now = $this->clock->now();
            if ($job?->getStatus() !== JobOfferStatus::PUBLISHED
                || ($job->getDeadlineAt() !== null && $job->getDeadlineAt() <= $now)) {
                throw new DomainViolation('Offer is unavailable.');
            }
            if ($favorite === null) {
                $em->persist(new Favorite($em->getReference(CandidateProfile::class, $candidate), $job, $now));
            }
        });
    }
}
