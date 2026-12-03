<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ServiceCode;
use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'service_tariff')]
#[ORM\UniqueConstraint(name: 'uniq_service_tariff_service_code_version', columns: ['service_code', 'version'])]
#[ORM\Index(name: 'idx_service_tariff_created_by', columns: ['created_by'])]
class ServiceTariff
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(name: 'service_code', type: Types::STRING, length: 80, enumType: ServiceCode::class)]
    private ServiceCode $serviceCode;

    #[ORM\Column(name: 'version', type: Types::INTEGER)]
    private int $version;

    #[ORM\Column(name: 'credit_cost', type: Types::INTEGER)]
    private int $creditCost;

    #[ORM\Column(name: 'effective_from', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $effectiveFrom;

    #[ORM\Column(name: 'effective_until', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $effectiveUntil;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by', nullable: false, onDelete: 'RESTRICT')]
    private User $createdBy;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    public function __construct(
        ServiceCode $serviceCode,
        int $version,
        int $creditCost,
        DateTimeImmutable $effectiveFrom,
        User $createdBy,
        DateTimeImmutable $createdAt,
        ?DateTimeImmutable $effectiveUntil = null,
    ) {
        $this->serviceCode = $serviceCode;
        $this->version = $version;
        $this->creditCost = $creditCost;
        $this->effectiveFrom = $effectiveFrom;
        $this->effectiveUntil = $effectiveUntil;
        $this->createdBy = $createdBy;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getServiceCode(): ServiceCode
    {
        return $this->serviceCode;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getCreditCost(): int
    {
        return $this->creditCost;
    }

    public function getEffectiveFrom(): DateTimeImmutable
    {
        return $this->effectiveFrom;
    }

    public function getEffectiveUntil(): ?DateTimeImmutable
    {
        return $this->effectiveUntil;
    }

    public function getCreatedBy(): User
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isEffectiveAt(DateTimeImmutable $at): bool
    {
        return $this->effectiveFrom <= $at && ($this->effectiveUntil === null || $at < $this->effectiveUntil);
    }

    public function endAt(DateTimeImmutable $at): void
    {
        if ($at <= $this->effectiveFrom || ($this->effectiveUntil !== null && $at > $this->effectiveUntil)) {
            throw new DomainViolation('Invalid end of tariff period.');
        }
        $this->effectiveUntil = $at;
    }
}
