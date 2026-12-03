<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ServiceCode;
use App\Service\DomainViolation;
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
        $this->validateValue($value);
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

    public function changeValue(array $value, User $actor, DateTimeImmutable $at): void
    {
        $this->validateValue($value);
        $this->value = $value;
        $this->updatedBy = $actor;
        $this->updatedAt = $at;
        ++$this->version;
    }

    private function validateValue(array $value): void
    {
        $valid = match ($this->code) {
            'application_fees', 'commercial_offers' => self::validateSwitch($value),
            'candidate_ai' => self::validateCandidateAi($value),
            'agency_ai' => count($value) === 3 && is_bool($value['enabled'] ?? null)
                && is_int($value['daily_limit'] ?? null) && $value['daily_limit'] >= 0
                && $value['daily_limit'] <= 1000 && ($value['model'] ?? null) === 'demo-v1',
            default => false,
        };
        if (!$valid) {
            throw new DomainViolation('Unsupported platform setting or value.');
        }
    }

    private static function validateSwitch(array $value): bool
    {
        return count($value) === 2 && is_bool($value['enabled'] ?? null) && is_bool($value['legally_approved'] ?? null)
            && (!$value['enabled'] || $value['legally_approved']);
    }

    private static function validateCandidateAi(array $value): bool
    {
        if (count($value) !== 3 || !self::validateSwitch(array_diff_key($value, ['services' => true]))
            || !is_array($value['services'] ?? null) || !array_is_list($value['services'])) {
            return false;
        }
        foreach ($value['services'] as $service) {
            if (!is_string($service) || ServiceCode::tryFrom($service) === null || $service === ServiceCode::APPLICATION_EXTRA->value) {
                return false;
            }
        }

        return true;
    }
}
