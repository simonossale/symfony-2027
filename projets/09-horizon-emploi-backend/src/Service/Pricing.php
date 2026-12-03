<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\PlanKind;
use App\Enum\Role;
use App\Enum\ServiceCode;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Intl\Currencies;

final readonly class Pricing
{
    public function __construct(private Connection $db, private Access $access, private ClockInterface $clock)
    {
    }

    public function createPlan(int $actor, string $code, string $name, PlanKind $kind, int $price, string $currency, int $quota, ?int $days = null, ?string $interval = null): int
    {
        $this->access->requireRole($actor, Role::ADMIN);
        if ($price < 0 || $quota < 1 || !Currencies::exists($currency) || ($days !== null && $days < 1)
            || ($interval !== null && !in_array($interval, ['MONTH', 'YEAR'], true)) || trim($code) === '' || trim($name) === '') {
            throw new DomainViolation('Invalid plan terms.');
        }

        return (int) $this->db->fetchOne('INSERT INTO plan (code, name, kind, price_minor, currency, quota, duration_days, interval_unit, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, true) RETURNING id', [$code, $name, $kind->value, $price, $currency, $quota, $days, $interval]);
    }

    public function deactivatePlan(int $actor, int $plan): void
    {
        $this->access->requireRole($actor, Role::ADMIN);
        $this->db->executeStatement('UPDATE plan SET is_active=false WHERE id=?', [$plan]);
    }

    public function versionTariff(int $actor, ServiceCode $code, int $cost, \DateTimeImmutable $from): int
    {
        $this->access->requireRole($actor, Role::ADMIN);
        $now = $this->clock->now();
        if ($cost <= 0 || $from < $now) {
            throw new DomainViolation('A tariff needs a positive cost and a non-past effective date.');
        }

        return $this->db->transactional(function () use ($actor, $code, $cost, $from, $now): int {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(901, hashtext(?))', [$code->value]);
            $previous = $this->db->fetchAssociative('SELECT id, version, effective_from, effective_until FROM service_tariff
                WHERE service_code=? ORDER BY version DESC LIMIT 1 FOR UPDATE', [$code->value]);
            $start = DateSql::timestamp($from);
            if ($previous !== false) {
                if ($from <= new \DateTimeImmutable($previous['effective_from'])) {
                    throw new DomainViolation('The new tariff must start after the preceding version.');
                }
                if ($previous['effective_until'] === null || $from < new \DateTimeImmutable($previous['effective_until'])) {
                    $this->db->update('service_tariff', ['effective_until' => $start], ['id' => $previous['id']]);
                }
            }

            return (int) $this->db->fetchOne('INSERT INTO service_tariff (service_code, version, credit_cost, effective_from, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?) RETURNING id',
                [$code->value, ($previous === false ? 0 : (int) $previous['version']) + 1, $cost, $start, $actor, DateSql::timestamp($now)]);
        });
    }
}
