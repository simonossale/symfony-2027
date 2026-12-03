<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\JobOfferStatus;
use App\Enum\Role;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Workflow\WorkflowInterface;

final readonly class Catalogue
{
    public function __construct(
        private Connection $db,
        private Access $access,
        private ClockInterface $clock,
        #[Autowire(service: 'state_machine.job_offer')] private WorkflowInterface $workflow,
    ) {
    }

    public function saveCompany(int $actor, string $name, ?int $company = null): int
    {
        $this->access->requireRole($actor, Role::RECRUITER);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 180) {
            throw new DomainViolation('Invalid company name.');
        }
        if ($company === null) {
            return (int) $this->db->fetchOne('INSERT INTO company (name, is_active, created_at) VALUES (?, true, ?) RETURNING id',
                [$name, DateSql::timestamp($this->clock->now())]);
        }
        if ($this->db->update('company', ['name' => $name], ['id' => $company]) !== 1) {
            throw new DomainViolation('Unknown company.');
        }

        return $company;
    }

    public function deactivateCompany(int $actor, int $company): void
    {
        $this->access->requireRole($actor, Role::RECRUITER);
        $this->db->executeStatement('UPDATE company SET is_active=false WHERE id=?', [$company]);
    }

    public function saveOffer(
        int $actor,
        int $company,
        int $category,
        string $title,
        string $slug,
        string $description,
        string $city,
        string $contract,
        string $experience,
        \DateTimeImmutable $deadline,
        ?int $offer = null,
    ): int {
        $this->access->requireRole($actor, Role::RECRUITER);
        $now = DateSql::timestamp($this->clock->now());
        if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) || trim($title) === '' || trim($description) === '') {
            throw new DomainViolation('Title, description and a valid slug are required.');
        }

        return $this->db->transactional(function () use ($actor, $company, $category, $title, $slug, $description, $city, $contract, $experience, $deadline, $offer, $now): int {
            $values = [
                'category_id' => $category, 'title' => trim($title), 'slug' => $slug, 'description' => trim($description),
                'city' => trim($city), 'contract_type' => $contract, 'experience_level' => $experience,
                'deadline_at' => DateSql::timestamp($deadline), 'updated_at' => $now,
            ];
            if ($offer !== null) {
                $existing = $this->lockedOffer($offer);
                $this->access->recruiter($actor, $existing);
                if ($existing['status'] === JobOfferStatus::ARCHIVED->value || (int) $existing['company_id'] !== $company
                    || ($existing['status'] === JobOfferStatus::PUBLISHED->value && $deadline <= $this->clock->now())) {
                    throw new DomainViolation('Offer is archived, belongs to another company or has an invalid deadline.');
                }
            }
            if ($this->db->fetchOne('SELECT id FROM company WHERE id=? AND is_active FOR SHARE', [$company]) === false
                || $this->db->fetchOne('SELECT id FROM category WHERE id=? AND is_active FOR SHARE', [$category]) === false) {
                throw new DomainViolation('An active company and category are required.');
            }
            if ($offer !== null) {
                $this->db->update('job_offer', $values, ['id' => $offer]);

                return $offer;
            }
            $values += ['company_id' => $company, 'responsible_recruiter_id' => $actor, 'created_by_user_id' => $actor,
                'status' => JobOfferStatus::DRAFT->value, 'created_at' => $now];
            $this->db->insert('job_offer', $values);

            return (int) $this->db->lastInsertId();
        });
    }

    public function transition(int $actor, int $offer, string $transition, ?int $publicationEntitlement = null): void
    {
        $this->db->transactional(function () use ($actor, $offer, $transition, $publicationEntitlement): void {
            $row = $this->lockedOffer($offer);
            $this->access->recruiter($actor, $row);
            $status = new WorkflowStatus($row['status']);
            if (!$this->workflow->can($status, $transition)) {
                throw new DomainViolation('Offer transition is unavailable.');
            }
            $this->workflow->apply($status, $transition);
            $now = $this->clock->now();
            $timestamp = DateSql::timestamp($now);
            $changes = ['status' => $status->status, 'updated_at' => $timestamp];
            if ($status->status === JobOfferStatus::PUBLISHED->value) {
                if ($row['deadline_at'] === null || new \DateTimeImmutable($row['deadline_at']) <= $now
                    || $this->db->fetchOne('SELECT id FROM company WHERE id=? AND is_active FOR SHARE', [$row['company_id']]) === false
                    || $this->db->fetchOne('SELECT id FROM category WHERE id=? AND is_active FOR SHARE', [$row['category_id']]) === false) {
                    throw new DomainViolation('An active company and category and a future deadline are required.');
                }
                $changes['published_at'] = $timestamp;
                if ($publicationEntitlement !== null && $row['publication_entitlement_id'] === null) {
                    $debited = $this->db->executeStatement("UPDATE entitlement SET used=used+1, updated_at=?
                        WHERE id=? AND company_id=? AND kind='PUBLICATION' AND used<quota AND revoked_at IS NULL
                        AND valid_from<=? AND (valid_until IS NULL OR valid_until>?)",
                        [$timestamp, $publicationEntitlement, $row['company_id'], $timestamp, $timestamp]);
                    if ($debited !== 1 || $row['published_at'] !== null) {
                        throw new DomainViolation('Publication entitlement is unavailable for this offer.');
                    }
                    $changes['publication_entitlement_id'] = $publicationEntitlement;
                }
            }
            $this->db->update('job_offer', $changes, ['id' => $offer]);
        });
    }

    public function search(string $term = '', ?int $category = null, int $page = 1): array
    {
        if ($page < 1 || $page > 10000) {
            throw new DomainViolation('Invalid catalogue page.');
        }
        $like = '%'.strtr(trim($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $now = DateSql::timestamp($this->clock->now());

        return $this->db->fetchAllAssociative(<<<'SQL'
            SELECT j.id, j.title, j.slug, j.city, j.contract_type, j.external_url FROM job_offer j
            JOIN category c ON c.id=j.category_id AND c.is_active
            LEFT JOIN company company ON company.id=j.company_id
            LEFT JOIN external_job_source source ON source.id=j.external_source_id
            WHERE j.status='PUBLISHED' AND (j.deadline_at IS NULL OR j.deadline_at>?)
                AND (company.is_active OR source.enabled)
                AND (j.title ILIKE ? ESCAPE '!' OR j.city ILIKE ? ESCAPE '!')
                AND (CAST(? AS bigint) IS NULL OR j.category_id=?)
            ORDER BY j.published_at DESC, j.id DESC LIMIT 25 OFFSET ?
            SQL, [$now, $like, $like, $category, $category, ($page - 1) * 25]);
    }

    public function expire(): int
    {
        $now = DateSql::timestamp($this->clock->now());

        return (int) $this->db->executeStatement("UPDATE job_offer SET status='CLOSED', updated_at=?
            WHERE external_source_id IS NULL AND status='PUBLISHED' AND deadline_at<=?", [$now, $now]);
    }

    public function detail(string $slug): ?array
    {
        $now = DateSql::timestamp($this->clock->now());
        $offer = $this->db->fetchAssociative(<<<'SQL'
            SELECT j.id, j.title, j.slug, j.description, j.city, j.contract_type, j.experience_level, j.deadline_at,
                j.external_url, COALESCE(company.name, j.external_company_name) AS company, c.name AS category
            FROM job_offer j JOIN category c ON c.id=j.category_id AND c.is_active
            LEFT JOIN company company ON company.id=j.company_id
            LEFT JOIN external_job_source source ON source.id=j.external_source_id
            WHERE j.slug=? AND j.status='PUBLISHED' AND (j.deadline_at IS NULL OR j.deadline_at>?)
                AND (company.is_active OR source.enabled)
            SQL, [$slug, $now]);

        return $offer === false ? null : $offer;
    }

    private function lockedOffer(int $id): array
    {
        return $this->db->fetchAssociative('SELECT * FROM job_offer WHERE id=? FOR UPDATE', [$id])
            ?: throw new DomainViolation('Unknown offer.');
    }
}
