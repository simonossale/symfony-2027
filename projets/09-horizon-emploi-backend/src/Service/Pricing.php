<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Plan;
use App\Entity\ServiceTariff;
use App\Entity\User;
use App\Enum\PlanKind;
use App\Enum\Role;
use App\Enum\ServiceCode;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Intl\Currencies;

final readonly class Pricing
{
    public function __construct(
        private Connection $db,
        private Access $access,
        private ClockInterface $clock,
        private OrmTransaction $transaction,
    ) {
    }

    public function createPlan(int $actor, string $code, string $name, PlanKind $kind, int $price, string $currency, int $quota, ?int $days = null, ?string $interval = null): int
    {
        $this->access->requireRole($actor, Role::ADMIN);
        if ($price < 0 || $quota < 1 || !Currencies::exists($currency) || ($days !== null && $days < 1)
            || ($interval !== null && !in_array($interval, ['MONTH', 'YEAR'], true)) || trim($code) === '' || trim($name) === '') {
            throw new DomainViolation('Invalid plan terms.');
        }

        $plan = new Plan($code, $name, $kind, $price, $currency, $quota, true, $days, $interval);
        $this->transaction->run(static fn (EntityManagerInterface $em) => $em->persist($plan));

        return $plan->getId();
    }

    public function deactivatePlan(int $actor, int $plan): void
    {
        $this->access->requireRole($actor, Role::ADMIN);
        $this->transaction->run(static function (EntityManagerInterface $em) use ($plan): void {
            $em->find(Plan::class, $plan, LockMode::PESSIMISTIC_WRITE)?->deactivate();
        });
    }

    public function versionTariff(int $actor, ServiceCode $code, int $cost, \DateTimeImmutable $from): int
    {
        $this->access->requireRole($actor, Role::ADMIN);
        $now = $this->clock->now();
        if ($cost <= 0 || $from < $now) {
            throw new DomainViolation('A tariff needs a positive cost and a non-past effective date.');
        }

        $tariff = $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $code, $cost, $from, $now): ServiceTariff {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(901, hashtext(?))', [$code->value]);
            $id = $this->db->fetchOne('SELECT id FROM service_tariff WHERE service_code=? ORDER BY version DESC LIMIT 1', [$code->value]);
            $previous = $id === false ? null : $em->find(ServiceTariff::class, (int) $id, LockMode::PESSIMISTIC_WRITE);
            if ($previous !== null) {
                if ($from <= $previous->getEffectiveFrom()) {
                    throw new DomainViolation('The new tariff must start after the preceding version.');
                }
                if ($previous->isEffectiveAt($from)) {
                    $previous->endAt($from);
                    // The exclusion constraint needs the earlier window closed before the new INSERT.
                    $em->flush();
                }
            }
            $record = new ServiceTariff($code, ($previous?->getVersion() ?? 0) + 1, $cost, $from,
                $em->getReference(User::class, $actor), $now);
            $em->persist($record);

            return $record;
        });

        return $tariff->getId();
    }
}
