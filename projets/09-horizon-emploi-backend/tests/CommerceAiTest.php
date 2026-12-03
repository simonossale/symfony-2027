<?php

declare(strict_types=1);

namespace App\Tests;

use App\Enum\PlanKind;
use App\Enum\ServiceCode;
use App\Service\AiAssistance;
use App\Service\AiProvider;
use App\Service\DomainViolation;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class CommerceAiTest extends DatabaseTestCase
{
    public function testVerifiedPaymentsSnapshotsAndRefundReservation(): void
    {
        [$order, $event] = $this->purchase();
        $commerce = self::getContainer()->get('test.commerce');
        $this->rejected(fn () => $commerce->webhook('{}', 'invalid'), DomainViolation::class);
        $wrong = array_replace($event, ['amount' => 101, 'event' => $event['event'].'-mismatch']);
        self::assertSame('FAILED', $this->signedEvent($wrong));
        self::assertSame('PROCESSED', $this->signedEvent($event));
        self::assertSame('PROCESSED', $this->signedEvent(array_reverse($event, preserve_keys: true)));
        $this->rejected(fn () => $this->signedEvent(array_replace($event, ['amount' => 99])), DomainViolation::class);
        self::assertSame('PROCESSED', $this->signedEvent(array_replace($event, ['event' => $event['event'].'-repeat'])));
        self::assertSame(1, $this->db->fetchOne('SELECT count(*) FROM payment WHERE order_id=?', [$order]));
        self::assertSame(1, $this->db->fetchOne('SELECT count(*) FROM entitlement WHERE order_id=?', [$order]));
        $this->rejected(fn () => $this->db->update('recruitment_order', ['amount_minor' => 102], ['id' => $order]), DriverException::class);
        $payment = (int) $this->db->fetchOne('SELECT id FROM payment WHERE order_id=?', [$order]);
        $key = 'refund-'.$this->tag;
        $id = $commerce->requestRefund($this->admin, $payment, 60, $key);
        self::assertSame($id, $commerce->requestRefund($this->admin, $payment, 60, $key));
        $this->rejected(fn () => $commerce->requestRefund($this->admin, $payment, 41, $key.'-excess'), DomainViolation::class);
        $this->rejected(fn () => $commerce->requestRefund($this->recruiter, $payment, 1, $key.'-outside'), AccessDeniedException::class);
        $refund = array_replace($event, ['type' => 'refund_succeeded', 'event' => $key, 'refund' => $key, 'amount' => 60]);
        self::assertSame('PROCESSED', $this->signedEvent($refund));
        self::assertNull($this->db->fetchOne('SELECT revoked_at FROM entitlement WHERE order_id=?', [$order]));
        $commerce->requestRefund($this->admin, $payment, 40, $key.'-final');
        self::assertSame('PROCESSED', $this->signedEvent(array_replace($refund, ['event' => $key.'-final', 'refund' => $key.'-final', 'amount' => 40])));
        self::assertSame('REFUNDED', $this->db->fetchOne('SELECT status FROM payment WHERE id=?', [$payment]));
        self::assertNotNull($this->db->fetchOne('SELECT revoked_at FROM entitlement WHERE order_id=?', [$order]));
    }

    public function testPaidApplicationRollbackAndFreePriority(): void
    {
        $container = self::getContainer();
        $this->policy('application_fees', ['enabled' => true, 'legally_approved' => true]);
        try {
            $this->ensureTariff(ServiceCode::APPLICATION_EXTRA, 3);
            $recruitment = $container->get('test.recruitment');
            for ($i = 0; $i < 5; ++$i) {
                $first = $recruitment->submit($this->user, $this->offer($i), $this->resume);
                self::assertSame(0, $this->db->fetchOne('SELECT charged_credits FROM application WHERE id=?', [$first]));
            }
            $offer = $this->offer(5);
            $this->rejected(fn () => $recruitment->submit($this->user, $offer, $this->resume), DomainViolation::class);
            self::assertSame(0, $this->db->fetchOne('SELECT count(*) FROM application WHERE job_offer_id=?', [$offer]));
            [, $paymentA] = $this->purchase(2, 'a');
            [, $paymentB] = $this->purchase(3, 'b');
            self::assertSame('PROCESSED', $this->signedEvent($paymentA));
            self::assertSame('PROCESSED', $this->signedEvent($paymentB));
            $application = $recruitment->submit($this->user, $offer, $this->resume);
            self::assertSame(3, $this->db->fetchOne('SELECT charged_credits FROM application WHERE id=?', [$application]));
            self::assertSame(2, $this->db->fetchOne('SELECT count(*) FROM credit_consumption WHERE application_id=?', [$application]));
            self::assertSame(['free' => 0, 'universal' => 2], $container->get('test.ledger')->balances($this->candidate, $this->clock->now()));
            $recruitment->transition($this->user, $application, 'withdraw');
            self::assertSame(2, $container->get('test.ledger')->balances($this->candidate, $this->clock->now())['universal']);
        } finally {
            $this->policy('application_fees', ['enabled' => false, 'legally_approved' => false]);
        }
    }

    public function testAiRetriesReleaseAndHumanReview(): void
    {
        $container = self::getContainer();
        $this->policy('candidate_ai', ['enabled' => false, 'legally_approved' => false, 'services' => []]);
        $ai = $container->get('test.ai');
        $this->rejected(fn () => $ai->request($this->user, 'disabled', 'CV_ANALYSIS', $this->resume), DomainViolation::class);
        [, $payment] = $this->purchase(4);
        self::assertSame('PROCESSED', $this->signedEvent($payment));
        $this->ensureTariff(ServiceCode::CV_ANALYSIS, 2);
        $this->policy('candidate_ai', ['enabled' => true, 'legally_approved' => true, 'services' => ['CV_ANALYSIS']]);
        try {
            $id = $ai->request($this->user, 'reserved', 'CV_ANALYSIS', $this->resume);
            self::assertSame($id, $ai->request($this->user, 'reserved', 'CV_ANALYSIS', $this->resume));
            self::assertSame('RESERVED', $this->db->fetchOne('SELECT status FROM credit_consumption WHERE analysis_id=?', [$id]));
            $fake = new class implements AiProvider {
                public function analyze(string $kind, array $input, string $attemptKey): array
                {
                    return ['outcome' => 'retry'];
                }
            };
            $retrying = new AiAssistance($this->db, $container->get('test.access'), $this->clock, $container->get('test.policy'),
                $container->get('test.ledger'), $container->get('test.recruitment'), $fake, $container->get('test.transaction'));
            self::assertSame('RUNNING', $retrying->process($id));
            self::assertSame('RUNNING', $retrying->process($id));
            self::assertSame('FAILED', $retrying->process($id));
            self::assertSame('FAILED', $retrying->process($id));
            self::assertSame(3, $this->db->fetchOne('SELECT count(*) FROM ai_usage WHERE analysis_id=?', [$id]));
            self::assertSame('RELEASED', $this->db->fetchOne('SELECT status FROM credit_consumption WHERE analysis_id=?', [$id]));
            self::assertSame(4, $container->get('test.ledger')->balances($this->candidate, $this->clock->now())['universal']);
            $success = $ai->request($this->user, 'success', 'CV_ANALYSIS', $this->resume);
            self::assertSame('COMPLETED', $ai->process($success));
            self::assertSame('COMMITTED', $this->db->fetchOne('SELECT status FROM credit_consumption WHERE analysis_id=?', [$success]));
            self::assertNull($ai->result($this->user, $success)['result']);
            $this->rejected(fn () => $ai->review($this->user, $success), AccessDeniedException::class);
            $this->rejected(fn () => $ai->review($this->recruiter, $success), AccessDeniedException::class);
            self::assertSame('CV_ANALYSIS', $ai->review($this->admin, $success)['kind']);
            self::assertSame('CV_ANALYSIS', $ai->result($this->user, $success)['result']['kind']);
        } finally {
            $this->policy('candidate_ai', ['enabled' => false, 'legally_approved' => false, 'services' => []]);
        }
    }

    public function testSettingValidationAndOptimisticVersion(): void
    {
        $policy = self::getContainer()->get('test.policy');
        $this->rejected(fn () => $policy->update($this->recruiter, 'application_fees', ['enabled' => false, 'legally_approved' => false], 0), AccessDeniedException::class);
        $this->rejected(fn () => $policy->update($this->admin, 'application_fees', ['enabled' => true, 'legally_approved' => false], 0), DomainViolation::class);
        $this->rejected(fn () => $policy->update($this->admin, 'candidate_ai', ['enabled' => false, 'legally_approved' => false, 'token' => 'invalid'], 0), DomainViolation::class);
        $this->policy('application_fees', ['enabled' => false, 'legally_approved' => false]);
        $this->rejected(fn () => $policy->update($this->admin, 'application_fees', ['enabled' => false, 'legally_approved' => false], 0), DomainViolation::class);
        self::assertFalse($policy->allows('application_fees'));
    }

    public function testRenewalHasDistinctOrderAndHonorsCancellation(): void
    {
        $this->policy('commercial_offers', ['enabled' => true, 'legally_approved' => true]);
        try {
            $container = self::getContainer();
            $pricing = $container->get('test.pricing');
            $commerce = $container->get('test.commerce');
            $reference = 'renew-'.$this->tag;
            $plan = $pricing->createPlan($this->admin, $reference, 'Licence fictive', PlanKind::UNIVERSAL_CREDIT, 100, 'EUR', 4, interval: 'MONTH');
            $order = $commerce->order($this->user, $plan, $reference, recurring: true);
            $event = ['type' => 'captured', 'order' => $reference, 'payment' => $reference.'-p',
                'event' => $reference.'-e', 'amount' => 100, 'currency' => 'EUR'];
            self::assertSame('PROCESSED', $this->signedEvent($event));
            $subscription = (int) $this->db->fetchOne('SELECT subscription_id FROM recruitment_order WHERE id=?', [$order]);
            $end = new \DateTimeImmutable($this->db->fetchOne('SELECT period_end FROM subscription WHERE id=?', [$subscription]));
            self::assertSame('2031-02-28', $end->format('Y-m-d'));
            $this->rejected(fn () => $commerce->prepareRenewal($subscription, $reference.'-early'), DomainViolation::class);
            $this->clock->sleep($end->getTimestamp() - $this->clock->now()->getTimestamp());
            $renewal = $commerce->prepareRenewal($subscription, $reference.'-1');
            self::assertNotSame($order, $renewal);
            self::assertSame($renewal, $commerce->prepareRenewal($subscription, $reference.'-retry'));
            self::assertSame('PROCESSED', $this->signedEvent(array_replace($event, [
                'order' => $reference.'-1', 'payment' => $reference.'-p1', 'event' => $reference.'-e1',
            ])));
            $secondEnd = new \DateTimeImmutable($this->db->fetchOne('SELECT period_end FROM subscription WHERE id=?', [$subscription]));
            $this->clock->sleep($secondEnd->getTimestamp() - $this->clock->now()->getTimestamp());
            $commerce->cancelAtPeriodEnd($this->user, $subscription);
            $this->rejected(fn () => $commerce->prepareRenewal($subscription, $reference.'-cancelled'), DomainViolation::class);
            self::assertCount(2, $container->get('test.rights')->overview($this->user)['payments']);
        } finally {
            $this->policy('commercial_offers', ['enabled' => false, 'legally_approved' => false]);
        }
    }

    public function testAgencyAiHasQuotaAndNeverDebitsCandidateCredits(): void
    {
        $container = self::getContainer();
        $ai = $container->get('test.ai');
        $this->clock->sleep(86400 * 10);
        $last = $this->db->fetchOne("SELECT max(a.created_at) FROM ai_analysis a JOIN app_user u ON u.id=a.requested_by
            WHERE u.role IN ('RECRUITER', 'ADMIN')");
        if ($last !== null) {
            $next = (new \DateTimeImmutable($last))->modify('+1 day')->getTimestamp();
            $this->clock->sleep(max(0, $next - $this->clock->now()->getTimestamp()));
        }
        $this->policy('agency_ai', ['enabled' => true, 'daily_limit' => 1, 'model' => 'demo-v1']);
        try {
            $this->rejected(fn () => $ai->request($this->recruiter, 'foreign-cv', 'CV_SUMMARY', $this->resume), DomainViolation::class);
            $id = $ai->request($this->recruiter, 'draft', 'OFFER_DRAFT', offer: $this->offer());
            $this->rejected(fn () => $ai->request($this->admin, 'too-many', 'REPORT'), DomainViolation::class);
            self::assertSame('COMPLETED', $ai->process($id));
            self::assertSame(0, $this->db->fetchOne('SELECT charged_credits FROM ai_analysis WHERE id=?', [$id]));
            self::assertSame(0, $this->db->fetchOne('SELECT count(*) FROM credit_consumption WHERE analysis_id=?', [$id]));
            self::assertSame('OFFER_DRAFT', $ai->review($this->recruiter, $id)['kind']);
        } finally {
            $this->policy('agency_ai', ['enabled' => false, 'daily_limit' => 0, 'model' => 'demo-v1']);
        }
    }

    public function testPublicationUsesOnlySameCompanyEntitlementOnce(): void
    {
        $this->policy('commercial_offers', ['enabled' => true, 'legally_approved' => true]);
        try {
            $container = self::getContainer();
            $reference = 'publish-'.$this->tag;
            $plan = $container->get('test.pricing')->createPlan($this->admin, $reference, 'Publication fictive', PlanKind::PUBLICATION, 100, 'EUR', 1);
            $order = $container->get('test.commerce')->order($this->recruiter, $plan, $reference, company: $this->company);
            self::assertSame('PROCESSED', $this->signedEvent(['type' => 'captured', 'order' => $reference, 'payment' => $reference.'-p',
                'event' => $reference.'-e', 'amount' => 100, 'currency' => 'EUR']));
            $entitlement = (int) $this->db->fetchOne('SELECT id FROM entitlement WHERE order_id=?', [$order]);
            $catalogue = $container->get('test.catalogue');
            $foreign = $catalogue->saveCompany($this->recruiter, 'Autre entreprise fictive');
            $deadline = $this->clock->now()->modify('+1 day');
            $outside = $catalogue->saveOffer($this->recruiter, $foreign, $this->category, 'Hors entreprise', $reference.'-outside',
                'Fictif', 'Ville fictive', 'CDI', 'JUNIOR', $deadline);
            $this->rejected(fn () => $catalogue->transition($this->recruiter, $outside, 'publish', $entitlement), DomainViolation::class);
            $inside = $catalogue->saveOffer($this->recruiter, $this->company, $this->category, 'Dans entreprise', $reference.'-inside',
                'Fictif', 'Ville fictive', 'CDI', 'JUNIOR', $deadline);
            $catalogue->transition($this->recruiter, $inside, 'publish', $entitlement);
            $catalogue->transition($this->recruiter, $inside, 'close');
            $catalogue->transition($this->recruiter, $inside, 'reopen', $entitlement);
            self::assertSame(1, $this->db->fetchOne('SELECT used FROM entitlement WHERE id=?', [$entitlement]));
            self::assertSame($inside, $catalogue->detail($reference.'-inside')['id']);
        } finally {
            $this->policy('commercial_offers', ['enabled' => false, 'legally_approved' => false]);
        }
    }

    private function ensureTariff(ServiceCode $service, int $cost): void
    {
        if ($this->db->fetchOne('SELECT id FROM service_tariff WHERE service_code=?', [$service->value]) === false) {
            self::getContainer()->get('test.pricing')->versionTariff($this->admin, $service, $cost, $this->clock->now());
        }
    }

    private function purchase(int $quota = 3, string $suffix = ''): array
    {
        $this->policy('commercial_offers', ['enabled' => true, 'legally_approved' => true]);
        $reference = 'order-'.$this->tag.$suffix;
        $plan = self::getContainer()->get('test.pricing')->createPlan($this->admin, $reference, 'Pack fictif', PlanKind::UNIVERSAL_CREDIT, 100, 'EUR', $quota);
        try {
            $order = self::getContainer()->get('test.commerce')->order($this->user, $plan, $reference);
        } finally {
            $this->policy('commercial_offers', ['enabled' => false, 'legally_approved' => false]);
        }

        return [$order, ['event' => $reference.'-event', 'type' => 'captured', 'order' => $reference,
            'payment' => $reference.'-payment', 'amount' => 100, 'currency' => 'EUR']];
    }
}
