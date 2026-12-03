<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PaymentStatus;
use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'payment')]
#[ORM\UniqueConstraint(name: 'uniq_payment_provider_provider_payment_id', columns: ['provider', 'provider_payment_id'])]
#[ORM\Index(name: 'idx_payment_order_id', columns: ['order_id'])]
class Payment
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Order::class)]
    #[ORM\JoinColumn(name: 'order_id', nullable: false, onDelete: 'RESTRICT')]
    private Order $order;

    #[ORM\Column(name: 'provider', type: Types::STRING, length: 30)]
    private string $provider;

    #[ORM\Column(name: 'provider_payment_id', type: Types::STRING, length: 200, nullable: true)]
    private ?string $providerPaymentId;

    #[ORM\Column(name: 'checkout_reference', type: Types::STRING, length: 200, nullable: true)]
    private ?string $checkoutReference;

    #[ORM\Column(name: 'amount_minor', type: Types::BIGINT)]
    private int $amountMinor;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3, options: ['fixed' => true])]
    private string $currency;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, enumType: PaymentStatus::class)]
    private PaymentStatus $status;

    #[ORM\Column(name: 'refunded_minor', type: Types::BIGINT)]
    private int $refundedMinor;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'confirmed_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $confirmedAt;

    public function __construct(
        Order $order,
        string $provider,
        int $amountMinor,
        string $currency,
        PaymentStatus $status,
        int $refundedMinor,
        DateTimeImmutable $createdAt,
        ?string $providerPaymentId = null,
        ?string $checkoutReference = null,
        ?DateTimeImmutable $confirmedAt = null,
    ) {
        $this->order = $order;
        $this->provider = $provider;
        $this->providerPaymentId = $providerPaymentId;
        $this->checkoutReference = $checkoutReference;
        $this->amountMinor = $amountMinor;
        $this->currency = $currency;
        $this->status = $status;
        $this->refundedMinor = $refundedMinor;
        $this->createdAt = $createdAt;
        $this->confirmedAt = $confirmedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getProviderPaymentId(): ?string
    {
        return $this->providerPaymentId;
    }

    public function getCheckoutReference(): ?string
    {
        return $this->checkoutReference;
    }

    public function getAmountMinor(): int
    {
        return $this->amountMinor;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getStatus(): PaymentStatus
    {
        return $this->status;
    }

    public function getRefundedMinor(): int
    {
        return $this->refundedMinor;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getConfirmedAt(): ?DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function confirm(DateTimeImmutable $at): void
    {
        if ($this->status !== PaymentStatus::PENDING || $this->amountMinor !== $this->order->getAmountMinor()
            || $this->currency !== $this->order->getCurrency()) {
            throw new DomainViolation('Payment does not match a pending capture for the order.');
        }
        $this->status = PaymentStatus::CAPTURED;
        $this->confirmedAt = $at;
    }

    public function recordRefund(int $amount): void
    {
        if ($this->status !== PaymentStatus::CAPTURED || $amount <= 0 || $amount > $this->amountMinor - $this->refundedMinor) {
            throw new DomainViolation('Refund exceeds the captured amount.');
        }
        $this->refundedMinor += $amount;
        if ($this->refundedMinor === $this->amountMinor) {
            $this->status = PaymentStatus::REFUNDED;
        }
    }
}
