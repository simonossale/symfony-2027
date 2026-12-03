<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AnalysisStatus;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'ai_analysis')]
#[ORM\Index(name: 'idx_ai_analysis_requested_by', columns: ['requested_by'])]
#[ORM\Index(name: 'idx_ai_analysis_resume_id', columns: ['resume_id'])]
#[ORM\Index(name: 'idx_ai_analysis_job_offer_id', columns: ['job_offer_id'])]
#[ORM\Index(name: 'idx_ai_analysis_reviewed_by', columns: ['reviewed_by'])]
#[ORM\Index(name: 'idx_ai_analysis_application_id', columns: ['application_id'])]
#[ORM\Index(name: 'idx_ai_analysis_tariff_id', columns: ['tariff_id'])]
class AiAnalysis
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'requested_by', nullable: false, onDelete: 'RESTRICT')]
    private User $requestedBy;

    #[ORM\ManyToOne(targetEntity: Resume::class)]
    #[ORM\JoinColumn(name: 'resume_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Resume $resume;

    #[ORM\ManyToOne(targetEntity: JobOffer::class)]
    #[ORM\JoinColumn(name: 'job_offer_id', nullable: true, onDelete: 'RESTRICT')]
    private ?JobOffer $jobOffer;

    #[ORM\Column(name: 'kind', type: Types::STRING, length: 40)]
    private string $kind;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, enumType: AnalysisStatus::class)]
    private AnalysisStatus $status;

    #[ORM\Column(name: 'request_key', type: Types::STRING, length: 180, unique: true)]
    private string $requestKey;

    #[ORM\Column(name: 'input', type: Types::JSONB)]
    private array $input;

    #[ORM\Column(name: 'result', type: Types::JSONB, nullable: true)]
    private ?array $result;

    #[ORM\Column(name: 'error_code', type: Types::STRING, length: 80, nullable: true)]
    private ?string $errorCode;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'completed_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $completedAt;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'reviewed_by', nullable: true, onDelete: 'RESTRICT')]
    private ?User $reviewedBy;

    #[ORM\Column(name: 'reviewed_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $reviewedAt;

    #[ORM\ManyToOne(targetEntity: Application::class)]
    #[ORM\JoinColumn(name: 'application_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Application $application;

    #[ORM\ManyToOne(targetEntity: ServiceTariff::class)]
    #[ORM\JoinColumn(name: 'tariff_id', nullable: true, onDelete: 'RESTRICT')]
    private ?ServiceTariff $tariff;

    #[ORM\Column(name: 'charged_credits', type: Types::INTEGER)]
    private int $chargedCredits;

    public function __construct(
        User $requestedBy,
        string $kind,
        AnalysisStatus $status,
        string $requestKey,
        array $input,
        DateTimeImmutable $createdAt,
        int $chargedCredits,
        ?Resume $resume = null,
        ?JobOffer $jobOffer = null,
        ?array $result = null,
        ?string $errorCode = null,
        ?DateTimeImmutable $completedAt = null,
        ?User $reviewedBy = null,
        ?DateTimeImmutable $reviewedAt = null,
        ?Application $application = null,
        ?ServiceTariff $tariff = null,
    ) {
        $this->requestedBy = $requestedBy;
        $this->resume = $resume;
        $this->jobOffer = $jobOffer;
        $this->kind = $kind;
        $this->status = $status;
        $this->requestKey = $requestKey;
        $this->input = $input;
        $this->result = $result;
        $this->errorCode = $errorCode;
        $this->createdAt = $createdAt;
        $this->completedAt = $completedAt;
        $this->reviewedBy = $reviewedBy;
        $this->reviewedAt = $reviewedAt;
        $this->application = $application;
        $this->tariff = $tariff;
        $this->chargedCredits = $chargedCredits;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRequestedBy(): User
    {
        return $this->requestedBy;
    }

    public function getResume(): ?Resume
    {
        return $this->resume;
    }

    public function getJobOffer(): ?JobOffer
    {
        return $this->jobOffer;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getStatus(): AnalysisStatus
    {
        return $this->status;
    }

    public function getRequestKey(): string
    {
        return $this->requestKey;
    }

    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCompletedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getReviewedBy(): ?User
    {
        return $this->reviewedBy;
    }

    public function getReviewedAt(): ?DateTimeImmutable
    {
        return $this->reviewedAt;
    }

    public function getApplication(): ?Application
    {
        return $this->application;
    }

    public function getTariff(): ?ServiceTariff
    {
        return $this->tariff;
    }

    public function getChargedCredits(): int
    {
        return $this->chargedCredits;
    }
}
