<?php

interface ExerciseNotifierInterface
{
    public function send(string $title): void;
}
class TestNotifier implements ExerciseNotifierInterface
{
    public function send(string $title): void
    {
        echo 'Test : '.$title, PHP_EOL;
    }
}
class ExercisePublicationService
{
    public function __construct(
        private ExerciseNotifierInterface $notifier
    ) {}
    public function publish(string $title): void
    {
        $this->notifier->send($title);
    }
}

$notifier = new TestNotifier();
$service = new ExercisePublicationService($notifier);
$service->publish('Développeur PHP');
?>
