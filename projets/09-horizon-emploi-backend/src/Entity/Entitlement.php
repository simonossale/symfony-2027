<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\EntitlementKind;
use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'entitlement')]
#[ORM\UniqueConstraint(name: 'uniq_entitlement_order_id_kind', columns: ['order_id', 'kind'])]
#[ORM\Index(name: 'idx_entitlement_candidate_id_valid_until', columns: ['candidate_id', 'valid_until'])]
#[ORM\Index(name: 'idx_entitlement_company_id', columns: ['company_id'])]
#[ORM\Index(name: 'idx_entitlement_job_offer_id', columns: ['job_offer_id'])]
class Entitlement
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Order::class)]
    #[ORM\JoinColumn(name: 'order_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Order $order;

    #[ORM\ManyToOne(targetEntity: Company::class)]
    #[ORM\JoinColumn(name: 'company_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Company $company;

    #[ORM\ManyToOne(targetEntity: CandidateProfile::class)]
    #[ORM\JoinColumn(name: 'candidate_id', nullable: true, onDelete: 'RESTRICT')]
    private ?CandidateProfile $candidate;

    #[ORM\ManyToOne(targetEntity: JobOffer::class)]
    #[ORM\JoinColumn(name: 'job_offer_id', nullable: true, onDelete: 'RESTRICT')]
    private ?JobOffer $jobOffer;

    #[ORM\Column(name: 'kind', type: Types::STRING, length: 30, enumType: EntitlementKind::class)]
    private EntitlementKind $kind;

    #[ORM\Column(name: 'quota', type: Types::INTEGER)]
    private int $quota;

    #[ORM\Column(name: 'used', type: Types::INTEGER)]
    private int $used;

    #[ORM\Column(name: 'valid_from', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $validFrom;

    #[ORM\Column(name: 'valid_until', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $validUntil;

    #[ORM\Column(name: 'revoked_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $revokedAt;

    #[ORM\Column(name: 'month_start', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $monthStart;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $updatedAt;

    public function __construct(
        EntitlementKind $kind,
        int $quota,
        int $used,
        DateTimeImmutable $validFrom,
        DateTimeImmutable $updatedAt,
        ?Order $order = null,
        ?Company $company = null,
        ?CandidateProfile $candidate = null,
        ?JobOffer $jobOffer = null,
        ?DateTimeImmutable $validUntil = null,
        ?DateTimeImmutable $revokedAt = null,
        ?DateTimeImmutable $monthStart = null,
    ) {
        $this->order = $order;
        $this->company = $company;
        $this->candidate = $candidate;
        $this->jobOffer = $jobOffer;
        $this->kind = $kind;
        $this->quota = $quota;
        $this->used = $used;
        $this->validFrom = $validFrom;
        $this->validUntil = $validUntil;
        $this->revokedAt = $revokedAt;
        $this->monthStart = $monthStart;
        $this->updatedAt = $updatedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrder(): ?Order
    {
        return $this->order;
    }

    public function getCompany(): ?Company
    {
        return $this->company;
    }

    public function getCandidate(): ?CandidateProfile
    {
        return $this->candidate;
    }

    public function getJobOffer(): ?JobOffer
    {
        return $this->jobOffer;
    }

    public function getKind(): EntitlementKind
    {
        return $this->kind;
    }

    public function getQuota(): int
    {
        return $this->quota;
    }

    public function getUsed(): int
    {
        return $this->used;
    }

    public function getValidFrom(): DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function getValidUntil(): ?DateTimeImmutable
    {
        return $this->validUntil;
    }

    public function getRevokedAt(): ?DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function getMonthStart(): ?DateTimeImmutable
    {
        return $this->monthStart;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function remaining(DateTimeImmutable $at): int
    {
        if ($this->revokedAt !== null || $at < $this->validFrom || ($this->validUntil !== null && $at >= $this->validUntil)) {
            return 0;
        }

        return $this->quota - $this->used;
    }

    public function reserve(int $units, DateTimeImmutable $at): void
    {
        if ($units <= 0 || $units > $this->remaining($at)) {
            throw new DomainViolation('Insufficient entitlement balance.');
        }
        $this->used += $units;
        $this->updatedAt = $at;
    }

    public function release(int $units, DateTimeImmutable $at): void
    {
        if ($this->kind !== EntitlementKind::UNIVERSAL_CREDIT || $units <= 0 || $units > $this->used) {
            throw new DomainViolation('Invalid release of credit.');
        }
        $this->used -= $units;
        $this->updatedAt = $at;
    }

    public function revoke(DateTimeImmutable $at): void
    {
        if ($this->kind === EntitlementKind::FREE_APPLICATION) {
            throw new DomainViolation('The free application quota cannot be revoked.');
        }
        if ($this->revokedAt === null) {
            $this->revokedAt = $at;
            $this->updatedAt = $at;
        }
    }
}
