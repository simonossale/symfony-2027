<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Enum\Role;
use App\Service\Catalogue;
use App\Service\DateSql;
use App\Service\ExternalImport;
use App\Service\Registration;
use App\Service\ResumeStorage;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand('horizon:demo:load', 'Charge des données fictives dans l’environnement dev ou test.')]
final readonly class DemoFixturesCommand
{
    public function __construct(
        private Connection $db,
        private UserPasswordHasherInterface $hasher,
        private Registration $registration,
        private Catalogue $catalogue,
        private ExternalImport $source,
        private ResumeStorage $resumes,
        private ClockInterface $clock,
        #[Autowire('%kernel.environment%')] private string $environment,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        if (!in_array($this->environment, ['dev', 'test'], true)) {
            $output->writeln('Les fixtures sont réservées aux environnements dev et test.');

            return 1;
        }
        $db = $this->db->fetchOne('SELECT current_database()');
        if (!in_array($db, ['horizon_emploi_backend', 'horizon_emploi_backend_test'], true)) {
            $output->writeln('La base active doit être une base Horizon Emploi locale.');

            return 1;
        }

        $admin = $this->staff('admin@horizon.example.test', Role::ADMIN);
        $recruiter = $this->staff('recruteur@horizon.example.test', Role::RECRUITER);
        $email = 'candidat@horizon.example.test';
        $candidate = $this->db->fetchOne('SELECT u.id FROM app_user u WHERE u.email=? AND u.role=?', [$email, Role::CANDIDATE->value]);
        if ($candidate === false) {
            $profile = $this->registration->register($email, bin2hex(random_bytes(24)), 'Démo', 'Candidat');
            $candidate = $profile->getUser()->getId();
        }
        $category = (int) $this->db->fetchOne("INSERT INTO category (name, slug, is_active) VALUES ('Informatique', 'informatique-demo', true)
            ON CONFLICT (slug) DO UPDATE SET name=EXCLUDED.name RETURNING id");
        $this->db->executeStatement("INSERT INTO skill (name) VALUES ('symfony') ON CONFLICT DO NOTHING");
        $this->source->configure($admin, 'demo', 'Source fictive', true);
        $offer = $this->db->fetchOne("SELECT id FROM job_offer WHERE slug='developpement-demo' AND responsible_recruiter_id=?", [$recruiter]);
        if ($offer === false) {
            $company = $this->catalogue->saveCompany($recruiter, 'Entreprise de démonstration');
            $offer = $this->catalogue->saveOffer($recruiter, $company, $category, 'Développeur de démonstration', 'developpement-demo',
                'Offre fictive pour les commandes du chapitre.', 'Ville fictive', 'CDI', 'JUNIOR', $this->clock->now()->modify('+30 days'));
            $this->catalogue->transition($recruiter, $offer, 'publish');
        }
        $resume = $this->db->fetchOne('SELECT r.id FROM resume r JOIN candidate_profile c ON c.id=r.candidate_id WHERE c.user_id=? ORDER BY r.version DESC LIMIT 1', [$candidate]);
        if ($resume === false) {
            $resume = $this->resumes->store((int) $candidate, 'exemple-fictif.pdf', "%PDF-1.4\n% Fichier de démonstration sans données personnelles\n%%EOF");
        }
        $output->writeln(sprintf('Fixtures fictives disponibles. Admin %d, recruteur %d, candidat %d, catégorie %d, offre %d, CV %d.',
            $admin, $recruiter, $candidate, $category, $offer, $resume));

        return 0;
    }

    private function staff(string $email, Role $role): int
    {
        $existing = $this->db->fetchOne('SELECT id FROM app_user WHERE email=? AND role=?', [$email, $role->value]);
        if ($existing !== false) {
            return (int) $existing;
        }
        $now = $this->clock->now();
        $user = new User($email, '', $role, true, $now, 'Démo', 'Agence');

        return (int) $this->db->fetchOne('INSERT INTO app_user (email, password_hash, role, is_active, created_at, first_name, last_name)
            VALUES (?, ?, ?, true, ?, ?, ?) RETURNING id',
            [$email, $this->hasher->hashPassword($user, bin2hex(random_bytes(24))), $role->value, DateSql::timestamp($now), 'Démo', 'Agence']);
    }
}
