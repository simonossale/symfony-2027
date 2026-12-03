<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ActivityType;
use App\Enum\ActivityVisibility;
use App\Enum\ApplicationStatus;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'application_activity')]
#[ORM\Index(name: 'idx_application_activity_application_id_created_at', columns: ['application_id', 'created_at'])]
#[ORM\Index(name: 'idx_application_activity_actor_id', columns: ['actor_id'])]
class ApplicationActivity
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Application::class)]
    #[ORM\JoinColumn(name: 'application_id', nullable: false, onDelete: 'RESTRICT')]
    private Application $application;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'actor_id', nullable: true, onDelete: 'RESTRICT')]
    private ?User $actor;

    #[ORM\Column(name: 'type', type: Types::STRING, length: 30, enumType: ActivityType::class)]
    private ActivityType $type;

    #[ORM\Column(name: 'message', type: Types::TEXT, nullable: true)]
    private ?string $message;

    #[ORM\Column(name: 'previous_status', type: Types::STRING, length: 30, nullable: true, enumType: ApplicationStatus::class)]
    private ?ApplicationStatus $previousStatus;

    #[ORM\Column(name: 'new_status', type: Types::STRING, length: 30, nullable: true, enumType: ApplicationStatus::class)]
    private ?ApplicationStatus $newStatus;

    #[ORM\Column(name: 'visibility', type: Types::STRING, length: 30, enumType: ActivityVisibility::class)]
    private ActivityVisibility $visibility;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    public function __construct(
        Application $application,
        ActivityType $type,
        ActivityVisibility $visibility,
        DateTimeImmutable $createdAt,
        ?User $actor = null,
        ?string $message = null,
        ?ApplicationStatus $previousStatus = null,
        ?ApplicationStatus $newStatus = null,
    ) {
        $this->application = $application;
        $this->actor = $actor;
        $this->type = $type;
        $this->message = $message;
        $this->previousStatus = $previousStatus;
        $this->newStatus = $newStatus;
        $this->visibility = $visibility;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getApplication(): Application
    {
        return $this->application;
    }

    public function getActor(): ?User
    {
        return $this->actor;
    }

    public function getType(): ActivityType
    {
        return $this->type;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function getPreviousStatus(): ?ApplicationStatus
    {
        return $this->previousStatus;
    }

    public function getNewStatus(): ?ApplicationStatus
    {
        return $this->newStatus;
    }

    public function getVisibility(): ActivityVisibility
    {
        return $this->visibility;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
