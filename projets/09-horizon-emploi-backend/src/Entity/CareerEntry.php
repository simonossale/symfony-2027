<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CareerEntryType;
use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'career_entry')]
#[ORM\Index(name: 'idx_career_entry_candidate_id', columns: ['candidate_id'])]
class CareerEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CandidateProfile::class)]
    #[ORM\JoinColumn(name: 'candidate_id', nullable: false, onDelete: 'RESTRICT')]
    private CandidateProfile $candidate;

    #[ORM\Column(name: 'type', type: Types::STRING, length: 30, enumType: CareerEntryType::class)]
    private CareerEntryType $type;

    #[ORM\Column(name: 'organization', type: Types::STRING, length: 160)]
    private string $organization;

    #[ORM\Column(name: 'title', type: Types::STRING, length: 160)]
    private string $title;

    #[ORM\Column(name: 'start_date', type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $startDate;

    #[ORM\Column(name: 'end_date', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $endDate;

    #[ORM\Column(name: 'description', type: Types::TEXT, nullable: true)]
    private ?string $description;

    public function __construct(
        CandidateProfile $candidate,
        CareerEntryType $type,
        string $organization,
        string $title,
        DateTimeImmutable $startDate,
        ?DateTimeImmutable $endDate = null,
        ?string $description = null,
    ) {
        $this->candidate = $candidate;
        $this->edit($type, $organization, $title, $startDate, $endDate, $description);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCandidate(): CandidateProfile
    {
        return $this->candidate;
    }

    public function getType(): CareerEntryType
    {
        return $this->type;
    }

    public function getOrganization(): string
    {
        return $this->organization;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getStartDate(): DateTimeImmutable
    {
        return $this->startDate;
    }

    public function getEndDate(): ?DateTimeImmutable
    {
        return $this->endDate;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function isOngoing(): bool
    {
        return $this->endDate === null;
    }

    public function changePeriod(DateTimeImmutable $start, ?DateTimeImmutable $end): void
    {
        if ($end !== null && $end->format('Y-m-d') < $start->format('Y-m-d')) {
            throw new DomainViolation('Invalid experience or education period.');
        }
        $this->startDate = $start;
        $this->endDate = $end;
    }

    public function edit(
        CareerEntryType $type,
        string $organization,
        string $title,
        DateTimeImmutable $start,
        ?DateTimeImmutable $end,
        ?string $description,
    ): void {
        $organization = trim($organization);
        $title = trim($title);
        if ($organization === '' || $title === '' || mb_strlen($organization) > 160 || mb_strlen($title) > 160) {
            throw new DomainViolation('Organization and title are required.');
        }
        $this->changePeriod($start, $end);
        $this->type = $type;
        $this->organization = $organization;
        $this->title = $title;
        $this->description = $description;
    }
}
