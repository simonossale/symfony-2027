<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ExternalJobSource;
use App\Enum\Role;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class ExternalImport
{
    public function __construct(
        private Connection $db,
        private Access $access,
        private ClockInterface $clock,
        private OrmTransaction $transaction,
    ) {
    }

    public function configure(int $admin, string $code, string $name, bool $enabled): int
    {
        $this->access->requireRole($admin, Role::ADMIN);
        if (!preg_match('/\A[a-z0-9-]{1,80}\z/', $code)) {
            throw new DomainViolation('Invalid source code or name.');
        }

        $record = $this->transaction->run(function (EntityManagerInterface $em) use ($code, $name, $enabled): ExternalJobSource {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(910, hashtext(?))', [$code]);
            $id = $this->db->fetchOne('SELECT id FROM external_job_source WHERE code=?', [$code]);
            if ($id === false) {
                $record = new ExternalJobSource($code, $name, $enabled);
                $em->persist($record);

                return $record;
            }
            $record = $em->find(ExternalJobSource::class, (int) $id, LockMode::PESSIMISTIC_WRITE);
            $record->rename($name);
            $enabled ? $record->enable() : $record->disable();

            return $record;
        });

        return $record->getId();
    }

    public function import(int $admin, string $code, int $category, string $json): array
    {
        $this->access->requireRole($admin, Role::ADMIN);
        if (strlen($json) > 1_000_000) {
            throw new DomainViolation('Demonstration snapshot is too large.');
        }
        try {
            $snapshot = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new DomainViolation('Invalid JSON snapshot.', previous: $error);
        }
        if (!is_array($snapshot) || !is_bool($snapshot['complete'] ?? null) || !is_array($snapshot['offers'] ?? null)
            || !array_is_list($snapshot['offers']) || count($snapshot['offers']) > 500) {
            throw new DomainViolation('Invalid snapshot structure.');
        }
        $offers = [];
        foreach ($snapshot['offers'] as $offer) {
            $normalized = $this->normalize($offer);
            if (isset($offers[$normalized['id']]) && $offers[$normalized['id']] !== $normalized) {
                throw new DomainViolation('Snapshot contains conflicting entries.');
            }
            $offers[$normalized['id']] = $normalized;
        }

        return $this->transaction->run(function (EntityManagerInterface $em) use ($code, $category, $snapshot, $offers): array {
            $source = $this->db->fetchOne('SELECT id FROM external_job_source WHERE code=? AND enabled FOR UPDATE', [$code]);
            if ($source === false || $this->db->fetchOne('SELECT id FROM category WHERE id=? AND is_active FOR SHARE', [$category]) === false) {
                throw new DomainViolation('An enabled source and active category are required.');
            }
            $at = $this->clock->now();
            $now = DateSql::timestamp($at);
            foreach ($offers as $offer) {
                $slug = 'external-'.hash('sha256', $source.':'.$offer['id']);
                $this->db->executeStatement(<<<'SQL'
                    INSERT INTO job_offer (external_source_id, external_id, external_url, external_company_name, category_id, title,
                        slug, description, city, contract_type, experience_level, status, published_at, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PUBLISHED', ?, ?, ?)
                    ON CONFLICT (external_source_id, external_id) DO UPDATE
                    SET external_url=EXCLUDED.external_url, external_company_name=EXCLUDED.external_company_name,
                        category_id=EXCLUDED.category_id, title=EXCLUDED.title, description=EXCLUDED.description, city=EXCLUDED.city,
                        contract_type=EXCLUDED.contract_type, experience_level=EXCLUDED.experience_level, status='PUBLISHED',
                        published_at=CASE WHEN job_offer.status='PUBLISHED' THEN job_offer.published_at ELSE EXCLUDED.published_at END,
                        updated_at=EXCLUDED.updated_at
                    WHERE job_offer.status <> 'ARCHIVED'
                    SQL, [$source, $offer['id'], $offer['url'], $offer['company'], $category, $offer['title'],
                    $slug, $offer['description'], $offer['city'], $offer['contract'], $offer['experience'], $now, $now, $now]);
            }
            $closed = 0;
            if ($snapshot['complete']) {
                $closed = $this->db->executeStatement("UPDATE job_offer SET status='CLOSED', updated_at=?
                    WHERE external_source_id=? AND status='PUBLISHED' AND external_id NOT IN (?)",
                    [$now, $source, $offers === [] ? [''] : array_column($offers, 'id')],
                    [ParameterType::STRING, ParameterType::INTEGER, ArrayParameterType::STRING]);
                $em->find(ExternalJobSource::class, (int) $source, LockMode::PESSIMISTIC_WRITE)->recordSync($at);
            }

            return ['received' => count($offers), 'closed' => (int) $closed, 'complete' => $snapshot['complete']];
        });
    }

    private function normalize(mixed $offer): array
    {
        if (!is_array($offer)) {
            throw new DomainViolation('Invalid external offer.');
        }
        $result = [];
        foreach (['id' => 200, 'url' => 2000, 'company' => 180, 'title' => 180,
            'description' => 20000, 'city' => 120, 'contract' => 30, 'experience' => 30] as $field => $max) {
            $value = $offer[$field] ?? null;
            if (!is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > $max) {
                throw new DomainViolation('Invalid external offer field.');
            }
            $result[$field] = trim($value);
        }
        $url = parse_url($result['url']);
        if (!filter_var($result['url'], FILTER_VALIDATE_URL) || ($url['scheme'] ?? null) !== 'https'
            || ($url['host'] ?? null) !== 'offres.example.test' || isset($url['user']) || isset($url['pass']) || isset($url['port'])) {
            throw new DomainViolation('The demo source only accepts HTTPS URLs on offres.example.test.');
        }

        return $result;
    }
}
