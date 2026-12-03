<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\Role;
use App\Entity\PlatformSetting;
use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class PlatformPolicy
{
    public function __construct(
        private Connection $db,
        private Access $access,
        private ClockInterface $clock,
        private OrmTransaction $transaction,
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
        $setting = $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $code, $value, $expectedVersion): PlatformSetting {
            // Also serialize creation when the code has no existing row to lock.
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(907, hashtext(?))', [$code]);
            $id = $this->db->fetchOne('SELECT id FROM platform_setting WHERE code=?', [$code]);
            $user = $em->getReference(User::class, $actor);
            $now = $this->clock->now();

            if ($id === false && $expectedVersion === 0) {
                $setting = new PlatformSetting($code, $value, $user, $now, 1);
                $em->persist($setting);

                return $setting;
            }
            $setting = $id === false ? null : $em->find(PlatformSetting::class, (int) $id, LockMode::PESSIMISTIC_WRITE);
            if ($setting === null || $setting->getVersion() !== $expectedVersion) {
                throw new DomainViolation('Platform setting was updated by another request.');
            }
            $setting->changeValue($value, $user, $now);

            return $setting;
        });
        $this->logger->info('Platform setting updated.', ['code' => $code, 'version' => $setting->getVersion(), 'actor_id' => $actor]);

        return $setting->getVersion();
    }

    public function allows(string $code, bool $lock = false): bool
    {
        $value = $this->read($code, $lock);

        return ($value['enabled'] ?? false) === true && ($value['legally_approved'] ?? false) === true;
    }

}
