<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PlanKind;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'plan')]
class Plan
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(name: 'code', type: Types::STRING, length: 80, unique: true)]
    private string $code;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 160)]
    private string $name;

    #[ORM\Column(name: 'kind', type: Types::STRING, length: 30, enumType: PlanKind::class)]
    private PlanKind $kind;

    #[ORM\Column(name: 'price_minor', type: Types::BIGINT)]
    private int $priceMinor;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3, options: ['fixed' => true])]
    private string $currency;

    #[ORM\Column(name: 'quota', type: Types::INTEGER)]
    private int $quota;

    #[ORM\Column(name: 'duration_days', type: Types::INTEGER, nullable: true)]
    private ?int $durationDays;

    #[ORM\Column(name: 'interval_unit', type: Types::STRING, length: 12, nullable: true)]
    private ?string $intervalUnit;

    #[ORM\Column(name: 'is_active', type: Types::BOOLEAN)]
    private bool $isActive;

    public function __construct(
        string $code,
        string $name,
        PlanKind $kind,
        int $priceMinor,
        string $currency,
        int $quota,
        bool $isActive,
        ?int $durationDays = null,
        ?string $intervalUnit = null,
    ) {
        $this->code = $code;
        $this->name = $name;
        $this->kind = $kind;
        $this->priceMinor = $priceMinor;
        $this->currency = $currency;
        $this->quota = $quota;
        $this->durationDays = $durationDays;
        $this->intervalUnit = $intervalUnit;
        $this->isActive = $isActive;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getKind(): PlanKind
    {
        return $this->kind;
    }

    public function getPriceMinor(): int
    {
        return $this->priceMinor;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getQuota(): int
    {
        return $this->quota;
    }

    public function getDurationDays(): ?int
    {
        return $this->durationDays;
    }

    public function getIntervalUnit(): ?string
    {
        return $this->intervalUnit;
    }

    public function getIsActive(): bool
    {
        return $this->isActive;
    }

    public function deactivate(): void
    {
        $this->isActive = false;
    }
}
