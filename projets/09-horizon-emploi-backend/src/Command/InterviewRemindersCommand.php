<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Interviews;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('horizon:interviews:remind', 'Programme les rappels des entretiens des prochaines 24 heures.')]
final readonly class InterviewRemindersCommand
{
    public function __construct(private Interviews $interviews)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $output->writeln(sprintf('%d rappels programmés.', $this->interviews->reminders()));

        return 0;
    }
}
