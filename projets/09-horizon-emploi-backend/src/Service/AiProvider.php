<?php

declare(strict_types=1);

namespace App\Service;

interface AiProvider
{
    /** @return array{outcome: 'success'|'retry'|'failure', result?: array<string, string>} */
    public function analyze(string $kind, array $input, string $attemptKey): array;
}
