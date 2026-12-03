<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'favorite')]
#[ORM\UniqueConstraint(name: 'uniq_favorite_candidate_id_job_offer_id', columns: ['candidate_id', 'job_offer_id'])]
#[ORM\Index(name: 'idx_favorite_job_offer_id', columns: ['job_offer_id'])]
class Favorite
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CandidateProfile::class)]
    #[ORM\JoinColumn(name: 'candidate_id', nullable: false, onDelete: 'RESTRICT')]
    private CandidateProfile $candidate;

    #[ORM\ManyToOne(targetEntity: JobOffer::class)]
    #[ORM\JoinColumn(name: 'job_offer_id', nullable: false, onDelete: 'RESTRICT')]
    private JobOffer $jobOffer;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    public function __construct(
        CandidateProfile $candidate,
        JobOffer $jobOffer,
        DateTimeImmutable $createdAt,
    ) {
        $this->candidate = $candidate;
        $this->jobOffer = $jobOffer;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCandidate(): CandidateProfile
    {
        return $this->candidate;
    }

    public function getJobOffer(): JobOffer
    {
        return $this->jobOffer;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
