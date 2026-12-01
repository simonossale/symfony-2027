<?php

declare(strict_types=1);

interface OfferNotifierInterface
{
    public function notify(string $title): void;
}

class ConsoleNotifier implements OfferNotifierInterface
{
    public function notify(string $title): void {
        echo 'Publication : ', $title;
    }
}

final class PublicationService
{
    public function __construct(
        private OfferNotifierInterface $notifier,
    ) {}

    public function announce(string $title): void {
        $this->notifier->notify($title);
    }
}

class TestNotifier implements OfferNotifierInterface
{
    public function notify(string $title): void
    {
        echo 'Test : ', $title;
    }
}

$service = new PublicationService(new TestNotifier());
$service->announce('Développeur PHP');
