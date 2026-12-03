<?php

declare(strict_types=1);

namespace App\Entity;

use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'external_job_source')]
class ExternalJobSource
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(name: 'code', type: Types::STRING, length: 80, unique: true)]
    private string $code;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 120)]
    private string $name;

    #[ORM\Column(name: 'enabled', type: Types::BOOLEAN)]
    private bool $enabled;

    #[ORM\Column(name: 'last_sync_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $lastSyncAt;

    public function __construct(
        string $code,
        string $name,
        bool $enabled,
        ?DateTimeImmutable $lastSyncAt = null,
    ) {
        $this->code = $code;
        $this->rename($name);
        $this->enabled = $enabled;
        $this->lastSyncAt = $lastSyncAt;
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

    public function getEnabled(): bool
    {
        return $this->enabled;
    }

    public function getLastSyncAt(): ?DateTimeImmutable
    {
        return $this->lastSyncAt;
    }

    public function enable(): void
    {
        $this->enabled = true;
    }

    public function disable(): void
    {
        $this->enabled = false;
    }

    public function rename(string $name): void
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new DomainViolation('Invalid source name.');
        }
        $this->name = $name;
    }

    public function recordSync(DateTimeImmutable $at): void
    {
        if (!$this->enabled) {
            throw new DomainViolation('An enabled source is required.');
        }
        $this->lastSyncAt = $at;
    }
}
