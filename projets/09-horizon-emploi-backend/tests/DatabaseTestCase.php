<?php

declare(strict_types=1);

namespace App\Tests;

use App\Enum\Role;
use App\Service\DateSql;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

abstract class DatabaseTestCase extends KernelTestCase
{
    protected Connection $db;
    protected MockClock $clock;
    protected string $tag;
    protected int $recruiter;
    protected int $admin;
    protected int $user;
    protected int $candidate;
    protected int $company;
    protected int $category;
    protected int $resume;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $this->db = $container->get('doctrine.dbal.default_connection');
        $target = $this->db->fetchAssociative("SELECT current_database() AS name, current_setting('server_version_num')::int AS version");
        self::assertSame('horizon_emploi_backend_test', $target['name'], 'The test database must be disposable.');
        self::assertSame(17, intdiv((int) $target['version'], 10000));
        $this->clock = $container->get('test.clock');
        $this->tag = bin2hex(random_bytes(6));
        $this->recruiter = $this->staff(Role::RECRUITER);
        $this->admin = $this->staff(Role::ADMIN);
        [$this->user, $this->candidate, $this->resume] = $this->candidate();
        $this->category = (int) $this->db->fetchOne("INSERT INTO category (name, slug, is_active) VALUES ('Demo', ?, true) RETURNING id",
            ['demo-'.$this->tag]);
        $this->company = $container->get('test.catalogue')->saveCompany($this->recruiter, 'Entreprise fictive '.$this->tag);
    }

    protected function staff(Role $role): int
    {
        return (int) $this->db->fetchOne("INSERT INTO app_user (email, password_hash, role, is_active, created_at, first_name, last_name)
            VALUES (?, 'disabled-fixture', ?, true, ?, 'Fictif', 'Agence') RETURNING id",
            [$this->tag.'-'.bin2hex(random_bytes(4)).'@example.test', $role->value, DateSql::timestamp($this->clock->now())]);
    }

    /** @return array{int, int, int} */
    protected function candidate(): array
    {
        $profile = self::getContainer()->get('test.registration')->register(
            $this->tag.'-'.bin2hex(random_bytes(4)).'@example.test', bin2hex(random_bytes(16)), 'Fictif', 'Candidat',
        );
        $user = $profile->getUser()->getId();
        $resume = self::getContainer()->get('test.resumes')->store($user, 'fictif.pdf', "%PDF-1.4\n% Démonstration\n%%EOF");

        return [$user, $profile->getId(), $resume];
    }

    protected function offer(int $index = 0, ?int $owner = null, ?string $title = null): int
    {
        $owner ??= $this->recruiter;
        $catalogue = self::getContainer()->get('test.catalogue');
        $id = $catalogue->saveOffer($owner, $this->company, $this->category, $title ?? 'Offre fictive '.$this->tag,
            'offre-'.$this->tag.'-'.$index, 'Description de démonstration', 'Ville fictive', 'CDI', 'JUNIOR',
            $this->clock->now()->modify('+30 days'));
        $catalogue->transition($owner, $id, 'publish');

        return $id;
    }

    protected function policy(string $code, array $value): void
    {
        // CI uses a dedicated database. Each case updates its own test policy or explicitly restores defaults.
        $existing = $this->db->fetchOne('SELECT version FROM platform_setting WHERE code=?', [$code]);
        self::getContainer()->get('test.policy')->update($this->admin, $code, $value, $existing === false ? 0 : (int) $existing);
    }

    protected function signedEvent(array $payload): string
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $key = $_SERVER['DEMO_PAYMENT_KEY'];

        return self::getContainer()->get('test.commerce')->webhook($body, hash_hmac('sha256', $body, $key));
    }

    protected function rejected(callable $operation, string $exception): void
    {
        try {
            $operation();
        } catch (\Throwable $error) {
            self::assertInstanceOf($exception, $error);

            return;
        }
        self::fail('Expected '.$exception);
    }
}
