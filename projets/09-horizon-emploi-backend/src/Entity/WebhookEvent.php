<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\WebhookStatus;
use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'webhook_event')]
#[ORM\UniqueConstraint(name: 'uniq_webhook_event_provider_external_event_id', columns: ['provider', 'external_event_id'])]
#[ORM\Index(name: 'idx_webhook_event_payment_id', columns: ['payment_id'])]
class WebhookEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(name: 'provider', type: Types::STRING, length: 30)]
    private string $provider;

    #[ORM\Column(name: 'external_event_id', type: Types::STRING, length: 200)]
    private string $externalEventId;

    #[ORM\ManyToOne(targetEntity: Payment::class)]
    #[ORM\JoinColumn(name: 'payment_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Payment $payment;

    #[ORM\Column(name: 'event_type', type: Types::STRING, length: 100)]
    private string $eventType;

    #[ORM\Column(name: 'payload', type: Types::JSONB)]
    private array $payload;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, enumType: WebhookStatus::class)]
    private WebhookStatus $status;

    #[ORM\Column(name: 'received_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $receivedAt;

    #[ORM\Column(name: 'processed_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $processedAt;

    #[ORM\Column(name: 'error_message', type: Types::TEXT, nullable: true)]
    private ?string $errorMessage;

    public function __construct(
        string $provider,
        string $externalEventId,
        string $eventType,
        array $payload,
        WebhookStatus $status,
        DateTimeImmutable $receivedAt,
        ?Payment $payment = null,
        ?DateTimeImmutable $processedAt = null,
        ?string $errorMessage = null,
    ) {
        $this->provider = $provider;
        $this->externalEventId = $externalEventId;
        $this->payment = $payment;
        $this->eventType = $eventType;
        $this->payload = $payload;
        $this->status = $status;
        $this->receivedAt = $receivedAt;
        $this->processedAt = $processedAt;
        $this->errorMessage = $errorMessage;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getExternalEventId(): string
    {
        return $this->externalEventId;
    }

    public function getPayment(): ?Payment
    {
        return $this->payment;
    }

    public function getEventType(): string
    {
        return $this->eventType;
    }

    public function getStatus(): WebhookStatus
    {
        return $this->status;
    }

    public function getReceivedAt(): DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function getProcessedAt(): ?DateTimeImmutable
    {
        return $this->processedAt;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function markProcessed(Payment $payment, DateTimeImmutable $at): void
    {
        $this->requireReceived();
        $this->payment = $payment;
        $this->processedAt = $at;
        $this->status = WebhookStatus::PROCESSED;
    }

    public function markFailed(string $error, DateTimeImmutable $at): void
    {
        $this->requireReceived();
        $this->errorMessage = $error;
        $this->processedAt = $at;
        $this->status = WebhookStatus::FAILED;
    }

    private function requireReceived(): void
    {
        if ($this->status !== WebhookStatus::RECEIVED) {
            throw new DomainViolation('Payment event is already final.');
        }
    }
}
