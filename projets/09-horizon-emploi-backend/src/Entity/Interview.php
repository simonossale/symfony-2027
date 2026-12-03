<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\InterviewMode;
use App\Enum\InterviewStatus;
use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'interview')]
#[ORM\Index(name: 'idx_interview_recruiter_id_scheduled_at', columns: ['recruiter_id', 'scheduled_at'])]
#[ORM\Index(name: 'idx_interview_application_id', columns: ['application_id'])]
class Interview
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Application::class)]
    #[ORM\JoinColumn(name: 'application_id', nullable: false, onDelete: 'RESTRICT')]
    private Application $application;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'recruiter_id', nullable: false, onDelete: 'RESTRICT')]
    private User $recruiter;

    #[ORM\Column(name: 'scheduled_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $scheduledAt;

    #[ORM\Column(name: 'duration_minutes', type: Types::INTEGER)]
    private int $durationMinutes;

    #[ORM\Column(name: 'mode', type: Types::STRING, length: 30, enumType: InterviewMode::class)]
    private InterviewMode $mode;

    #[ORM\Column(name: 'location_or_url', type: Types::TEXT)]
    private string $locationOrUrl;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, enumType: InterviewStatus::class)]
    private InterviewStatus $status;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    public function __construct(
        Application $application,
        User $recruiter,
        DateTimeImmutable $scheduledAt,
        int $durationMinutes,
        InterviewMode $mode,
        string $locationOrUrl,
        InterviewStatus $status,
        DateTimeImmutable $createdAt,
    ) {
        $this->application = $application;
        $this->recruiter = $recruiter;
        $this->scheduledAt = $scheduledAt;
        $this->durationMinutes = $durationMinutes;
        $this->mode = $mode;
        $this->locationOrUrl = $locationOrUrl;
        $this->status = $status;
        $this->createdAt = $createdAt;
        if ($status === InterviewStatus::SCHEDULED) {
            $this->reschedule($scheduledAt, $durationMinutes, $mode, $locationOrUrl, $createdAt);
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getApplication(): Application
    {
        return $this->application;
    }

    public function getRecruiter(): User
    {
        return $this->recruiter;
    }

    public function getScheduledAt(): DateTimeImmutable
    {
        return $this->scheduledAt;
    }

    public function getDurationMinutes(): int
    {
        return $this->durationMinutes;
    }

    public function getMode(): InterviewMode
    {
        return $this->mode;
    }

    public function getLocationOrUrl(): string
    {
        return $this->locationOrUrl;
    }

    public function getStatus(): InterviewStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function reschedule(
        DateTimeImmutable $start,
        int $minutes,
        InterviewMode $mode,
        string $location,
        DateTimeImmutable $at,
    ): void {
        $this->requireScheduled();
        if ($start <= $at || $minutes < 1 || $minutes > 1440 || trim($location) === '') {
            throw new DomainViolation('Interview needs a future time and a valid duration and location.');
        }
        $this->scheduledAt = $start;
        $this->durationMinutes = $minutes;
        $this->mode = $mode;
        $this->locationOrUrl = $location;
    }

    public function cancel(): void
    {
        $this->requireScheduled();
        $this->status = InterviewStatus::CANCELLED;
    }

    public function complete(DateTimeImmutable $at): void
    {
        $this->requireScheduled();
        if ($at < $this->scheduledAt) {
            throw new DomainViolation('A future interview cannot be completed.');
        }
        $this->status = InterviewStatus::COMPLETED;
    }

    private function requireScheduled(): void
    {
        if ($this->status !== InterviewStatus::SCHEDULED) {
            throw new DomainViolation('Interview transition is unavailable.');
        }
    }
}
