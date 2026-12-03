<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\RefundStatus;
use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'payment_refund')]
#[ORM\UniqueConstraint(name: 'uniq_payment_refund_payment_id_provider_refund_id', columns: ['payment_id', 'provider_refund_id'])]
#[ORM\Index(name: 'idx_payment_refund_requested_by', columns: ['requested_by'])]
class PaymentRefund
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Payment::class)]
    #[ORM\JoinColumn(name: 'payment_id', nullable: false, onDelete: 'RESTRICT')]
    private Payment $payment;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'requested_by', nullable: true, onDelete: 'RESTRICT')]
    private ?User $requestedBy;

    #[ORM\Column(name: 'provider_refund_id', type: Types::STRING, length: 200, nullable: true)]
    private ?string $providerRefundId;

    #[ORM\Column(name: 'request_key', type: Types::STRING, length: 180, unique: true)]
    private string $requestKey;

    #[ORM\Column(name: 'amount_minor', type: Types::BIGINT)]
    private int $amountMinor;

    #[ORM\Column(name: 'reason', type: Types::TEXT, nullable: true)]
    private ?string $reason;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, enumType: RefundStatus::class)]
    private RefundStatus $status;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'confirmed_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $confirmedAt;

    public function __construct(
        Payment $payment,
        string $requestKey,
        int $amountMinor,
        RefundStatus $status,
        DateTimeImmutable $createdAt,
        ?User $requestedBy = null,
        ?string $providerRefundId = null,
        ?string $reason = null,
        ?DateTimeImmutable $confirmedAt = null,
    ) {
        $this->payment = $payment;
        $this->requestedBy = $requestedBy;
        $this->providerRefundId = $providerRefundId;
        $this->requestKey = $requestKey;
        $this->amountMinor = $amountMinor;
        $this->reason = $reason;
        $this->status = $status;
        $this->createdAt = $createdAt;
        $this->confirmedAt = $confirmedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPayment(): Payment
    {
        return $this->payment;
    }

    public function getRequestedBy(): ?User
    {
        return $this->requestedBy;
    }

    public function getProviderRefundId(): ?string
    {
        return $this->providerRefundId;
    }

    public function getRequestKey(): string
    {
        return $this->requestKey;
    }

    public function getAmountMinor(): int
    {
        return $this->amountMinor;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getStatus(): RefundStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getConfirmedAt(): ?DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function confirm(DateTimeImmutable $at, string $providerRefundId): void
    {
        $this->requirePending();
        $this->confirmedAt = $at;
        $this->providerRefundId = $providerRefundId;
        $this->status = RefundStatus::SUCCEEDED;
    }

    public function fail(string $providerRefundId): void
    {
        $this->requirePending();
        $this->providerRefundId = $providerRefundId;
        $this->status = RefundStatus::FAILED;
    }

    private function requirePending(): void
    {
        if ($this->status !== RefundStatus::PENDING) {
            throw new DomainViolation('Conflicting refund confirmation.');
        }
    }
}
