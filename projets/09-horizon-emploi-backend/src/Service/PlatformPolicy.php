<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\Role;
use App\Enum\ServiceCode;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class PlatformPolicy
{
    public function __construct(
        private Connection $db,
        private Access $access,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.audit')] private LoggerInterface $logger,
    ) {
    }

    public function read(string $code, bool $lock = false): array
    {
        $value = $this->db->fetchOne('SELECT value FROM platform_setting WHERE code=?'.($lock ? ' FOR SHARE' : ''), [$code]);

        return $value === false ? [] : json_decode($value, true, flags: JSON_THROW_ON_ERROR);
    }

    public function update(int $actor, string $code, array $value, int $expectedVersion): int
    {
        $this->access->requireRole($actor, Role::ADMIN);
        $valid = match ($code) {
            'application_fees', 'commercial_offers' => $this->validateSwitch($value),
            'candidate_ai' => $this->validateCandidateAi($value),
            'agency_ai' => count($value) === 3 && is_bool($value['enabled'] ?? null)
                && is_int($value['daily_limit'] ?? null) && $value['daily_limit'] >= 0
                && $value['daily_limit'] <= 1000 && ($value['model'] ?? null) === 'demo-v1',
            default => false,
        };
        if (!$valid || $expectedVersion < 0) {
            throw new DomainViolation('Unsupported platform setting or value.');
        }
        $json = json_encode($value, JSON_THROW_ON_ERROR);
        $now = DateSql::timestamp($this->clock->now());
        $version = $expectedVersion === 0
            ? $this->db->fetchOne('INSERT INTO platform_setting (code, value, updated_by, updated_at, version)
                VALUES (?, ?, ?, ?, 1) ON CONFLICT DO NOTHING RETURNING version', [$code, $json, $actor, $now])
            : $this->db->fetchOne('UPDATE platform_setting SET value=?, updated_by=?, updated_at=?, version=version+1
                WHERE code=? AND version=? RETURNING version', [$json, $actor, $now, $code, $expectedVersion]);
        if ($version === false) {
            throw new DomainViolation('Platform setting was updated by another request.');
        }
        $this->logger->info('Platform setting updated.', ['code' => $code, 'version' => $version, 'actor_id' => $actor]);

        return (int) $version;
    }

    public function allows(string $code, bool $lock = false): bool
    {
        $value = $this->read($code, $lock);

        return ($value['enabled'] ?? false) === true && ($value['legally_approved'] ?? false) === true;
    }

    private function validateSwitch(array $value): bool
    {
        return count($value) === 2 && is_bool($value['enabled'] ?? null) && is_bool($value['legally_approved'] ?? null)
            && (!$value['enabled'] || $value['legally_approved']);
    }

    private function validateCandidateAi(array $value): bool
    {
        if (count($value) !== 3 || !$this->validateSwitch(array_diff_key($value, ['services' => true]))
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
