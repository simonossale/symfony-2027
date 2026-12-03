<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CandidateProfile;
use App\Entity\Category;
use App\Entity\Skill;
use App\Entity\User;
use App\Enum\Role;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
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
        private OrmTransaction $transaction,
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
        if ($role === Role::CANDIDATE || mb_strlen($password) < 12 || mb_strlen($password) > 128) {
            throw new DomainViolation('Invalid staff account.');
        }
        $user = new User($email, '', $role, true, $this->clock->now(), $firstName, $lastName);
        $user->updateIdentity($email, $firstName, $lastName, null);
        $user->replacePasswordHash($this->hasher->hashPassword($user, $password));
        $this->transaction->run(static fn (EntityManagerInterface $em) => $em->persist($user));
        $this->audit->info('Staff account created.', ['actor_id' => $actor, 'target_id' => $user->getId(), 'role' => $role->value]);

        return $user->getId();
    }

    public function changeAccount(int $actor, int $target, bool $active, Role $role): void
    {
        $this->access->requireRole($actor, Role::ADMIN);
        if ($actor === $target && (!$active || $role !== Role::ADMIN)) {
            throw new DomainViolation('An administrator cannot remove their own access.');
        }
        $this->transaction->run(function (EntityManagerInterface $em) use ($target, $active, $role): void {
            $account = $em->find(User::class, $target, LockMode::PESSIMISTIC_WRITE)
                ?? throw new DomainViolation('Unknown account.');
            $previous = $account->getRole();
            $account->changeRole($role);
            $active ? $account->activate() : $account->deactivate();
            if ($role === Role::CANDIDATE && $previous !== Role::CANDIDATE) {
                // The profile trigger checks the role already stored in PostgreSQL.
                $em->flush();
                $em->persist(new CandidateProfile($account, $this->clock->now()));
            }
        });
        $this->audit->info('Account state changed.', ['actor_id' => $actor, 'target_id' => $target, 'active' => $active, 'role' => $role->value]);
    }

    public function saveCategory(int $actor, string $slug, string $name, bool $active = true): int
    {
        $this->access->requireRole($actor, Role::ADMIN);
        if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) || strlen($slug) > 140) {
            throw new DomainViolation('Invalid category slug.');
        }
        $category = $this->transaction->run(function (EntityManagerInterface $em) use ($slug, $name, $active): Category {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(908, hashtext(?))', [$slug]);
            $id = $this->db->fetchOne('SELECT id FROM category WHERE slug=?', [$slug]);
            if ($id === false) {
                $category = new Category($name, $slug, $active);
                $em->persist($category);

                return $category;
            }
            $category = $em->find(Category::class, (int) $id, LockMode::PESSIMISTIC_WRITE);
            $category->rename($name);
            $active ? $category->activate() : $category->deactivate();

            return $category;
        });

        return $category->getId();
    }

    public function saveSkill(int $actor, string $name, ?int $skill = null): int
    {
        $this->access->requireRole($actor, Role::ADMIN);
        $record = $this->transaction->run(function (EntityManagerInterface $em) use ($name, $skill): Skill {
            if ($skill !== null) {
                $record = $em->find(Skill::class, $skill, LockMode::PESSIMISTIC_WRITE)
                    ?? throw new DomainViolation('Unknown skill.');
                $record->rename($name);

                return $record;
            }

            $name = Skill::normalize($name);
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(909, hashtext(?))', [$name]);
            $record = $em->getRepository(Skill::class)->findOneBy(['name' => $name]);
            if ($record === null) {
                $record = new Skill($name);
                $em->persist($record);
            }

            return $record;
        });

        return $record->getId();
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
