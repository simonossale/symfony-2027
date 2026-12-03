<?php

declare(strict_types=1);

namespace App\Entity;

use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'notification')]
#[ORM\Index(name: 'idx_notification_user_id_read_at', columns: ['user_id', 'read_at'])]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'RESTRICT')]
    private User $recipient;

    #[ORM\Column(name: 'event_key', type: Types::STRING, length: 180, unique: true)]
    private string $eventKey;

    #[ORM\Column(name: 'type', type: Types::STRING, length: 50)]
    private string $type;

    #[ORM\Column(name: 'subject', type: Types::STRING, length: 200)]
    private string $subject;

    #[ORM\Column(name: 'body', type: Types::TEXT)]
    private string $body;

    #[ORM\Column(name: 'read_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $readAt;

    #[ORM\Column(name: 'sent_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $sentAt;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    public function __construct(
        User $recipient,
        string $eventKey,
        string $type,
        string $subject,
        string $body,
        DateTimeImmutable $createdAt,
        ?DateTimeImmutable $readAt = null,
        ?DateTimeImmutable $sentAt = null,
    ) {
        $this->recipient = $recipient;
        $this->eventKey = $eventKey;
        $this->type = $type;
        $this->subject = $subject;
        $this->body = $body;
        $this->readAt = $readAt;
        $this->sentAt = $sentAt;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRecipient(): User
    {
        return $this->recipient;
    }

    public function getEventKey(): string
    {
        return $this->eventKey;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getReadAt(): ?DateTimeImmutable
    {
        return $this->readAt;
    }

    public function getSentAt(): ?DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function markRead(DateTimeImmutable $at): void
    {
        if ($this->sentAt === null) {
            throw new DomainViolation('Notification is unavailable.');
        }
        $this->readAt ??= $at;
    }

    public function markSent(DateTimeImmutable $at): void
    {
        $this->sentAt ??= $at;
    }
}
