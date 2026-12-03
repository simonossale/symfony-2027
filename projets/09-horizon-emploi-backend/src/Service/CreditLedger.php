<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\ConsumptionStatus;
use App\Enum\ServiceCode;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final readonly class CreditLedger
{
    public function __construct(private Connection $db)
    {
    }

    /** Call within the transaction holding the candidate profile lock. */
    public function freeLot(int $candidate, \DateTimeImmutable $at): ?int
    {
        [$first, $end] = DateSql::utcMonth($at);
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO entitlement (candidate_id, kind, quota, used, valid_from, valid_until, month_start, updated_at)
            VALUES (?, 'FREE_APPLICATION', 5, 0, ?, ?, ?, ?) ON CONFLICT DO NOTHING
            SQL, [$candidate, DateSql::timestamp($first), DateSql::timestamp($end), $first->format('Y-m-d'), DateSql::timestamp($at)]);
        $id = $this->db->fetchOne("SELECT id FROM entitlement WHERE candidate_id=? AND month_start=?
            AND kind='FREE_APPLICATION' AND used<quota FOR UPDATE", [$candidate, $first->format('Y-m-d')]);

        return $id === false ? null : (int) $id;
    }

    public function tariff(ServiceCode $service, \DateTimeImmutable $at): array
    {
        $time = DateSql::timestamp($at);

        return $this->db->fetchAssociative('SELECT id, credit_cost FROM service_tariff
            WHERE service_code=? AND effective_from<=? AND (effective_until IS NULL OR effective_until>?) FOR SHARE',
            [$service->value, $time, $time]) ?: throw new DomainViolation('No effective service tariff.');
    }

    /** @return array<int, int> */
    public function universalLots(int $candidate, int $cost, \DateTimeImmutable $at): array
    {
        $time = DateSql::timestamp($at);
        $lots = $this->db->fetchAllAssociative("SELECT id, quota-used AS remaining FROM entitlement
            WHERE candidate_id=? AND kind='UNIVERSAL_CREDIT' AND used<quota AND revoked_at IS NULL AND valid_from<=?
            AND (valid_until IS NULL OR valid_until>?) ORDER BY id FOR UPDATE", [$candidate, $time, $time]);
        $allocation = [];
        foreach ($lots as $lot) {
            $units = min($cost, (int) $lot['remaining']);
            $allocation[(int) $lot['id']] = $units;
            $cost -= $units;
            if ($cost === 0) {
                return $allocation;
            }
        }

        throw new DomainViolation('Insufficient universal credits.');
    }

    public function apply(array $lots, string $operation, \DateTimeImmutable $at, ?int $application = null, ?int $analysis = null): void
    {
        $time = DateSql::timestamp($at);
        $status = $application === null ? ConsumptionStatus::RESERVED : ConsumptionStatus::COMMITTED;
        foreach ($lots as $id => $units) {
            $this->db->executeStatement('UPDATE entitlement SET used=used+?, updated_at=? WHERE id=?', [$units, $time, $id]);
            $this->db->insert('credit_consumption', [
                'entitlement_id' => $id, 'application_id' => $application, 'analysis_id' => $analysis, 'units' => $units,
                'status' => $status->value, 'allocation_key' => hash('sha256', $operation.':'.$id),
                'operation_key' => $operation, 'created_at' => $time, 'finalized_at' => $application === null ? null : $time,
            ]);
        }
    }

    /** Call within the transaction holding the analysis lock. */
    public function settle(int $analysis, bool $success, \DateTimeImmutable $at): void
    {
        $rows = $this->db->fetchAllAssociative("SELECT c.id, c.entitlement_id, c.units FROM credit_consumption c
            JOIN entitlement e ON e.id=c.entitlement_id WHERE c.analysis_id=? AND c.status='RESERVED'
            ORDER BY e.id FOR UPDATE OF e, c", [$analysis]);
        $now = DateSql::timestamp($at);
        foreach ($rows as $row) {
            $this->db->update('credit_consumption', ['status' => $success ? 'COMMITTED' : 'RELEASED', 'finalized_at' => $now], ['id' => $row['id']]);
            if (!$success) {
                $this->db->executeStatement('UPDATE entitlement SET used=used-?, updated_at=? WHERE id=?', [$row['units'], $now, $row['entitlement_id']]);
            }
        }
    }

    public function balances(int $candidate, \DateTimeImmutable $at): array
    {
        [$month] = DateSql::utcMonth($at);
        $time = DateSql::timestamp($at);
        $free = $this->db->fetchOne("SELECT quota-used FROM entitlement WHERE candidate_id=? AND kind='FREE_APPLICATION' AND month_start=?",
            [$candidate, $month->format('Y-m-d')]);
        $universal = $this->db->fetchOne("SELECT COALESCE(SUM(quota-used), 0) FROM entitlement WHERE candidate_id=?
            AND kind='UNIVERSAL_CREDIT' AND revoked_at IS NULL AND valid_from<=? AND (valid_until IS NULL OR valid_until>?)",
            [$candidate, $time, $time], [ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING]);

        return ['free' => $free === false ? 5 : (int) $free, 'universal' => (int) $universal];
    }
}
