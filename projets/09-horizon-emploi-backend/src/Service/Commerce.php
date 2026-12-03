<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\PlanKind;
use App\Enum\Role;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

final readonly class Commerce
{
    public function __construct(
        private Connection $db,
        private Access $access,
        private PlatformPolicy $policy,
        private PaymentVerifier $verifier,
        private ClockInterface $clock,
    ) {
    }

    public function order(int $actor, int $plan, string $reference, ?int $company = null, ?int $offer = null, bool $recurring = false): int
    {
        if (!preg_match('/\A[A-Za-z0-9:_-]{1,100}\z/', $reference)) {
            throw new DomainViolation('Invalid commercial order reference.');
        }

        return $this->db->transactional(function () use ($actor, $plan, $reference, $company, $offer, $recurring): int {
            if (!$this->policy->allows('commercial_offers', lock: true)) {
                throw new DomainViolation('Commercial orders are unavailable.');
            }
            $candidate = null;
            if ($company === null) {
                $candidate = $this->access->candidate($actor, lock: true);
            } else {
                $this->access->requireRole($actor, Role::RECRUITER);
                if ($this->db->fetchOne('SELECT id FROM company WHERE id=? AND is_active FOR SHARE', [$company]) === false) {
                    throw new DomainViolation('Company is unavailable.');
                }
            }
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(902, hashtext(?))', [$reference]);
            $existing = $this->db->fetchAssociative('SELECT id, plan_id, company_id, candidate_id, job_offer_id, created_by,
                subscription_id FROM recruitment_order WHERE reference=?', [$reference]);
            if ($existing !== false) {
                if ((int) $existing['plan_id'] !== $plan || (int) $existing['created_by'] !== $actor
                    || $this->id($existing['company_id']) !== $company || $this->id($existing['candidate_id']) !== $candidate
                    || $this->id($existing['job_offer_id']) !== $offer || ($existing['subscription_id'] !== null) !== $recurring) {
                    throw new DomainViolation('Order reference is already in use.');
                }

                return (int) $existing['id'];
            }
            $row = $this->db->fetchAssociative('SELECT * FROM plan WHERE id=? AND is_active FOR SHARE', [$plan]);
            if ($row === false) {
                throw new DomainViolation('Plan is unavailable.');
            }
            $kind = PlanKind::from($row['kind']);
            if (($kind === PlanKind::UNIVERSAL_CREDIT) !== ($candidate !== null)
                || ($kind === PlanKind::FEATURED) !== ($offer !== null)
                || ($recurring && $row['interval_unit'] === null)) {
                throw new DomainViolation('Plan terms do not match the beneficiary, offer or renewal.');
            }
            if ($offer !== null && $this->db->fetchOne('SELECT id FROM job_offer WHERE id=? AND company_id=? AND responsible_recruiter_id=? FOR SHARE',
                [$offer, $company, $actor]) === false) {
                throw new DomainViolation('Offer is outside the recruiter scope.');
            }

            $snapshot = json_encode(array_intersect_key($row, array_flip(['code', 'name', 'kind', 'price_minor', 'currency', 'quota', 'duration_days', 'interval_unit'])), JSON_THROW_ON_ERROR);
            $time = DateSql::timestamp($this->clock->now());
            $subscription = $recurring ? $this->db->fetchOne("INSERT INTO subscription
                (company_id, candidate_id, plan_id, provider, status, cancel_at_period_end, created_at, plan_snapshot)
                VALUES (?, ?, ?, 'demo', 'PENDING', false, ?, ?) RETURNING id", [$company, $candidate, $plan, $time, $snapshot]) : null;

            return (int) $this->db->fetchOne("INSERT INTO recruitment_order
                (company_id, candidate_id, plan_id, subscription_id, created_by, job_offer_id, reference, amount_minor, currency, plan_snapshot, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING', ?) RETURNING id",
                [$company, $candidate, $plan, $subscription, $actor, $offer, $reference, $row['price_minor'], $row['currency'], $snapshot, $time]);
        });
    }

    public function cancelAtPeriodEnd(int $actor, int $subscription): void
    {
        $candidate = $this->access->candidate($actor);
        if ($this->db->executeStatement("UPDATE subscription SET cancel_at_period_end=true WHERE id=? AND candidate_id=? AND status='ACTIVE'",
            [$subscription, $candidate]) !== 1) {
            throw new DomainViolation('Active subscription is unavailable.');
        }
    }

    public function prepareRenewal(int $subscription, string $reference): int
    {
        if (!preg_match('/\A[A-Za-z0-9:_-]{1,100}\z/', $reference)) {
            throw new DomainViolation('Invalid commercial renewal reference.');
        }

        return $this->db->transactional(function () use ($subscription, $reference): int {
            if (!$this->policy->allows('commercial_offers', lock: true)) {
                throw new DomainViolation('Commercial renewal is unavailable.');
            }
            $row = $this->db->fetchAssociative('SELECT * FROM subscription WHERE id=? FOR UPDATE', [$subscription]);
            $now = $this->clock->now();
            if ($row === false || $row['status'] !== 'ACTIVE' || $row['cancel_at_period_end'] || $row['period_end'] === null
                || new \DateTimeImmutable($row['period_end']) > $now) {
                throw new DomainViolation('Subscription is not due for renewal.');
            }
            $existing = $this->db->fetchOne('SELECT id FROM recruitment_order WHERE subscription_id=? AND billing_period_start=?',
                [$subscription, $row['period_end']]);
            if ($existing !== false) {
                return (int) $existing;
            }
            $initial = $this->db->fetchAssociative('SELECT job_offer_id, amount_minor, currency FROM recruitment_order
                WHERE subscription_id=? AND billing_period_start IS NULL ORDER BY id LIMIT 1', [$subscription]);

            return (int) $this->db->fetchOne("INSERT INTO recruitment_order
                (company_id, candidate_id, plan_id, subscription_id, billing_period_start, job_offer_id, reference, amount_minor, currency, plan_snapshot, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING', ?) RETURNING id",
                [$row['company_id'], $row['candidate_id'], $row['plan_id'], $subscription, $row['period_end'],
                    $initial['job_offer_id'], $reference, $initial['amount_minor'], $initial['currency'], $row['plan_snapshot'], DateSql::timestamp($now)]);
        });
    }

    public function webhook(string $body, string $signature): string
    {
        $data = $this->verifier->verify($body, $signature);
        ksort($data);
        $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        return $this->db->transactional(function () use ($data, $fingerprint): string {
            $now = $this->clock->now();
            $time = DateSql::timestamp($now);
            $id = $this->db->fetchOne("INSERT INTO webhook_event (provider, external_event_id, event_type, payload, status, received_at)
                VALUES ('demo', ?, ?, ?, 'RECEIVED', ?) ON CONFLICT DO NOTHING RETURNING id",
                [$data['event'], $data['type'], json_encode(['fingerprint' => $fingerprint], JSON_THROW_ON_ERROR), $time]);
            if ($id === false) {
                $existing = $this->db->fetchAssociative("SELECT status, payload FROM webhook_event WHERE provider='demo' AND external_event_id=?", [$data['event']]);
                $stored = json_decode($existing['payload'], true, flags: JSON_THROW_ON_ERROR);
                if (isset($stored['fingerprint']) ? !hash_equals($stored['fingerprint'], $fingerprint) : $stored != $data) {
                    throw new DomainViolation('Payment event identifier has conflicting content.');
                }

                return $existing['status'];
            }
            try {
                $payment = $this->db->transactional(fn (): int => $data['type'] === 'captured'
                    ? $this->capture($data, $now) : $this->settleRefund($data, $now));
            } catch (DomainViolation) {
                $this->db->update('webhook_event', ['status' => 'FAILED', 'processed_at' => $time, 'error_message' => 'event_mismatch'], ['id' => $id]);

                return 'FAILED';
            }
            $this->db->update('webhook_event', ['status' => 'PROCESSED', 'processed_at' => $time, 'payment_id' => $payment], ['id' => $id]);

            return 'PROCESSED';
        });
    }

    public function requestRefund(int $actor, int $payment, int $amount, string $key, ?string $reason = null): int
    {
        $this->access->requireRole($actor, Role::ADMIN);
        if ($amount <= 0 || !preg_match('/\A[A-Za-z0-9:_-]{1,100}\z/', $key)) {
            throw new DomainViolation('A valid refund key and positive amount are required.');
        }

        return $this->db->transactional(function () use ($actor, $payment, $amount, $key, $reason): int {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(903, hashtext(?))', [$key]);
            $existing = $this->db->fetchAssociative('SELECT id, payment_id, amount_minor, requested_by FROM payment_refund WHERE request_key=?', [$key]);
            if ($existing !== false) {
                if ((int) $existing['payment_id'] !== $payment || (int) $existing['amount_minor'] !== $amount
                    || (int) $existing['requested_by'] !== $actor) {
                    throw new DomainViolation('Conflicting refund request.');
                }

                return (int) $existing['id'];
            }
            $row = $this->db->fetchAssociative('SELECT amount_minor, status FROM payment WHERE id=? FOR UPDATE', [$payment]);
            $reserved = (int) $this->db->fetchOne("SELECT COALESCE(SUM(amount_minor), 0) FROM payment_refund WHERE payment_id=? AND status IN ('PENDING', 'SUCCEEDED')", [$payment]);
            if ($row === false || $row['status'] !== 'CAPTURED' || $amount > (int) $row['amount_minor'] - $reserved) {
                throw new DomainViolation('Refund exceeds the unreserved captured amount.');
            }

            return (int) $this->db->fetchOne("INSERT INTO payment_refund (payment_id, requested_by, request_key, amount_minor, reason, status, created_at)
                VALUES (?, ?, ?, ?, ?, 'PENDING', ?) RETURNING id", [$payment, $actor, $key, $amount, $reason, DateSql::timestamp($this->clock->now())]);
        });
    }

    public function revokeAfterPartialRefund(int $actor, int $payment): void
    {
        $this->access->requireRole($actor, Role::ADMIN);
        $this->db->transactional(function () use ($payment): void {
            $order = $this->db->fetchOne("SELECT order_id FROM payment WHERE id=? AND status='CAPTURED'
                AND refunded_minor>0 AND refunded_minor<amount_minor FOR UPDATE", [$payment]);
            if ($order === false) {
                throw new DomainViolation('A confirmed partial refund is required.');
            }
            $time = DateSql::timestamp($this->clock->now());
            $this->db->executeStatement('UPDATE entitlement SET revoked_at=?, updated_at=? WHERE order_id=? AND revoked_at IS NULL',
                [$time, $time, $order]);
        });
    }

    private function capture(array $event, \DateTimeImmutable $at): int
    {
        // Serialize provider reference reuse across different orders.
        $this->db->executeQuery('SELECT pg_advisory_xact_lock(904, hashtext(?))', [$event['payment']]);
        $order = $this->db->fetchAssociative('SELECT * FROM recruitment_order WHERE reference=? FOR UPDATE', [$event['order']]);
        if ($order === false || (int) $order['amount_minor'] !== $event['amount'] || $order['currency'] !== $event['currency']) {
            throw new DomainViolation('Payment differs from order.');
        }
        $existing = $this->db->fetchAssociative("SELECT id, order_id, status FROM payment WHERE provider='demo' AND provider_payment_id=?", [$event['payment']]);
        if ($existing !== false) {
            if ((int) $existing['order_id'] === (int) $order['id'] && in_array($existing['status'], ['CAPTURED', 'REFUNDED'], true)) {
                return (int) $existing['id'];
            }
            throw new DomainViolation('Conflicting payment reference.');
        }
        if ($order['status'] !== 'PENDING') {
            throw new DomainViolation('Order is already settled or cancelled.');
        }
        if ($order['subscription_id'] !== null) {
            $subscription = $this->db->fetchAssociative('SELECT status, period_end, cancel_at_period_end
                FROM subscription WHERE id=? FOR UPDATE', [$order['subscription_id']]);
            if ($subscription['cancel_at_period_end'] || ($order['billing_period_start'] !== null
                && ($subscription['status'] !== 'ACTIVE' || $subscription['period_end'] !== $order['billing_period_start']))
                || ($order['billing_period_start'] === null && $subscription['status'] !== 'PENDING')) {
                throw new DomainViolation('Subscription no longer allows this capture.');
            }
        }
        $time = DateSql::timestamp($at);
        $payment = (int) $this->db->fetchOne("INSERT INTO payment
            (order_id, provider, provider_payment_id, amount_minor, currency, status, refunded_minor, created_at, confirmed_at)
            VALUES (?, 'demo', ?, ?, ?, 'CAPTURED', 0, ?, ?) RETURNING id",
            [$order['id'], $event['payment'], $event['amount'], $event['currency'], $time, $time]);
        $this->db->update('recruitment_order', ['status' => 'PAID', 'paid_at' => $time], ['id' => $order['id']]);
        $snapshot = json_decode($order['plan_snapshot'], true, flags: JSON_THROW_ON_ERROR);
        $start = $order['billing_period_start'] === null ? $at : new \DateTimeImmutable($order['billing_period_start']);
        $end = null;
        if ($order['subscription_id'] !== null) {
            $period = $snapshot['interval_unit'] === 'YEAR' ? '+1 year' : '+1 month';
            $end = $this->advancePeriod($start, $period);
            $this->db->executeStatement("UPDATE subscription SET status='ACTIVE', period_start=?, period_end=? WHERE id=?",
                [DateSql::timestamp($start), DateSql::timestamp($end), $order['subscription_id']]);
        } elseif ($snapshot['duration_days'] !== null) {
            $end = $start->modify('+'.(int) $snapshot['duration_days'].' days');
        }
        $this->db->insert('entitlement', [
            'order_id' => $order['id'], 'company_id' => $order['company_id'], 'candidate_id' => $order['candidate_id'],
            'job_offer_id' => $order['job_offer_id'], 'kind' => $snapshot['kind'], 'quota' => $snapshot['quota'], 'used' => 0,
            'valid_from' => DateSql::timestamp($start), 'valid_until' => $end === null ? null : DateSql::timestamp($end), 'updated_at' => $time,
        ]);

        return $payment;
    }

    private function settleRefund(array $event, \DateTimeImmutable $at): int
    {
        $payment = $this->db->fetchAssociative("SELECT p.* FROM payment p JOIN recruitment_order o ON o.id=p.order_id
            WHERE p.provider='demo' AND p.provider_payment_id=? AND o.reference=? FOR UPDATE OF p", [$event['payment'], $event['order']]);
        if ($payment === false || $payment['currency'] !== $event['currency'] || !in_array($payment['status'], ['CAPTURED', 'REFUNDED'], true)) {
            throw new DomainViolation('Unknown captured payment.');
        }
        $refund = $this->db->fetchAssociative('SELECT id, amount_minor, status FROM payment_refund WHERE payment_id=? AND request_key=? FOR UPDATE',
            [$payment['id'], $event['refund']]);
        if ($refund === false || (int) $refund['amount_minor'] !== $event['amount']) {
            throw new DomainViolation('Refund does not match a reservation.');
        }
        $status = $event['type'] === 'refund_succeeded' ? 'SUCCEEDED' : 'FAILED';
        if ($refund['status'] === $status) {
            return (int) $payment['id'];
        }
        if ($refund['status'] !== 'PENDING') {
            throw new DomainViolation('Conflicting refund confirmation.');
        }
        $time = DateSql::timestamp($at);
        $this->db->update('payment_refund', ['status' => $status, 'confirmed_at' => $status === 'SUCCEEDED' ? $time : null,
            'provider_refund_id' => $event['refund']], ['id' => $refund['id']]);
        if ($status === 'SUCCEEDED') {
            $total = (int) $payment['refunded_minor'] + $event['amount'];
            $full = $total === (int) $payment['amount_minor'];
            $this->db->update('payment', ['refunded_minor' => $total, 'status' => $full ? 'REFUNDED' : 'CAPTURED'], ['id' => $payment['id']]);
            if ($full) {
                $this->db->executeStatement('UPDATE entitlement SET revoked_at=COALESCE(revoked_at, ?), updated_at=? WHERE order_id=?',
                    [$time, $time, $payment['order_id']]);
            }
        }

        return (int) $payment['id'];
    }

    private function advancePeriod(\DateTimeImmutable $start, string $period): \DateTimeImmutable
    {
        $first = $start->modify('first day of this month')->modify($period);
        $day = min((int) $start->format('j'), (int) $first->format('t'));

        return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day);
    }

    private function id(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
