<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ApplicationStatus;
use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'application')]
#[ORM\UniqueConstraint(name: 'uniq_application_candidate_id_job_offer_id', columns: ['candidate_id', 'job_offer_id'])]
#[ORM\Index(name: 'idx_application_job_offer_id_status', columns: ['job_offer_id', 'status'])]
#[ORM\Index(name: 'idx_application_candidate_id_submitted_at', columns: ['candidate_id', 'submitted_at'])]
#[ORM\Index(name: 'idx_application_resume_id', columns: ['resume_id'])]
#[ORM\Index(name: 'idx_application_tariff_id', columns: ['tariff_id'])]
class Application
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

    #[ORM\ManyToOne(targetEntity: Resume::class)]
    #[ORM\JoinColumn(name: 'resume_id', nullable: false, onDelete: 'RESTRICT')]
    private Resume $resume;

    #[ORM\Column(name: 'cover_letter', type: Types::TEXT, nullable: true)]
    private ?string $coverLetter;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, enumType: ApplicationStatus::class)]
    private ApplicationStatus $status;

    #[ORM\Column(name: 'submitted_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $submittedAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'submission_key', type: Types::STRING, length: 180, unique: true)]
    private string $submissionKey;

    #[ORM\ManyToOne(targetEntity: ServiceTariff::class)]
    #[ORM\JoinColumn(name: 'tariff_id', nullable: true, onDelete: 'RESTRICT')]
    private ?ServiceTariff $tariff;

    #[ORM\Column(name: 'charged_credits', type: Types::INTEGER)]
    private int $chargedCredits;

    public function __construct(
        CandidateProfile $candidate,
        JobOffer $jobOffer,
        Resume $resume,
        ApplicationStatus $status,
        DateTimeImmutable $submittedAt,
        DateTimeImmutable $updatedAt,
        string $submissionKey,
        int $chargedCredits,
        ?string $coverLetter = null,
        ?ServiceTariff $tariff = null,
    ) {
        $this->candidate = $candidate;
        $this->jobOffer = $jobOffer;
        $this->resume = $resume;
        $this->coverLetter = $coverLetter;
        $this->status = $status;
        $this->submittedAt = $submittedAt;
        $this->updatedAt = $updatedAt;
        $this->submissionKey = $submissionKey;
        $this->tariff = $tariff;
        $this->chargedCredits = $chargedCredits;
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

    public function getResume(): Resume
    {
        return $this->resume;
    }

    public function getCoverLetter(): ?string
    {
        return $this->coverLetter;
    }

    public function getStatus(): ApplicationStatus
    {
        return $this->status;
    }

    public function getSubmittedAt(): DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getSubmissionKey(): string
    {
        return $this->submissionKey;
    }

    public function getTariff(): ?ServiceTariff
    {
        return $this->tariff;
    }

    public function getChargedCredits(): int
    {
        return $this->chargedCredits;
    }

    public function withdraw(DateTimeImmutable $at): void
    {
        $this->transitionTo(ApplicationStatus::WITHDRAWN, $at);
    }

    public function transitionTo(ApplicationStatus $status, DateTimeImmutable $at): void
    {
        $allowed = match ($this->status) {
            ApplicationStatus::SUBMITTED => [ApplicationStatus::IN_REVIEW, ApplicationStatus::REJECTED, ApplicationStatus::WITHDRAWN],
            ApplicationStatus::IN_REVIEW => [ApplicationStatus::SHORTLISTED, ApplicationStatus::REJECTED, ApplicationStatus::WITHDRAWN],
            ApplicationStatus::SHORTLISTED => [ApplicationStatus::ACCEPTED, ApplicationStatus::REJECTED, ApplicationStatus::WITHDRAWN],
            default => [],
        };
        if (!in_array($status, $allowed, true)) {
            throw new DomainViolation('Application transition is unavailable.');
        }
        $this->status = $status;
        $this->updatedAt = $at;
    }
}
