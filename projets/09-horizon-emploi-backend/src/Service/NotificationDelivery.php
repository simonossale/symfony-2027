<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Notification;
use App\Message\DeliverNotification;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class NotificationDelivery
{
    public function __construct(private OrmTransaction $transaction, private ClockInterface $clock)
    {
    }

    public function __invoke(DeliverNotification $message): void
    {
        $this->transaction->run(function (EntityManagerInterface $em) use ($message): void {
            $em->find(Notification::class, $message->notification, LockMode::PESSIMISTIC_WRITE)?->markSent($this->clock->now());
        });
    }
}
