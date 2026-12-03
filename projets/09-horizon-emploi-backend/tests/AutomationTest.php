<?php

declare(strict_types=1);

namespace App\Tests;

use App\Enum\InterviewMode;
use App\Enum\Role;
use App\Message\DeliverNotification;
use App\Service\DomainViolation;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class AutomationTest extends DatabaseTestCase
{
    public function testPartialImportDoesNotCloseMissingOffers(): void
    {
        $import = self::getContainer()->get('test.import');
        $source = 'source-'.$this->tag;
        $sourceId = $import->configure($this->admin, $source, 'Source fictive', true);
        $offer = ['id' => '01', 'url' => 'https://offres.example.test/01', 'company' => 'Société fictive',
            'title' => 'Offre fictive', 'description' => 'Exemple', 'city' => 'Ville fictive', 'contract' => 'CDI', 'experience' => 'JUNIOR'];
        $second = array_replace($offer, ['id' => '02']);
        $snapshot = static fn (bool $isComplete, array $offers): string => json_encode(['complete' => $isComplete, 'offers' => $offers], JSON_THROW_ON_ERROR);
        self::assertSame(['received' => 2, 'closed' => 0, 'complete' => true],
            $import->import($this->admin, $source, $this->category, $snapshot(true, [$offer, $offer, $second])));
        $sync = $this->db->fetchOne('SELECT last_sync_at FROM external_job_source WHERE id=?', [$sourceId]);
        $this->clock->sleep(2);
        self::assertSame(0, $import->import($this->admin, $source, $this->category, $snapshot(false, [$offer]))['closed']);
        self::assertSame($sync, $this->db->fetchOne('SELECT last_sync_at FROM external_job_source WHERE id=?', [$sourceId]));
        $bad = array_replace($offer, ['url' => 'http://offres.example.test/01']);
        $this->rejected(fn () => $import->import($this->admin, $source, $this->category, $snapshot(true, [$bad])), DomainViolation::class);
        $this->rejected(fn () => $import->import($this->user, $source, $this->category, $snapshot(true, [$offer])), AccessDeniedException::class);
        $external = (int) $this->db->fetchOne('SELECT id FROM job_offer WHERE external_source_id=? AND external_id=?', [$sourceId, '01']);
        $this->rejected(fn () => self::getContainer()->get('test.recruitment')->submit($this->user, $external, $this->resume), DomainViolation::class);
        self::assertSame(1, $import->import($this->admin, $source, $this->category, $snapshot(true, [$offer]))['closed']);
        self::assertSame(0, $import->import($this->admin, $source, $this->category, $snapshot(true, [$offer]))['closed']);
    }

    public function testDeliveryIsInvisibleBeforeCommitAndIdempotentAfter(): void
    {
        $container = self::getContainer();
        $notifier = $container->get('test.notifications');
        $reader = DriverManager::getConnection($this->db->getParams());
        $this->db->beginTransaction();
        try {
            $id = $notifier->enqueue($this->user, $this->tag, 'DEMO', 'Fictif', 'Message fictif');
            self::assertNotNull($id);
            $transportRow = $this->db->fetchOne('SELECT max(id) FROM messenger_messages');
            self::assertFalse($reader->fetchOne('SELECT id FROM notification WHERE id=?', [$id]));
            self::assertFalse($reader->fetchOne('SELECT id FROM messenger_messages WHERE id=?', [$transportRow]));
        } finally {
            $this->db->commit();
        }
        self::assertSame($id, $reader->fetchOne('SELECT id FROM notification WHERE id=?', [$id]));
        self::assertSame($transportRow, $reader->fetchOne('SELECT id FROM messenger_messages WHERE id=?', [$transportRow]));
        self::assertNull($notifier->enqueue($this->user, $this->tag, 'DEMO', 'Fictif', 'Message fictif'));
        self::assertSame([], $notifier->inbox($this->user));
        $deliver = $container->get('test.delivery');
        $deliver(new DeliverNotification($id));
        $firstDelivery = $this->db->fetchOne('SELECT sent_at FROM notification WHERE id=?', [$id]);
        $this->clock->sleep(1);
        $deliver(new DeliverNotification($id));
        self::assertSame($firstDelivery, $this->db->fetchOne('SELECT sent_at FROM notification WHERE id=?', [$id]));
        self::assertCount(1, $notifier->inbox($this->user));
        $this->rejected(fn () => $notifier->markRead($this->recruiter, $id), DomainViolation::class);
        $notifier->markRead($this->user, $id);
        self::assertNotNull($notifier->inbox($this->user)[0]['read_at']);
    }

    public function testRemindersExpirationAndScopedCsv(): void
    {
        $container = self::getContainer();
        $offer = $this->offer(title: '=2+2');
        $outside = $this->staff(Role::RECRUITER);
        $this->offer(1, $outside, 'Offre hors périmètre');
        $recruitment = $container->get('test.recruitment');
        $application = $recruitment->submit($this->user, $offer, $this->resume);
        $recruitment->transition($this->recruiter, $application, 'examine');
        $interviews = $container->get('test.interviews');
        $interviews->schedule($this->recruiter, $application, $this->clock->now()->modify('+2 hours'), 30, InterviewMode::ONSITE, 'Salle');
        $interviews->reminders();
        self::assertSame(0, $interviews->reminders());
        self::assertSame(1, $this->db->fetchOne("SELECT count(*) FROM notification WHERE user_id=? AND type='INTERVIEW_REMINDER'", [$this->user]));
        $this->clock->sleep(31 * 86400);
        $catalogue = $container->get('test.catalogue');
        $catalogue->expire();
        self::assertSame(0, $catalogue->expire());
        self::assertSame('CLOSED', $this->db->fetchOne('SELECT status FROM job_offer WHERE id=?', [$offer]));
        $stream = fopen('php://temp', 'w+');
        $container->get('test.export')->write($this->recruiter, $stream);
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        self::assertStringContainsString("'=2+2", $csv);
        self::assertStringNotContainsString('hors périmètre', $csv);
        self::assertStringContainsString('CLOSED;1', $csv);
    }
}
