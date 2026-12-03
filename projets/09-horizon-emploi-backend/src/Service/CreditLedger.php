<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AiAnalysis;
use App\Entity\Application;
use App\Entity\CreditConsumption;
use App\Entity\Entitlement;
use App\Entity\ServiceTariff;
use App\Enum\ConsumptionStatus;
use App\Enum\ServiceCode;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;

final readonly class CreditLedger
{
    public function __construct(private Connection $db)
    {
    }

    /** Call within the transaction holding the candidate profile lock. */
    public function freeLot(EntityManagerInterface $em, int $candidate, \DateTimeImmutable $at): ?Entitlement
    {
        [$first, $end] = DateSql::utcMonth($at);
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO entitlement (candidate_id, kind, quota, used, valid_from, valid_until, month_start, updated_at)
            VALUES (?, 'FREE_APPLICATION', 5, 0, ?, ?, ?, ?) ON CONFLICT DO NOTHING
            SQL, [$candidate, DateSql::timestamp($first), DateSql::timestamp($end), $first->format('Y-m-d'), DateSql::timestamp($at)]);
        $id = $this->db->fetchOne("SELECT id FROM entitlement WHERE candidate_id=? AND month_start=?
            AND kind='FREE_APPLICATION' AND used<quota FOR UPDATE", [$candidate, $first->format('Y-m-d')]);

        return $id === false ? null : $em->find(Entitlement::class, (int) $id, LockMode::PESSIMISTIC_WRITE);
    }

    public function tariff(EntityManagerInterface $em, ServiceCode $service, \DateTimeImmutable $at): ServiceTariff
    {
        $time = DateSql::timestamp($at);
        $id = $this->db->fetchOne('SELECT id FROM service_tariff
            WHERE service_code=? AND effective_from<=? AND (effective_until IS NULL OR effective_until>?) FOR SHARE',
            [$service->value, $time, $time]);

        return $id === false ? throw new DomainViolation('No effective service tariff.')
            : $em->find(ServiceTariff::class, (int) $id, LockMode::PESSIMISTIC_READ);
    }

    /** @return list<array{Entitlement, int}> */
    public function universalLots(EntityManagerInterface $em, int $candidate, int $cost, \DateTimeImmutable $at): array
    {
        $time = DateSql::timestamp($at);
        $ids = $this->db->fetchFirstColumn("SELECT id FROM entitlement
            WHERE candidate_id=? AND kind='UNIVERSAL_CREDIT' AND used<quota AND revoked_at IS NULL AND valid_from<=?
            AND (valid_until IS NULL OR valid_until>?) ORDER BY id FOR UPDATE", [$candidate, $time, $time]);
        $allocation = [];
        foreach ($ids as $id) {
            $lot = $em->find(Entitlement::class, (int) $id, LockMode::PESSIMISTIC_WRITE);
            $units = min($cost, $lot->remaining($at));
            $allocation[] = [$lot, $units];
            $cost -= $units;
            if ($cost === 0) {
                return $allocation;
            }
        }

        throw new DomainViolation('Insufficient universal credits.');
    }

    /** @param list<array{Entitlement, int}> $lots */
    public function apply(
        EntityManagerInterface $em,
        array $lots,
        string $operation,
        \DateTimeImmutable $at,
        Application|AiAnalysis $target,
    ): void {
        foreach ($lots as [$lot, $units]) {
            $lot->reserve($units, $at);
            $consumption = new CreditConsumption($lot, $units, ConsumptionStatus::RESERVED,
                hash('sha256', $operation.':'.$lot->getId()), $operation, $at,
                application: $target instanceof Application ? $target : null,
                analysis: $target instanceof AiAnalysis ? $target : null);
            if ($target instanceof Application) {
                $consumption->commit($at);
            }
            $em->persist($consumption);
        }
    }

    /** Call within the transaction holding the analysis lock. */
    public function settle(EntityManagerInterface $em, int $analysis, bool $success, \DateTimeImmutable $at): void
    {
        $ids = $this->db->fetchFirstColumn("SELECT c.id FROM credit_consumption c
            JOIN entitlement e ON e.id=c.entitlement_id WHERE c.analysis_id=? AND c.status='RESERVED'
            ORDER BY e.id FOR UPDATE OF e, c", [$analysis]);
        foreach ($ids as $id) {
            $record = $em->find(CreditConsumption::class, (int) $id, LockMode::PESSIMISTIC_WRITE);
            $em->refresh($record->getEntitlement());
            $success ? $record->commit($at) : $record->release($at);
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
