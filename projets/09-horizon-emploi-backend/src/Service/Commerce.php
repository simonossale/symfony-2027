<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CandidateProfile;
use App\Entity\Company;
use App\Entity\Entitlement;
use App\Entity\JobOffer;
use App\Entity\Order;
use App\Entity\Payment;
use App\Entity\PaymentRefund;
use App\Entity\Plan;
use App\Entity\Subscription;
use App\Entity\User;
use App\Entity\WebhookEvent;
use App\Enum\EntitlementKind;
use App\Enum\OrderStatus;
use App\Enum\PaymentStatus;
use App\Enum\PlanKind;
use App\Enum\RefundStatus;
use App\Enum\Role;
use App\Enum\SubscriptionStatus;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class Commerce
{
    public function __construct(
        private Connection $db,
        private Access $access,
        private PlatformPolicy $policy,
        private PaymentVerifier $verifier,
        private ClockInterface $clock,
        private OrmTransaction $transaction,
    ) {
    }

    public function order(int $actor, int $plan, string $reference, ?int $company = null, ?int $offer = null, bool $recurring = false): int
    {
        if (!preg_match('/\A[A-Za-z0-9:_-]{1,100}\z/', $reference)) {
            throw new DomainViolation('Invalid commercial order reference.');
        }

        $order = $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $plan, $reference, $company, $offer, $recurring): Order {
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
            $existing = $em->getRepository(Order::class)->findOneBy(['reference' => $reference]);
            if ($existing !== null) {
                if ($existing->getPlan()->getId() !== $plan || $existing->getCreatedBy()?->getId() !== $actor
                    || $existing->getCompany()?->getId() !== $company || $existing->getCandidate()?->getId() !== $candidate
                    || $existing->getJobOffer()?->getId() !== $offer || ($existing->getSubscription() !== null) !== $recurring) {
                    throw new DomainViolation('Order reference is already in use.');
                }

                return $existing;
            }
            $plan = $em->find(Plan::class, $plan, LockMode::PESSIMISTIC_READ);
            if ($plan?->getIsActive() !== true) {
                throw new DomainViolation('Plan is unavailable.');
            }
            $kind = $plan->getKind();
            if (($kind === PlanKind::UNIVERSAL_CREDIT) !== ($candidate !== null)
                || ($kind === PlanKind::FEATURED) !== ($offer !== null)
                || ($recurring && $plan->getIntervalUnit() === null)) {
                throw new DomainViolation('Plan terms do not match the beneficiary, offer or renewal.');
            }
            $job = null;
            if ($offer !== null) {
                $job = $em->find(JobOffer::class, $offer, LockMode::PESSIMISTIC_READ);
                if ($job === null || $job->getCompany()?->getId() !== $company || $job->getResponsibleRecruiter()?->getId() !== $actor) {
                    throw new DomainViolation('Offer is outside the recruiter scope.');
                }
            }

            $snapshot = [
                'code' => $plan->getCode(), 'name' => $plan->getName(), 'kind' => $kind->value,
                'price_minor' => $plan->getPriceMinor(), 'currency' => $plan->getCurrency(), 'quota' => $plan->getQuota(),
                'duration_days' => $plan->getDurationDays(), 'interval_unit' => $plan->getIntervalUnit(),
            ];
            $now = $this->clock->now();
            $buyer = $candidate === null ? null : $em->getReference(CandidateProfile::class, $candidate);
            $client = $company === null ? null : $em->getReference(Company::class, $company);
            $subscription = null;
            if ($recurring) {
                $subscription = new Subscription($plan, 'demo', SubscriptionStatus::PENDING, false, $now, $snapshot, $client, $buyer);
                $em->persist($subscription);
            }
            $order = new Order($plan, $reference, $plan->getPriceMinor(), $plan->getCurrency(), $snapshot, OrderStatus::PENDING, $now,
                $client, $buyer, $subscription, createdBy: $em->getReference(User::class, $actor), jobOffer: $job);
            $em->persist($order);

            return $order;
        });

        return $order->getId();
    }

    public function cancelAtPeriodEnd(int $actor, int $subscription): void
    {
        $candidate = $this->access->candidate($actor);
        $this->transaction->run(static function (EntityManagerInterface $em) use ($candidate, $subscription): void {
            $record = $em->find(Subscription::class, $subscription, LockMode::PESSIMISTIC_WRITE);
            if ($record === null || $record->getCandidate()?->getId() !== $candidate) {
                throw new DomainViolation('Active subscription is unavailable.');
            }
            $record->scheduleCancellation();
        });
    }

    public function prepareRenewal(int $subscription, string $reference): int
    {
        if (!preg_match('/\A[A-Za-z0-9:_-]{1,100}\z/', $reference)) {
            throw new DomainViolation('Invalid commercial renewal reference.');
        }

        $order = $this->transaction->run(function (EntityManagerInterface $em) use ($subscription, $reference): Order {
            if (!$this->policy->allows('commercial_offers', lock: true)) {
                throw new DomainViolation('Commercial renewal is unavailable.');
            }
            $record = $em->find(Subscription::class, $subscription, LockMode::PESSIMISTIC_WRITE);
            $now = $this->clock->now();
            $nextPeriod = $record?->getPeriodEnd();
            if ($record?->getStatus() !== SubscriptionStatus::ACTIVE || $record->getCancelAtPeriodEnd()
                || $nextPeriod === null || $nextPeriod > $now) {
                throw new DomainViolation('Subscription is not due for renewal.');
            }
            $orders = $em->getRepository(Order::class);
            $existing = $orders->findOneBy(['subscription' => $record, 'billingPeriodStart' => $nextPeriod]);
            if ($existing !== null) {
                return $existing;
            }
            $initial = $orders->findOneBy(['subscription' => $record, 'billingPeriodStart' => null], ['id' => 'ASC'])
                ?? throw new DomainViolation('Subscription has no initial order.');
            $order = new Order($record->getPlan(), $reference, $initial->getAmountMinor(), $initial->getCurrency(), $record->getPlanSnapshot(),
                OrderStatus::PENDING, $now, $record->getCompany(), $record->getCandidate(), $record, $nextPeriod, jobOffer: $initial->getJobOffer());
            $em->persist($order);

            return $order;
        });

        return $order->getId();
    }

    public function webhook(string $body, string $signature): string
    {
        $data = $this->verifier->verify($body, $signature);
        ksort($data);
        $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        return $this->transaction->run(function (EntityManagerInterface $em) use ($data, $fingerprint): string {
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
                // A savepoint separates payment effects from the receipt of the verified event.
                $payment = $this->transaction->run(fn (EntityManagerInterface $em): Payment => $data['type'] === 'captured'
                    ? $this->capture($em, $data, $now) : $this->settleRefund($em, $data, $now));
            } catch (DomainViolation) {
                $event = $em->find(WebhookEvent::class, (int) $id);
                $event->markFailed('event_mismatch', $now);

                return $event->getStatus()->value;
            }
            $event = $em->find(WebhookEvent::class, (int) $id);
            $event->markProcessed($payment, $now);

            return $event->getStatus()->value;
        });
    }

    public function requestRefund(int $actor, int $payment, int $amount, string $key, ?string $reason = null): int
    {
        $this->access->requireRole($actor, Role::ADMIN);
        if ($amount <= 0 || !preg_match('/\A[A-Za-z0-9:_-]{1,100}\z/', $key)) {
            throw new DomainViolation('A valid refund key and positive amount are required.');
        }

        $refund = $this->transaction->run(function (EntityManagerInterface $em) use ($actor, $payment, $amount, $key, $reason): PaymentRefund {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(903, hashtext(?))', [$key]);
            $existing = $em->getRepository(PaymentRefund::class)->findOneBy(['requestKey' => $key]);
            if ($existing !== null) {
                if ($existing->getPayment()->getId() !== $payment || $existing->getAmountMinor() !== $amount
                    || $existing->getRequestedBy()?->getId() !== $actor) {
                    throw new DomainViolation('Conflicting refund request.');
                }

                return $existing;
            }
            $record = $em->find(Payment::class, $payment, LockMode::PESSIMISTIC_WRITE);
            $reserved = (int) $this->db->fetchOne("SELECT COALESCE(SUM(amount_minor), 0) FROM payment_refund WHERE payment_id=? AND status IN ('PENDING', 'SUCCEEDED')", [$payment]);
            if ($record?->getStatus() !== PaymentStatus::CAPTURED || $amount > $record->getAmountMinor() - $reserved) {
                throw new DomainViolation('Refund exceeds the unreserved captured amount.');
            }
            $refund = new PaymentRefund($record, $key, $amount, RefundStatus::PENDING, $this->clock->now(),
                $em->getReference(User::class, $actor), reason: $reason);
            $em->persist($refund);

            return $refund;
        });

        return $refund->getId();
    }

    public function revokeAfterPartialRefund(int $actor, int $payment): void
    {
        $this->access->requireRole($actor, Role::ADMIN);
        $this->transaction->run(function (EntityManagerInterface $em) use ($payment): void {
            $record = $em->find(Payment::class, $payment, LockMode::PESSIMISTIC_WRITE);
            if ($record?->getStatus() !== PaymentStatus::CAPTURED || $record->getRefundedMinor() === 0) {
                throw new DomainViolation('A confirmed partial refund is required.');
            }
            $this->revokeRights($em, $record->getOrder(), $this->clock->now());
        });
    }

    private function capture(EntityManagerInterface $em, array $event, \DateTimeImmutable $at): Payment
    {
        // Serialize provider reference reuse across different orders.
        $this->db->executeQuery('SELECT pg_advisory_xact_lock(904, hashtext(?))', [$event['payment']]);
        $id = $this->db->fetchOne('SELECT id FROM recruitment_order WHERE reference=?', [$event['order']]);
        $order = $id === false ? null : $em->find(Order::class, (int) $id, LockMode::PESSIMISTIC_WRITE);
        if ($order === null || $order->getAmountMinor() !== $event['amount'] || $order->getCurrency() !== $event['currency']) {
            throw new DomainViolation('Payment differs from order.');
        }
        $existing = $em->getRepository(Payment::class)->findOneBy(['provider' => 'demo', 'providerPaymentId' => $event['payment']]);
        if ($existing !== null) {
            $em->refresh($existing, LockMode::PESSIMISTIC_READ);
            if ($existing->getOrder() === $order && in_array($existing->getStatus(), [PaymentStatus::CAPTURED, PaymentStatus::REFUNDED], true)) {
                return $existing;
            }
            throw new DomainViolation('Conflicting payment reference.');
        }
        $order->markPaid($at);
        $payment = new Payment($order, 'demo', $event['amount'], $event['currency'], PaymentStatus::PENDING, 0, $at,
            providerPaymentId: $event['payment']);
        $payment->confirm($at);
        $em->persist($payment);

        $snapshot = $order->getPlanSnapshot();
        $start = $order->getBillingPeriodStart() ?? $at;
        $end = null;
        $subscription = $order->getSubscription();
        if ($subscription !== null) {
            $em->refresh($subscription, LockMode::PESSIMISTIC_WRITE);
            $expected = $order->getBillingPeriodStart() === null ? SubscriptionStatus::PENDING : SubscriptionStatus::ACTIVE;
            if ($subscription->getStatus() !== $expected) {
                throw new DomainViolation('Subscription no longer allows this capture.');
            }
            $end = $this->advancePeriod($start, $snapshot['interval_unit'] === 'YEAR' ? '+1 year' : '+1 month');
            $subscription->recordPeriod($start, $end);
        } elseif ($snapshot['duration_days'] !== null) {
            $end = $start->modify('+'.(int) $snapshot['duration_days'].' days');
        }

        // The entitlement trigger reads the captured payment and paid order in this transaction.
        $em->flush();
        $em->persist(new Entitlement(EntitlementKind::from($snapshot['kind']), (int) $snapshot['quota'], 0, $start, $at,
            $order, $order->getCompany(), $order->getCandidate(), $order->getJobOffer(), $end));

        return $payment;
    }

    private function settleRefund(EntityManagerInterface $em, array $event, \DateTimeImmutable $at): Payment
    {
        $id = $this->db->fetchOne("SELECT p.id FROM payment p JOIN recruitment_order o ON o.id=p.order_id
            WHERE p.provider='demo' AND p.provider_payment_id=? AND o.reference=?", [$event['payment'], $event['order']]);
        $payment = $id === false ? null : $em->find(Payment::class, (int) $id, LockMode::PESSIMISTIC_WRITE);
        if ($payment === null || $payment->getCurrency() !== $event['currency']
            || !in_array($payment->getStatus(), [PaymentStatus::CAPTURED, PaymentStatus::REFUNDED], true)) {
            throw new DomainViolation('Unknown captured payment.');
        }
        $refund = $em->getRepository(PaymentRefund::class)->findOneBy(['payment' => $payment, 'requestKey' => $event['refund']]);
        if ($refund === null || $refund->getAmountMinor() !== $event['amount']) {
            throw new DomainViolation('Refund does not match a reservation.');
        }
        $em->refresh($refund, LockMode::PESSIMISTIC_WRITE);
        $status = $event['type'] === 'refund_succeeded' ? RefundStatus::SUCCEEDED : RefundStatus::FAILED;
        if ($refund->getStatus() === $status) {
            return $payment;
        }
        if ($status === RefundStatus::FAILED) {
            $refund->fail($event['refund']);

            return $payment;
        }

        $refund->confirm($at, $event['refund']);
        $payment->recordRefund($event['amount']);
        if ($payment->getStatus() === PaymentStatus::REFUNDED) {
            $this->revokeRights($em, $payment->getOrder(), $at);
        }

        return $payment;
    }

    private function revokeRights(EntityManagerInterface $em, Order $order, \DateTimeImmutable $at): void
    {
        $ids = $this->db->fetchFirstColumn('SELECT id FROM entitlement WHERE order_id=? AND revoked_at IS NULL ORDER BY id FOR UPDATE',
            [$order->getId()]);
        foreach ($ids as $id) {
            $em->find(Entitlement::class, (int) $id, LockMode::PESSIMISTIC_WRITE)->revoke($at);
        }
    }

    private function advancePeriod(\DateTimeImmutable $start, string $period): \DateTimeImmutable
    {
        $first = $start->modify('first day of this month')->modify($period);
        $day = min((int) $start->format('j'), (int) $first->format('t'));

        return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day);
    }

}
