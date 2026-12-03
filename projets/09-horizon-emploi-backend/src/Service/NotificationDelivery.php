<?php

declare(strict_types=1);

namespace App\Service;

use App\Message\DeliverNotification;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class NotificationDelivery
{
    public function __construct(private Connection $db, private ClockInterface $clock)
    {
    }

    public function __invoke(DeliverNotification $message): void
    {
        // The chapter 9 delivery target is the local inbox. This single update is safe on retries.
        $this->db->executeStatement('UPDATE notification SET sent_at=? WHERE id=? AND sent_at IS NULL',
            [DateSql::timestamp($this->clock->now()), $message->notification]);
    }
}
