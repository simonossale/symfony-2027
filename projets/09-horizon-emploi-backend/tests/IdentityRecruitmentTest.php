<?php

declare(strict_types=1);

namespace App\Tests;

use App\Enum\CareerEntryType;
use App\Enum\InterviewMode;
use App\Enum\Role;
use App\Service\DomainViolation;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Component\Process\Process;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class IdentityRecruitmentTest extends DatabaseTestCase
{
    public function testRegistrationAndPrivateResumeVersions(): void
    {
        $container = self::getContainer();
        $registration = $container->get('test.registration');
        $email = $this->tag.'@example.test';
        $password = bin2hex(random_bytes(16));
        $profile = $registration->register(strtoupper($email).' ', $password, 'Fictif', 'Test');
        $user = $profile->getUser();
        self::assertSame($email, $user->getUserIdentifier());
        self::assertSame(['ROLE_CANDIDATE'], $user->getRoles());
        self::assertTrue(password_verify($password, $user->getPassword()));
        self::assertStringNotContainsString($user->getPassword(), serialize($user));
        self::assertStringNotContainsString($user->getPassword(), json_encode($user, JSON_THROW_ON_ERROR));
        $this->rejected(fn () => $registration->register('invalid', 'short', 'F', 'T'), DomainViolation::class);

        $storage = $container->get('test.resumes');
        $pdf = "%PDF-1.4\n% Autre version fictive\n%%EOF";
        $new = $storage->store($this->user, 'seconde-version.pdf', $pdf);
        self::assertSame(2, $this->db->fetchOne('SELECT version FROM resume WHERE id=?', [$new]));
        $storage->archive($this->user, $this->resume);
        self::assertSame($pdf, $storage->download($this->user, $new));
        $this->rejected(fn () => $storage->download($user->getId(), $new), AccessDeniedException::class);
        $this->rejected(fn () => $this->db->update('resume', ['size_bytes' => 10], ['id' => $new]), DriverException::class);
        $this->rejected(fn () => $storage->store($this->user, 'fictif.txt', 'not a PDF'), DomainViolation::class);
        $this->rejected(fn () => $registration->register($email, $password, 'Fictif', 'Autre'), DomainViolation::class);
        self::assertSame(1, $this->db->fetchOne('SELECT count(*) FROM candidate_profile c JOIN app_user u ON u.id=c.user_id WHERE u.email=?', [$email]));
    }

    public function testCareerAndFavoritesRespectScopeAndUniqueness(): void
    {
        $service = self::getContainer()->get('test.account');
        $start = $this->clock->now();
        $entry = $service->saveCareerEntry($this->user, CareerEntryType::EDUCATION, 'École fictive', 'Certification', $start);
        [$other] = $this->candidate();
        $this->rejected(fn () => $service->saveCareerEntry($other, CareerEntryType::EDUCATION, 'École', 'Titre', $start, entry: $entry), DomainViolation::class);
        $this->rejected(fn () => $service->saveCareerEntry($this->user, CareerEntryType::EXPERIENCE, 'Société', 'Poste', $start, $start->modify('-1 day')), DomainViolation::class);
        $offer = $this->offer();
        $service->favorite($this->user, $offer, true);
        $service->favorite($this->user, $offer, true);
        $service->favorite($other, $offer, false);
        self::assertSame(1, $this->db->fetchOne('SELECT count(*) FROM favorite WHERE job_offer_id=?', [$offer]));
        $service->favorite($this->user, $offer, false);
        self::assertSame(0, $this->db->fetchOne('SELECT count(*) FROM favorite WHERE job_offer_id=?', [$offer]));
    }

    public function testOrmPersistsProfileSkillsAndPostgresqlMicroseconds(): void
    {
        $container = self::getContainer();
        $account = $container->get('test.account');
        $skill = $container->get('test.backoffice')->saveSkill($this->admin, 'SKILL-'.$this->tag);
        $account->changeSkill($this->user, 'SKILL-'.$this->tag, true);
        $account->changeSkill($this->user, 'SKILL-'.$this->tag, true);
        self::assertSame(1, $this->db->fetchOne('SELECT count(*) FROM candidate_skill WHERE candidate_id=? AND skill_id=?', [$this->candidate, $skill]));
        $account->changeSkill($this->user, 'SKILL-'.$this->tag, false);
        self::assertSame(0, $this->db->fetchOne('SELECT count(*) FROM candidate_skill WHERE candidate_id=? AND skill_id=?', [$this->candidate, $skill]));

        $this->clock->sleep(0.125);
        $offer = $this->offer();
        $application = $container->get('test.recruitment')->submit($this->user, $offer, $this->resume);
        $at = new \DateTimeImmutable($this->db->fetchOne('SELECT submitted_at FROM application WHERE id=?', [$application]));
        self::assertSame('125000', $at->format('u'));
        $account->updateProfile($this->user, 'Ville fictive', null, null);
        self::assertSame('Ville fictive', $this->db->fetchOne('SELECT city FROM candidate_profile WHERE id=?', [$this->candidate]));
        self::assertSame($application, $container->get('test.recruitment')->submit($this->user, $offer, $this->resume));
    }

    public function testAdministrationProtectsAssignedRolesAndLogsOnlyIdentifyingKeys(): void
    {
        $backoffice = self::getContainer()->get('test.backoffice');
        $this->offer();
        $this->rejected(fn () => $backoffice->changeAccount($this->admin, $this->recruiter, true, Role::ADMIN), DriverException::class);
        $this->rejected(fn () => $backoffice->recruitmentOverview($this->recruiter, 'SUPERVISION'), AccessDeniedException::class);
        $this->rejected(fn () => $backoffice->recruitmentOverview($this->admin, 'uncontrolled text'), DomainViolation::class);
        $overview = $backoffice->recruitmentOverview($this->admin, 'SUPERVISION');
        self::assertArrayHasKey('applications', $overview);
        $staff = $backoffice->createStaff($this->admin, $this->tag.'-staff@example.test', bin2hex(random_bytes(16)), 'Fictif', 'Équipe', Role::RECRUITER);
        $backoffice->changeAccount($this->admin, $staff, true, Role::CANDIDATE);
        self::assertSame(1, $this->db->fetchOne('SELECT count(*) FROM candidate_profile WHERE user_id=?', [$staff]));
    }

    public function testFreeQuotaUtcWithdrawAndNoPaidBlockByDefault(): void
    {
        $this->policy('application_fees', ['enabled' => false, 'legally_approved' => false]);
        $recruitment = self::getContainer()->get('test.recruitment');
        $ledger = self::getContainer()->get('test.ledger');
        $first = 0;
        for ($index = 1; $index <= 6; ++$index) {
            $offer = $this->offer($index);
            $application = $recruitment->submit($this->user, $offer, $this->resume);
            if ($index === 1) {
                $first = $application;
                self::assertSame($first, $recruitment->submit($this->user, $offer, $this->resume));
                $this->rejected(fn () => $recruitment->submit($this->user, $offer, $this->resume, 'Different'), DomainViolation::class);
            }
            self::assertSame($index <= 5 ? 1 : 0, $this->db->fetchOne('SELECT count(*) FROM credit_consumption WHERE application_id=?', [$application]));
        }
        $recruitment->transition($this->user, $first, 'withdraw');
        self::assertSame(['free' => 0, 'universal' => 0], $ledger->balances($this->candidate, $this->clock->now()));
        $this->clock->sleep(1);
        $seventh = $recruitment->submit($this->user, $this->offer(7), $this->resume);
        self::assertSame(['free' => 4, 'universal' => 0], $ledger->balances($this->candidate, $this->clock->now()));
        self::assertSame('2031-02-01', $this->db->fetchOne('SELECT e.month_start FROM entitlement e JOIN credit_consumption c ON c.entitlement_id=e.id WHERE c.application_id=?', [$seventh]));
        $this->rejected(fn () => $this->db->executeStatement("UPDATE entitlement SET used=0 WHERE candidate_id=? AND month_start='2031-02-01'", [$this->candidate]), DriverException::class);
    }

    public function testRecruitmentScopeHistoryAndInterviewRanges(): void
    {
        $container = self::getContainer();
        $recruitment = $container->get('test.recruitment');
        $interviews = $container->get('test.interviews');
        [$other, , $otherResume] = $this->candidate();
        $outside = $this->staff(Role::RECRUITER);
        $offer = $this->offer();
        $this->rejected(fn () => $recruitment->submit($this->user, $offer, $otherResume), DomainViolation::class);
        $application = $recruitment->submit($this->user, $offer, $this->resume);
        $this->rejected(fn () => $recruitment->history($other, $application), AccessDeniedException::class);
        $this->rejected(fn () => $recruitment->transition($outside, $application, 'reject'), AccessDeniedException::class);
        $this->rejected(fn () => $recruitment->transition($this->user, $application, 'accept'), AccessDeniedException::class);
        $recruitment->transition($this->recruiter, $application, 'examine', 'Détail interne fictif');
        $recruitment->note($this->recruiter, $application, 'Note fictive');
        self::assertCount(2, $recruitment->history($this->user, $application)['activities']);
        self::assertCount(4, $recruitment->history($this->recruiter, $application)['activities']);
        $this->rejected(fn () => $this->db->executeStatement('DELETE FROM application_activity WHERE application_id=?', [$application]), DriverException::class);
        $start = $this->clock->now()->modify('+2 hours');
        $first = $interviews->schedule($this->recruiter, $application, $start, 30, InterviewMode::ONSITE, 'Salle fictive');
        $this->rejected(fn () => $interviews->schedule($this->recruiter, $application, $start->modify('+15 minutes'), 30, InterviewMode::ONSITE, 'Salle fictive'), DomainViolation::class);
        $this->rejected(fn () => $this->db->executeStatement('INSERT INTO interview
            (application_id, recruiter_id, scheduled_at, duration_minutes, mode, location_or_url, status, created_at)
            SELECT application_id, recruiter_id, scheduled_at, duration_minutes, mode, location_or_url, status, created_at
            FROM interview WHERE id=?', [$first]), DriverException::class);
        $adjacent = $interviews->schedule($this->recruiter, $application, $start->modify('+30 minutes'), 30, InterviewMode::VIDEO, 'https://entretien.example.test');
        self::assertNotSame($first, $adjacent);
        self::assertCount(2, $interviews->candidateAppointments($this->user));
        self::assertSame([], $interviews->candidateAppointments($other));
        $recruitment->transition($this->recruiter, $application, 'shortlist');
        $recruitment->transition($this->recruiter, $application, 'accept');
        self::assertSame('CANCELLED', $this->db->fetchOne('SELECT status FROM interview WHERE id=?', [$adjacent]));
        $this->rejected(fn () => $recruitment->transition($this->user, $application, 'withdraw'), DomainViolation::class);
        $this->rejected(fn () => $this->db->update('application', ['status' => 'SUBMITTED'], ['id' => $application]), DriverException::class);
        $this->rejected(fn () => $this->db->update('application', ['resume_id' => $otherResume], ['id' => $application]), DriverException::class);
    }

    public function testConcurrentDuplicateSubmissionWritesOnce(): void
    {
        $offer = $this->offer();
        $command = [PHP_BINARY, 'bin/console', 'horizon:demo:submit', (string) $this->user, (string) $offer, (string) $this->resume, '--env=test', '--no-ansi'];
        $jobs = [new Process($command, dirname(__DIR__), timeout: 20), new Process($command, dirname(__DIR__), timeout: 20)];
        $this->db->beginTransaction();
        try {
            $this->db->fetchOne('SELECT id FROM candidate_profile WHERE id=? FOR UPDATE', [$this->candidate]);
            foreach ($jobs as $job) {
                $job->start();
            }
            $deadline = microtime(true) + 10;
            do {
                $this->db->executeQuery('SELECT pg_stat_clear_snapshot()');
                $waiting = (int) $this->db->fetchOne("SELECT count(*) FROM pg_stat_activity WHERE wait_event_type='Lock'
                    AND query LIKE 'SELECT id FROM candidate_profile WHERE user_id = %FOR UPDATE' AND datname=current_database()");
                if ($waiting >= 2) {
                    break;
                }
                usleep(50_000);
            } while (microtime(true) < $deadline && $jobs[0]->isRunning() && $jobs[1]->isRunning());
        } finally {
            $this->db->commit();
        }
        foreach ($jobs as $job) {
            self::assertSame(0, $job->wait(), $job->getErrorOutput());
        }
        self::assertGreaterThanOrEqual(2, $waiting);
        self::assertSame($jobs[0]->getOutput(), $jobs[1]->getOutput());
        self::assertSame(1, $this->db->fetchOne('SELECT count(*) FROM application WHERE candidate_id=? AND job_offer_id=?', [$this->candidate, $offer]));
        self::assertSame(1, $this->db->fetchOne('SELECT used FROM entitlement WHERE candidate_id=?', [$this->candidate]));
    }
}
