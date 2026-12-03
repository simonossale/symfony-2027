<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class DemoPaymentVerifier implements PaymentVerifier
{
    public function __construct(
        #[Autowire('%kernel.environment%')] private string $environment,
        #[Autowire('%env(DEMO_PAYMENT_KEY)%')] private string $key,
    ) {
    }

    public function verify(string $body, string $signature): array
    {
        if (!in_array($this->environment, ['dev', 'test'], true) || strlen($this->key) < 32
            || strlen($body) > 8192 || !hash_equals(hash_hmac('sha256', $body, $this->key), $signature)) {
            throw new DomainViolation('Payment event signature is invalid.');
        }
        try {
            $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new DomainViolation('Invalid payment event format.', previous: $exception);
        }
        if (!is_array($data) || !is_int($data['amount'] ?? null) || $data['amount'] < 0
            || !is_string($data['currency'] ?? null) || !preg_match('/\A[A-Z]{3}\z/', $data['currency'])
            || !in_array($data['type'] ?? null, ['captured', 'refund_succeeded', 'refund_failed'], true)) {
            throw new DomainViolation('Invalid payment event format.');
        }
        foreach (['event', 'order', 'payment', ...($data['type'] === 'captured' ? [] : ['refund'])] as $field) {
            if (!is_string($data[$field] ?? null) || !preg_match('/\A[A-Za-z0-9:_-]{1,100}\z/', $data[$field])) {
                throw new DomainViolation('Invalid payment event reference.');
            }
        }

        return array_intersect_key($data, array_flip(['event', 'type', 'order', 'payment', 'amount', 'currency', 'refund']));
    }
}
