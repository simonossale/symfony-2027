<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\OrderStatus;
use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'recruitment_order')]
#[ORM\UniqueConstraint(name: 'uniq_recruitment_order_subscription_id_billing_period_start', columns: ['subscription_id', 'billing_period_start'])]
#[ORM\Index(name: 'idx_recruitment_order_company_id', columns: ['company_id'])]
#[ORM\Index(name: 'idx_recruitment_order_candidate_id', columns: ['candidate_id'])]
#[ORM\Index(name: 'idx_recruitment_order_plan_id', columns: ['plan_id'])]
#[ORM\Index(name: 'idx_recruitment_order_created_by', columns: ['created_by'])]
#[ORM\Index(name: 'idx_recruitment_order_job_offer_id', columns: ['job_offer_id'])]
class Order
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

    #[ORM\ManyToOne(targetEntity: Subscription::class)]
    #[ORM\JoinColumn(name: 'subscription_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Subscription $subscription;

    #[ORM\Column(name: 'billing_period_start', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $billingPeriodStart;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by', nullable: true, onDelete: 'RESTRICT')]
    private ?User $createdBy;

    #[ORM\ManyToOne(targetEntity: JobOffer::class)]
    #[ORM\JoinColumn(name: 'job_offer_id', nullable: true, onDelete: 'RESTRICT')]
    private ?JobOffer $jobOffer;

    #[ORM\Column(name: 'reference', type: Types::STRING, length: 100, unique: true)]
    private string $reference;

    #[ORM\Column(name: 'amount_minor', type: Types::BIGINT)]
    private int $amountMinor;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3, options: ['fixed' => true])]
    private string $currency;

    #[ORM\Column(name: 'plan_snapshot', type: Types::JSONB)]
    private array $planSnapshot;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, enumType: OrderStatus::class)]
    private OrderStatus $status;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'paid_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $paidAt;

    #[ORM\Column(name: 'invoice_reference', type: Types::STRING, length: 100, unique: true, nullable: true)]
    private ?string $invoiceReference;

    public function __construct(
        Plan $plan,
        string $reference,
        int $amountMinor,
        string $currency,
        array $planSnapshot,
        OrderStatus $status,
        DateTimeImmutable $createdAt,
        ?Company $company = null,
        ?CandidateProfile $candidate = null,
        ?Subscription $subscription = null,
        ?DateTimeImmutable $billingPeriodStart = null,
        ?User $createdBy = null,
        ?JobOffer $jobOffer = null,
        ?DateTimeImmutable $paidAt = null,
        ?string $invoiceReference = null,
    ) {
        $this->company = $company;
        $this->candidate = $candidate;
        $this->plan = $plan;
        $this->subscription = $subscription;
        $this->billingPeriodStart = $billingPeriodStart;
        $this->createdBy = $createdBy;
        $this->jobOffer = $jobOffer;
        $this->reference = $reference;
        $this->amountMinor = $amountMinor;
        $this->currency = $currency;
        $this->planSnapshot = $planSnapshot;
        $this->status = $status;
        $this->createdAt = $createdAt;
        $this->paidAt = $paidAt;
        $this->invoiceReference = $invoiceReference;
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

    public function getSubscription(): ?Subscription
    {
        return $this->subscription;
    }

    public function getBillingPeriodStart(): ?DateTimeImmutable
    {
        return $this->billingPeriodStart;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function getJobOffer(): ?JobOffer
    {
        return $this->jobOffer;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getAmountMinor(): int
    {
        return $this->amountMinor;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getPlanSnapshot(): array
    {
        return $this->planSnapshot;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPaidAt(): ?DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getInvoiceReference(): ?string
    {
        return $this->invoiceReference;
    }

    public function markPaid(DateTimeImmutable $at): void
    {
        $this->requirePending();
        $this->paidAt = $at;
        $this->status = OrderStatus::PAID;
    }

    public function cancel(): void
    {
        $this->requirePending();
        $this->status = OrderStatus::CANCELLED;
    }

    private function requirePending(): void
    {
        if ($this->status !== OrderStatus::PENDING) {
            throw new DomainViolation('Order is already settled or cancelled.');
        }
    }
}
