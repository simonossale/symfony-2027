<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\ExternalImport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('horizon:offers:import', 'Importe un instantané JSON de la source fictive.')]
final readonly class ImportOffersCommand
{
    public function __construct(private ExternalImport $import)
    {
    }

    public function __invoke(
        #[Argument('Identifiant de l’administrateur.')] int $admin,
        #[Argument('Code de la source fictive.')] string $source,
        #[Argument('Identifiant de la catégorie.')] int $category,
        #[Argument('Chemin de l’instantané JSON local.')] string $file,
        OutputInterface $output,
    ): int {
        $json = is_file($file) ? file_get_contents($file, length: 1_000_001) : false;
        if ($json === false) {
            throw new \InvalidArgumentException('Fichier JSON local illisible.');
        }
        $stats = $this->import->import($admin, $source, $category, $json);
        $output->writeln(sprintf('%d offres reçues, %d clôturées (%s).', $stats['received'], $stats['closed'], $stats['complete'] ? 'complet' : 'partiel'));

        return 0;
    }
}
