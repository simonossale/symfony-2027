<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\SubscriptionStatus;
use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'subscription')]
#[ORM\UniqueConstraint(name: 'uniq_subscription_provider_provider_subscription_id', columns: ['provider', 'provider_subscription_id'])]
#[ORM\Index(name: 'idx_subscription_company_id', columns: ['company_id'])]
#[ORM\Index(name: 'idx_subscription_candidate_id', columns: ['candidate_id'])]
#[ORM\Index(name: 'idx_subscription_plan_id', columns: ['plan_id'])]
class Subscription
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Company::class)]
    #[ORM\JoinColumn(name: 'company_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Company $company;

    #[ORM\ManyToOne(targetEntity: CandidateProfile::class)]
    #[ORM\JoinColumn(name: 'candidate_id', nullable: true, onDelete: 'RESTRICT')]
    private ?CandidateProfile $candidate;

    #[ORM\ManyToOne(targetEntity: Plan::class)]
    #[ORM\JoinColumn(name: 'plan_id', nullable: false, onDelete: 'RESTRICT')]
    private Plan $plan;

    #[ORM\Column(name: 'provider', type: Types::STRING, length: 30)]
    private string $provider;

    #[ORM\Column(name: 'provider_subscription_id', type: Types::STRING, length: 200, nullable: true)]
    private ?string $providerSubscriptionId;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, enumType: SubscriptionStatus::class)]
    private SubscriptionStatus $status;

    #[ORM\Column(name: 'period_start', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $periodStart;

    #[ORM\Column(name: 'period_end', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $periodEnd;

    #[ORM\Column(name: 'cancel_at_period_end', type: Types::BOOLEAN)]
    private bool $cancelAtPeriodEnd;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'plan_snapshot', type: Types::JSONB)]
    private array $planSnapshot;

    public function __construct(
        Plan $plan,
        string $provider,
        SubscriptionStatus $status,
        bool $cancelAtPeriodEnd,
        DateTimeImmutable $createdAt,
        array $planSnapshot,
        ?Company $company = null,
        ?CandidateProfile $candidate = null,
        ?string $providerSubscriptionId = null,
        ?DateTimeImmutable $periodStart = null,
        ?DateTimeImmutable $periodEnd = null,
    ) {
        $this->company = $company;
        $this->candidate = $candidate;
        $this->plan = $plan;
        $this->provider = $provider;
        $this->providerSubscriptionId = $providerSubscriptionId;
        $this->status = $status;
        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
        $this->cancelAtPeriodEnd = $cancelAtPeriodEnd;
        $this->createdAt = $createdAt;
        $this->planSnapshot = $planSnapshot;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCompany(): ?Company
    {
        return $this->company;
    }

    public function getCandidate(): ?CandidateProfile
    {
        return $this->candidate;
    }

    public function getPlan(): Plan
    {
        return $this->plan;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getProviderSubscriptionId(): ?string
    {
        return $this->providerSubscriptionId;
    }

    public function getStatus(): SubscriptionStatus
    {
        return $this->status;
    }

    public function getPeriodStart(): ?DateTimeImmutable
    {
        return $this->periodStart;
    }

    public function getPeriodEnd(): ?DateTimeImmutable
    {
        return $this->periodEnd;
    }

    public function getCancelAtPeriodEnd(): bool
    {
        return $this->cancelAtPeriodEnd;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPlanSnapshot(): array
    {
        return $this->planSnapshot;
    }

    public function scheduleCancellation(): void
    {
        if ($this->status !== SubscriptionStatus::ACTIVE) {
            throw new DomainViolation('Active subscription is unavailable.');
        }
        $this->cancelAtPeriodEnd = true;
    }

    public function recordPeriod(DateTimeImmutable $start, DateTimeImmutable $end): void
    {
        if ($end <= $start || $this->cancelAtPeriodEnd
            || !in_array($this->status, [SubscriptionStatus::PENDING, SubscriptionStatus::ACTIVE], true)
            || ($this->status === SubscriptionStatus::ACTIVE && $this->periodEnd != $start)) {
            throw new DomainViolation('Invalid subscription period.');
        }
        $this->periodStart = $start;
        $this->periodEnd = $end;
        $this->status = SubscriptionStatus::ACTIVE;
    }
}
