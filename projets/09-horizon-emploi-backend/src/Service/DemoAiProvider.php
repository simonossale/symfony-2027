<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class DemoAiProvider implements AiProvider
{
    public function __construct(#[Autowire('%kernel.environment%')] private string $environment)
    {
    }

    public function analyze(string $kind, array $input, string $attemptKey): array
    {
        if (!in_array($this->environment, ['dev', 'test'], true)) {
            throw new DomainViolation('The demonstration provider is unavailable in this environment.');
        }

        return ['outcome' => 'success', 'result' => ['example' => 'Résultat fictif à relire.', 'kind' => $kind]];
    }
}
