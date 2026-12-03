<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

final readonly class CandidateRights
{
    public function __construct(private Connection $db, private Access $access, private CreditLedger $ledger, private ClockInterface $clock)
    {
    }

    public function overview(int $actor): array
    {
        $candidate = $this->access->candidate($actor);

        return [
            'balances' => $this->ledger->balances($candidate, $this->clock->now()),
            'rights' => $this->db->fetchAllAssociative('SELECT kind, quota, used, valid_from, valid_until, revoked_at
                FROM entitlement WHERE candidate_id=? ORDER BY id DESC LIMIT 100', [$candidate]),
            'payments' => $this->db->fetchAllAssociative('SELECT o.reference, p.status, p.amount_minor, p.currency, p.refunded_minor, p.confirmed_at
                FROM payment p JOIN recruitment_order o ON o.id=p.order_id WHERE o.candidate_id=? ORDER BY p.id DESC LIMIT 100', [$candidate]),
            'subscriptions' => $this->db->fetchAllAssociative('SELECT id, status, period_start, period_end, cancel_at_period_end
                FROM subscription WHERE candidate_id=? ORDER BY id DESC LIMIT 100', [$candidate]),
        ];
    }
}
