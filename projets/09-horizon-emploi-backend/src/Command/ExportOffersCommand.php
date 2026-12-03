<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\OfferExport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('horizon:offers:export', 'Exporte les offres du recruteur et leurs compteurs au format CSV.')]
final readonly class ExportOffersCommand
{
    public function __construct(private OfferExport $export)
    {
    }

    public function __invoke(
        #[Argument('Identifiant du recruteur.')] int $recruiter,
        #[Argument('Chemin du nouveau CSV.')] string $file,
        OutputInterface $output,
    ): int {
        $stream = @fopen($file, 'xb');
        if ($stream === false) {
            throw new \InvalidArgumentException('Impossible de créer un nouveau CSV à ce chemin.');
        }
        try {
            $this->export->write($recruiter, $stream);
            if (!fflush($stream)) {
                throw new \RuntimeException('Impossible de terminer l’export.');
            }
        } catch (\Throwable $error) {
            fclose($stream);
            @unlink($file);
            throw $error;
        }
        fclose($stream);
        $output->writeln('Export CSV terminé.');

        return 0;
    }
}
