<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Notification;
use App\Message\DeliverNotification;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class Notifications
{
    public function __construct(
        private Connection $db,
        private MessageBusInterface $bus,
        private Access $access,
        private ClockInterface $clock,
        private OrmTransaction $transaction,
    ) {
    }

    /** The database transport writes to the same transaction as the business event. */
    public function enqueue(int $recipient, string $event, string $type, string $subject, string $body): ?int
    {
        return $this->db->transactional(function () use ($recipient, $event, $type, $subject, $body): ?int {
            $id = $this->db->fetchOne('INSERT INTO notification (user_id, event_key, type, subject, body, created_at)
                VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT (event_key) DO NOTHING RETURNING id',
                [$recipient, hash('sha256', $recipient.':'.$event), $type, $subject, $body, DateSql::timestamp($this->clock->now())]);
            if ($id === false) {
                return null;
            }
            $this->bus->dispatch(new DeliverNotification((int) $id));

            return (int) $id;
        });
    }

    public function inbox(int $actor): array
    {
        $this->access->role($actor);

        return $this->db->fetchAllAssociative('SELECT id, type, subject, body, read_at, created_at
            FROM notification WHERE user_id=? AND sent_at IS NOT NULL ORDER BY created_at DESC, id DESC', [$actor]);
    }

    public function markRead(int $actor, int $notification): void
    {
        $this->access->role($actor);
        $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $notification): void {
            $record = $em->find(Notification::class, $notification, LockMode::PESSIMISTIC_WRITE);
            if ($record === null || $record->getRecipient()->getId() !== $actor) {
                throw new DomainViolation('Notification is unavailable.');
            }
            $record->markRead($this->clock->now());
        });
    }
}
