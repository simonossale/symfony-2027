<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Catalogue;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('horizon:offers:expire', 'Clôture les offres locales arrivées à échéance.')]
final readonly class ExpireOffersCommand
{
    public function __construct(private Catalogue $catalogue)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $output->writeln(sprintf('%d offres clôturées.', $this->catalogue->expire()));

        return 0;
    }
}
