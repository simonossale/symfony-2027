<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Skill;
use App\Entity\User;
use App\Enum\Role;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class Backoffice
{
    public function __construct(
        private Connection $db,
        private Access $access,
        private ClockInterface $clock,
        private UserPasswordHasherInterface $hasher,
        #[Autowire(service: 'monolog.logger.audit')] private LoggerInterface $audit,
    ) {
    }

    public function createStaff(
        int $actor,
        string $email,
        #[\SensitiveParameter] string $password,
        string $firstName,
        string $lastName,
        Role $role,
    ): int {
        $this->access->requireRole($actor, Role::ADMIN);
        $email = User::normalizeEmail($email);
        if ($role === Role::CANDIDATE || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180
            || mb_strlen($password) < 12 || mb_strlen($password) > 128
            || trim($firstName) === '' || trim($lastName) === '' || mb_strlen($firstName) > 100 || mb_strlen($lastName) > 100) {
            throw new DomainViolation('Invalid staff account.');
        }
        $now = $this->clock->now();
        $user = new User($email, '', $role, true, $now, trim($firstName), trim($lastName));
        $id = (int) $this->db->fetchOne('INSERT INTO app_user (email, password_hash, role, is_active, created_at, first_name, last_name)
            VALUES (?, ?, ?, true, ?, ?, ?) RETURNING id',
            [$email, $this->hasher->hashPassword($user, $password), $role->value, DateSql::timestamp($now), $user->getFirstName(), $user->getLastName()]);
        $this->audit->info('Staff account created.', ['actor_id' => $actor, 'target_id' => $id, 'role' => $role->value]);

        return $id;
    }

    public function changeAccount(int $actor, int $target, bool $active, Role $role): void
    {
        $this->access->requireRole($actor, Role::ADMIN);
        if ($actor === $target && (!$active || $role !== Role::ADMIN)) {
            throw new DomainViolation('An administrator cannot remove their own access.');
        }
        $this->db->transactional(function () use ($target, $active, $role): void {
            $previous = $this->db->fetchOne('SELECT role FROM app_user WHERE id=? FOR NO KEY UPDATE', [$target]);
            if ($previous === false) {
                throw new DomainViolation('Unknown account.');
            }
            $this->db->executeStatement('UPDATE app_user SET is_active=?, role=? WHERE id=?',
                [$active, $role->value, $target], [\Doctrine\DBAL\ParameterType::BOOLEAN, \Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ParameterType::INTEGER]);
            if ($role === Role::CANDIDATE && $previous !== Role::CANDIDATE->value) {
                $this->db->insert('candidate_profile', ['user_id' => $target, 'updated_at' => DateSql::timestamp($this->clock->now())]);
            }
        });
        $this->audit->info('Account state changed.', ['actor_id' => $actor, 'target_id' => $target, 'active' => $active, 'role' => $role->value]);
    }

    public function saveCategory(int $actor, string $slug, string $name, bool $active = true): int
    {
        $this->access->requireRole($actor, Role::ADMIN);
        if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) || strlen($slug) > 140 || trim($name) === '' || mb_strlen($name) > 120) {
            throw new DomainViolation('Invalid category.');
        }

        return (int) $this->db->fetchOne('INSERT INTO category (slug, name, is_active) VALUES (?, ?, ?)
            ON CONFLICT (slug) DO UPDATE SET name=EXCLUDED.name, is_active=EXCLUDED.is_active RETURNING id',
            [$slug, trim($name), $active], [\Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ParameterType::BOOLEAN]);
    }

    public function saveSkill(int $actor, string $name, ?int $skill = null): int
    {
        $this->access->requireRole($actor, Role::ADMIN);
        $name = Skill::normalize($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new DomainViolation('Invalid skill.');
        }
        if ($skill === null) {
            return (int) $this->db->fetchOne('INSERT INTO skill (name) VALUES (?) ON CONFLICT (name) DO UPDATE SET name=EXCLUDED.name RETURNING id', [$name]);
        }
        if ($this->db->update('skill', ['name' => $name], ['id' => $skill]) !== 1) {
            throw new DomainViolation('Unknown skill.');
        }

        return $skill;
    }

    public function recruitmentOverview(int $actor, string $purpose): array
    {
        $this->authorizeAudit($actor, $purpose);
        $this->audit->info('Recruitment overview read.', ['actor_id' => $actor, 'purpose' => $purpose]);

        return [
            'companies' => (int) $this->db->fetchOne('SELECT count(*) FROM company WHERE is_active'),
            'offers' => $this->db->fetchAllAssociative('SELECT status, count(*) AS total FROM job_offer GROUP BY status ORDER BY status'),
            'applications' => $this->db->fetchAllAssociative('SELECT status, count(*) AS total FROM application GROUP BY status ORDER BY status'),
            'interviews' => $this->db->fetchAllAssociative('SELECT status, count(*) AS total FROM interview GROUP BY status ORDER BY status'),
        ];
    }

    public function financeOverview(int $actor, string $purpose): array
    {
        $this->authorizeAudit($actor, $purpose);
        $this->audit->info('Finance overview read.', ['actor_id' => $actor, 'purpose' => $purpose]);

        return [
            'orders' => $this->db->fetchAllAssociative('SELECT status, currency, count(*) AS total, sum(amount_minor) AS amount
                FROM recruitment_order GROUP BY status, currency ORDER BY status, currency'),
            'payments' => $this->db->fetchAllAssociative('SELECT status, currency, count(*) AS total, sum(refunded_minor) AS refunded
                FROM payment GROUP BY status, currency ORDER BY status, currency'),
            'subscriptions' => $this->db->fetchAllAssociative('SELECT status, count(*) AS total FROM subscription GROUP BY status ORDER BY status'),
            'rights' => $this->db->fetchAllAssociative('SELECT kind, count(*) AS total, sum(quota-used) AS remaining
                FROM entitlement WHERE revoked_at IS NULL GROUP BY kind ORDER BY kind'),
            'ai_attempts' => $this->db->fetchAllAssociative('SELECT provider, model, currency, count(*) AS total,
                sum(cost_minor_estimate) AS estimated_cost FROM ai_usage GROUP BY provider, model, currency ORDER BY provider, model, currency'),
        ];
    }

    private function authorizeAudit(int $actor, string $purpose): void
    {
        $this->access->requireRole($actor, Role::ADMIN);
        if (!in_array($purpose, ['SUPERVISION', 'RECONCILIATION', 'SUPPORT'], true)) {
            throw new DomainViolation('A recognized audit purpose is required.');
        }
    }
}
