<?php

declare(strict_types=1);

namespace App\Service;

interface PaymentVerifier
{
    /** @return array{event: string, type: string, order: string, payment: string, amount: int, currency: string, refund?: string} */
    public function verify(string $body, string $signature): array;
}
