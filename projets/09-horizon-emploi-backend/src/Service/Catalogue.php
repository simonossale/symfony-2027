<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Category;
use App\Entity\Company;
use App\Entity\Entitlement;
use App\Entity\JobOffer;
use App\Entity\User;
use App\Enum\JobOfferStatus;
use App\Enum\Role;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class Catalogue
{
    public function __construct(
        private Connection $db,
        private Access $access,
        private ClockInterface $clock,
        private OrmTransaction $transaction,
    ) {
    }

    public function saveCompany(int $actor, string $name, ?int $company = null): int
    {
        $this->access->requireRole($actor, Role::RECRUITER);
        $record = $this->transaction->run(function (EntityManagerInterface $em) use ($name, $company): Company {
            if ($company === null) {
                $record = new Company($name, true, $this->clock->now());
                $em->persist($record);

                return $record;
            }
            $record = $em->find(Company::class, $company, LockMode::PESSIMISTIC_WRITE)
                ?? throw new DomainViolation('Unknown company.');
            $record->rename($name);

            return $record;
        });

        return $record->getId();
    }

    public function deactivateCompany(int $actor, int $company): void
    {
        $this->access->requireRole($actor, Role::RECRUITER);
        $this->transaction->run(static function (EntityManagerInterface $em) use ($company): void {
            $em->find(Company::class, $company, LockMode::PESSIMISTIC_WRITE)?->deactivate();
        });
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
        $record = $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $company, $category, $title, $slug, $description, $city, $contract, $experience, $deadline, $offer): JobOffer {
            $record = $offer === null ? null : $this->lockedOffer($em, $offer);
            if ($record !== null) {
                $this->access->recruiter($actor, $record->getResponsibleRecruiter()?->getId());
                if ($record->getCompany()?->getId() !== $company) {
                    throw new DomainViolation('Offer belongs to another company.');
                }
            }
            $owner = $em->find(Company::class, $company, LockMode::PESSIMISTIC_READ);
            $classification = $em->find(Category::class, $category, LockMode::PESSIMISTIC_READ);
            if ($owner?->getIsActive() !== true || $classification?->getIsActive() !== true) {
                throw new DomainViolation('An active company and category are required.');
            }
            $now = $this->clock->now();
            if ($record !== null) {
                $record->edit($classification, $title, $slug, $description, $city, $contract, $experience, $deadline, $now);

                return $record;
            }

            $recruiter = $em->getReference(User::class, $actor);
            $record = new JobOffer($classification, $title, $slug, $description, $city, $contract, $experience,
                JobOfferStatus::DRAFT, $now, $now, company: $owner, responsibleRecruiter: $recruiter,
                createdBy: $recruiter, deadlineAt: $deadline);
            $em->persist($record);

            return $record;
        });

        return $record->getId();
    }

    public function transition(int $actor, int $offer, string $transition, ?int $publicationEntitlement = null): void
    {
        $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $offer, $transition, $publicationEntitlement): void {
            $record = $this->lockedOffer($em, $offer);
            $this->access->recruiter($actor, $record->getResponsibleRecruiter()?->getId());
            $now = $this->clock->now();
            $entitlement = null;
            if (in_array($transition, ['publish', 'reopen'], true)) {
                $em->refresh($record->getCompany(), LockMode::PESSIMISTIC_READ);
                $em->refresh($record->getCategory(), LockMode::PESSIMISTIC_READ);
                $em->refresh($record->getResponsibleRecruiter(), LockMode::PESSIMISTIC_READ);
                if ($transition === 'publish' && $publicationEntitlement !== null && $record->getPublicationEntitlement() === null) {
                    $entitlement = $em->find(Entitlement::class, $publicationEntitlement, LockMode::PESSIMISTIC_WRITE)
                        ?? throw new DomainViolation('Publication entitlement is unavailable for this offer.');
                }
                if ($transition === 'reopen' && $publicationEntitlement !== null && $record->getPublicationEntitlement() === null) {
                    throw new DomainViolation('A reopened offer cannot receive a new publication entitlement.');
                }
            }

            match ($transition) {
                'publish' => $record->publish($now, $entitlement),
                'unpublish' => $record->unpublish($now),
                'close' => $record->close($now),
                'reopen' => $record->reopen($now),
                'archive' => $record->archive($now),
                default => throw new DomainViolation('Offer transition is unavailable.'),
            };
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

    private function lockedOffer(EntityManagerInterface $em, int $id): JobOffer
    {
        return $em->find(JobOffer::class, $id, LockMode::PESSIMISTIC_WRITE)
            ?? throw new DomainViolation('Unknown offer.');
    }
}
