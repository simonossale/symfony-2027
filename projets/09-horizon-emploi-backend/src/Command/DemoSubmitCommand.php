<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Recruitment;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand('horizon:demo:submit', 'Dépose une candidature à partir des données locales de démonstration.')]
final readonly class DemoSubmitCommand
{
    public function __construct(
        private Recruitment $recruitment,
        #[Autowire('%kernel.environment%')] private string $environment,
    ) {
    }

    public function __invoke(
        #[Argument('Identifiant du candidat.')] int $candidate,
        #[Argument('Identifiant de l’offre.')] int $offer,
        #[Argument('Identifiant de la version du CV.')] int $resume,
        OutputInterface $output,
    ): int {
        if (!in_array($this->environment, ['dev', 'test'], true)) {
            $output->writeln('Cette démonstration est réservée aux environnements dev et test.');

            return 1;
        }

        $output->writeln(sprintf('Candidature %d enregistrée.', $this->recruitment->submit($candidate, $offer, $resume)));

        return 0;
    }
}
