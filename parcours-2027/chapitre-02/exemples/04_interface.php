<?php

interface OfferNotifierInterface
{
    public function send(string $title): void;
}
class ConsoleNotifier implements OfferNotifierInterface
{
    public function send(string $title): void
    {
        echo 'Publication : '.$title, PHP_EOL;
    }
}
class PublicationService
{
    public function __construct(
        private OfferNotifierInterface $notifier
    ) {}
    public function publish(string $title): void
    {
        $this->notifier->send($title);
    }
}

$notifier = new ConsoleNotifier();
$service = new PublicationService($notifier);
$service->publish('Développeur PHP');
?>
