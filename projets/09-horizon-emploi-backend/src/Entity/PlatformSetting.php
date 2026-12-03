<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'platform_setting')]
#[ORM\Index(name: 'idx_platform_setting_updated_by', columns: ['updated_by'])]
class PlatformSetting
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(name: 'code', type: Types::STRING, length: 100, unique: true)]
    private string $code;

    #[ORM\Column(name: 'value', type: Types::JSONB)]
    private array $value;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'updated_by', nullable: false, onDelete: 'RESTRICT')]
    private User $updatedBy;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'version', type: Types::INTEGER)]
    private int $version;

    public function __construct(
        string $code,
        array $value,
        User $updatedBy,
        DateTimeImmutable $updatedAt,
        int $version,
    ) {
        $this->code = $code;
        $this->value = $value;
        $this->updatedBy = $updatedBy;
        $this->updatedAt = $updatedAt;
        $this->version = $version;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getValue(): array
    {
        return $this->value;
    }

    public function getUpdatedBy(): User
    {
        return $this->updatedBy;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getVersion(): int
    {
        return $this->version;
    }
}
