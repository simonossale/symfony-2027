<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\AiAnalysis;
use App\Entity\Application;
use App\Entity\CandidateProfile;
use App\Entity\CareerEntry;
use App\Entity\Category;
use App\Entity\Company;
use App\Entity\CreditConsumption;
use App\Entity\Entitlement;
use App\Entity\ExternalJobSource;
use App\Entity\Interview;
use App\Entity\JobOffer;
use App\Entity\Notification;
use App\Entity\Order;
use App\Entity\Payment;
use App\Entity\PaymentRefund;
use App\Entity\Plan;
use App\Entity\PlatformSetting;
use App\Entity\Resume;
use App\Entity\ServiceTariff;
use App\Entity\Skill;
use App\Entity\Subscription;
use App\Entity\User;
use App\Entity\WebhookEvent;
use App\Enum\AnalysisStatus;
use App\Enum\ApplicationStatus;
use App\Enum\CareerEntryType;
use App\Enum\ConsumptionStatus;
use App\Enum\EntitlementKind;
use App\Enum\InterviewMode;
use App\Enum\InterviewStatus;
use App\Enum\JobOfferStatus;
use App\Enum\OrderStatus;
use App\Enum\PaymentStatus;
use App\Enum\PlanKind;
use App\Enum\RefundStatus;
use App\Enum\Role;
use App\Enum\ServiceCode;
use App\Enum\SubscriptionStatus;
use App\Enum\WebhookStatus;
use App\Service\DomainViolation;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class EntityOperationsTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2031-02-01T00:00:00.125000+00:00');
    }

    public function testIdentityAndProfileOperations(): void
    {
        $user = new User('user@example.test', '', Role::CANDIDATE, true, $this->now, 'Fictif', 'Candidat', $this->now);
        $user->deactivate();
        self::assertFalse($user->isActive());
        $user->activate();
        self::assertTrue($user->isActive());
        $user->updateIdentity(' USER@EXAMPLE.TEST ', ' Fictif ', 'Candidat', null);
        self::assertSame($this->now, $user->getVerifiedAt());
        $user->updateIdentity('new@example.test', 'Fictif', 'Candidat', null);
        self::assertSame('new@example.test', $user->getUserIdentifier());
        self::assertNull($user->getVerifiedAt());

        $profile = new CandidateProfile($user, $this->now);
        $skill = new Skill(' Symfony ');
        $skill->rename(' PHP ');
        self::assertSame('php', $skill->getName());
        $profile->updateProfile('Ville fictive', 'Développement', null, $this->now);
        $profile->addSkill($skill);
        $profile->addSkill($skill);
        self::assertSame('Ville fictive', $profile->getCity());
        self::assertSame([$skill], $profile->getSkills());
        $profile->removeSkill($skill);
        self::assertSame([], $profile->getSkills());
        $user->changeRole(Role::RECRUITER);
        self::assertSame(['ROLE_RECRUITER'], $user->getRoles());
    }

    public function testCareerAndResumeDates(): void
    {
        $profile = $this->candidate();
        $career = new CareerEntry($profile, CareerEntryType::EXPERIENCE, 'Agence fictive', 'Développement', $this->now);
        self::assertTrue($career->isOngoing());
        $end = $this->now->modify('+1 month');
        $career->changePeriod($this->now, $end);
        self::assertSame($end, $career->getEndDate());
        self::assertFalse($career->isOngoing());
        $this->reject(fn () => $career->changePeriod($end, $this->now));
        self::assertSame($end, $career->getEndDate());

        $resume = $this->resume($profile);
        $resume->archive($this->now);
        $resume->archive($end);
        self::assertSame($this->now, $resume->getArchivedAt());
        self::assertSame(1, $resume->getVersion());
    }

    public function testOfferPublicationAndCatalogueLifecycle(): void
    {
        $category = new Category('Développement', 'dev', true);
        $company = new Company('Entreprise fictive', true, $this->now);
        $offer = $this->offer($category, $company);
        self::assertFalse($offer->acceptsApplications($this->now));
        $category->rename('Développement web');
        $category->deactivate();
        $this->reject(fn () => $offer->publish($this->now));
        $category->activate();

        $rights = new Entitlement(EntitlementKind::PUBLICATION, 1, 0, $this->now, $this->now, company: $company);
        $offer->publish($this->now, $rights);
        self::assertTrue($offer->acceptsApplications($this->now));
        self::assertFalse($offer->acceptsApplications($offer->getDeadlineAt()));
        self::assertSame(0, $rights->remaining($this->now));
        $offer->close($this->now);
        $offer->reopen($this->now);
        self::assertSame(1, $rights->getUsed());
        $offer->unpublish($this->now);
        $company->deactivate();
        $this->reject(fn () => $offer->publish($this->now));
        $offer->archive($this->now);
        self::assertSame(JobOfferStatus::ARCHIVED, $offer->getStatus());
        $this->reject(fn () => $offer->reopen($this->now));
        self::assertSame('Développement web', $category->getName());

        $source = new ExternalJobSource('demo', 'Fictive', false);
        $this->reject(fn () => $source->recordSync($this->now));
        $source->enable();
        $source->recordSync($this->now);
        $external = new JobOffer($category, 'Offre externe', 'externe', 'Description', 'Ville fictive', 'CDI', 'JUNIOR',
            JobOfferStatus::DRAFT, $this->now, $this->now, externalSource: $source, externalId: '01',
            externalUrl: 'https://offres.example.test/01');
        $external->publish($this->now);
        self::assertFalse($external->acceptsApplications($this->now));
        self::assertSame($this->now, $source->getLastSyncAt());
    }

    public function testApplicationAndInterviewTransitions(): void
    {
        $application = $this->application();
        $this->reject(fn () => $application->transitionTo(ApplicationStatus::ACCEPTED, $this->now));
        $application->transitionTo(ApplicationStatus::IN_REVIEW, $this->now);
        $application->withdraw($this->now);
        self::assertSame(ApplicationStatus::WITHDRAWN, $application->getStatus());
        $this->reject(fn () => $application->transitionTo(ApplicationStatus::IN_REVIEW, $this->now));

        $application = $this->application();
        $recruiter = $application->getJobOffer()->getResponsibleRecruiter();
        $next = $this->now->modify('+2 hours');
        $interview = new Interview($application, $recruiter, $next, 30, InterviewMode::ONSITE, 'Salle fictive',
            InterviewStatus::SCHEDULED, $this->now);
        $this->reject(fn () => $interview->complete($this->now));
        $this->reject(fn () => $interview->reschedule($this->now, 30, InterviewMode::PHONE, 'Numéro fictif', $this->now));
        $interview->reschedule($next, 45, InterviewMode::VIDEO, 'https://entretien.example.test', $this->now);
        self::assertSame(45, $interview->getDurationMinutes());
        $interview->complete($next);
        self::assertSame(InterviewStatus::COMPLETED, $interview->getStatus());
        $this->reject($interview->cancel(...));

        $cancelled = new Interview($application, $recruiter, $next, 30, InterviewMode::ONSITE, 'Salle fictive',
            InterviewStatus::SCHEDULED, $this->now);
        $cancelled->cancel();
        self::assertSame(InterviewStatus::CANCELLED, $cancelled->getStatus());
    }

    public function testNotificationDeliveryAndReadingAreIdempotent(): void
    {
        $notification = new Notification($this->candidate()->getUser(), 'event', 'DEMO', 'Sujet', 'Message', $this->now);
        $this->reject(fn () => $notification->markRead($this->now));
        $notification->markSent($this->now);
        $later = $this->now->modify('+1 hour');
        $notification->markSent($later);
        $notification->markRead($later);
        $notification->markRead($later->modify('+1 hour'));
        self::assertSame($this->now, $notification->getSentAt());
        self::assertSame($later, $notification->getReadAt());
    }

    public function testPlanSubscriptionOrderAndCapture(): void
    {
        $plan = $this->plan();
        $plan->deactivate();
        self::assertFalse($plan->getIsActive());
        $subscription = new Subscription($plan, 'demo', SubscriptionStatus::PENDING, false, $this->now, [],
            candidate: $this->candidate());
        $this->reject($subscription->scheduleCancellation(...));
        $end = $this->now->modify('+1 month');
        $this->reject(fn () => $subscription->recordPeriod($end, $this->now));
        $subscription->recordPeriod($this->now, $end);
        self::assertSame(SubscriptionStatus::ACTIVE, $subscription->getStatus());
        self::assertSame($end, $subscription->getPeriodEnd());
        $subscription->scheduleCancellation();
        self::assertTrue($subscription->getCancelAtPeriodEnd());
        $this->reject(fn () => $subscription->recordPeriod($end, $end->modify('+1 month')));

        $cancelled = $this->order($plan);
        $cancelled->cancel();
        self::assertSame(OrderStatus::CANCELLED, $cancelled->getStatus());
        $this->reject(fn () => $cancelled->markPaid($this->now));

        $order = $this->order($plan);
        $wrong = new Payment($order, 'demo', 99, 'EUR', PaymentStatus::PENDING, 0, $this->now);
        $this->reject(fn () => $wrong->confirm($this->now));
        $payment = new Payment($order, 'demo', 100, 'EUR', PaymentStatus::PENDING, 0, $this->now);
        $payment->confirm($this->now);
        $order->markPaid($this->now);
        self::assertSame($this->now, $payment->getConfirmedAt());
        self::assertSame(OrderStatus::PAID, $order->getStatus());
        $this->reject($order->cancel(...));
        $payment->recordRefund(60);
        $this->reject(fn () => $payment->recordRefund(41));
        $payment->recordRefund(40);
        self::assertSame(PaymentStatus::REFUNDED, $payment->getStatus());
        self::assertSame(100, $payment->getRefundedMinor());
    }

    public function testRefundAndWebhookStates(): void
    {
        $payment = new Payment($this->order($this->plan()), 'demo', 100, 'EUR', PaymentStatus::PENDING, 0, $this->now);
        $payment->confirm($this->now);
        $refund = new PaymentRefund($payment, 'r1', 50, RefundStatus::PENDING, $this->now);
        $refund->confirm($this->now, 'refund-1');
        self::assertSame(RefundStatus::SUCCEEDED, $refund->getStatus());
        self::assertSame('refund-1', $refund->getProviderRefundId());
        $this->reject(fn () => $refund->fail('refund-1'));
        $failed = new PaymentRefund($payment, 'r2', 25, RefundStatus::PENDING, $this->now);
        $failed->fail('refund-2');
        self::assertSame(RefundStatus::FAILED, $failed->getStatus());
        self::assertNull($failed->getConfirmedAt());

        $event = new WebhookEvent('demo', 'event', 'captured', [], WebhookStatus::RECEIVED, $this->now);
        $event->markProcessed($payment, $this->now);
        self::assertSame(WebhookStatus::PROCESSED, $event->getStatus());
        self::assertSame($payment, $event->getPayment());
        $this->reject(fn () => $event->markFailed('event_mismatch', $this->now));
        $wrong = new WebhookEvent('demo', 'bad-event', 'captured', [], WebhookStatus::RECEIVED, $this->now);
        $wrong->markFailed('event_mismatch', $this->now);
        self::assertSame(WebhookStatus::FAILED, $wrong->getStatus());
        self::assertSame('event_mismatch', $wrong->getErrorMessage());
    }

    public function testQuotaAndAllocationsAtEndOfValidity(): void
    {
        $candidate = $this->candidate();
        $analysis = new AiAnalysis($candidate->getUser(), 'CV_ANALYSIS', AnalysisStatus::PENDING, 'request', [], $this->now, 0);
        $end = $this->now->modify('+1 hour');
        $lot = new Entitlement(EntitlementKind::UNIVERSAL_CREDIT, 3, 0, $this->now, $this->now,
            candidate: $candidate, validUntil: $end);
        $lot->reserve(2, $this->now);
        $this->reject(fn () => $lot->reserve(2, $this->now));
        $allocation = new CreditConsumption($lot, 2, ConsumptionStatus::RESERVED, 'a1', 'op', $this->now, analysis: $analysis);
        $allocation->release($end);
        self::assertSame(ConsumptionStatus::RELEASED, $allocation->getStatus());
        self::assertSame(0, $lot->getUsed());
        self::assertSame(0, $lot->remaining($end));
        $this->reject(fn () => $allocation->release($end));
        $this->reject(fn () => $lot->reserve(1, $end));

        $lot->reserve(1, $this->now);
        $committed = new CreditConsumption($lot, 1, ConsumptionStatus::RESERVED, 'a2', 'op', $this->now, analysis: $analysis);
        $committed->commit($this->now);
        self::assertSame(ConsumptionStatus::COMMITTED, $committed->getStatus());
        $this->reject(fn () => $committed->release($this->now));
        $lot->revoke($this->now);
        self::assertSame(0, $lot->remaining($this->now));
    }

    public function testAnalysisStatesAndReview(): void
    {
        $candidate = $this->candidate()->getUser();
        $admin = $this->user(Role::ADMIN);
        $analysis = new AiAnalysis($candidate, 'CV_ANALYSIS', AnalysisStatus::PENDING, 'analysis', [], $this->now, 0);
        $analysis->start();
        $analysis->recordRetry('temporary');
        self::assertSame('temporary', $analysis->getErrorCode());
        $analysis->start();
        $analysis->complete(['text' => 'Fictif'], $this->now);
        self::assertNull($analysis->getReviewedResult());
        $this->reject(fn () => $analysis->review($candidate, $this->now));
        $analysis->review($admin, $this->now);
        self::assertSame(['text' => 'Fictif'], $analysis->getReviewedResult());
        $this->reject(fn () => $analysis->cancel($this->now));

        $failed = new AiAnalysis($candidate, 'CV_ANALYSIS', AnalysisStatus::PENDING, 'failed', [], $this->now, 0);
        $failed->start();
        $failed->fail('definitive_failure', $this->now);
        self::assertSame(AnalysisStatus::FAILED, $failed->getStatus());
        $cancelled = new AiAnalysis($candidate, 'CV_ANALYSIS', AnalysisStatus::PENDING, 'cancelled', [], $this->now, 0);
        $cancelled->cancel($this->now);
        self::assertSame(AnalysisStatus::CANCELLED, $cancelled->getStatus());
    }

    public function testTariffAndSettingChanges(): void
    {
        $admin = $this->user(Role::ADMIN);
        $tariff = new ServiceTariff(ServiceCode::CV_ANALYSIS, 1, 2, $this->now, $admin, $this->now);
        $end = $this->now->modify('+1 month');
        $tariff->endAt($end);
        self::assertTrue($tariff->isEffectiveAt($this->now));
        self::assertFalse($tariff->isEffectiveAt($end));
        $this->reject(fn () => $tariff->endAt($end->modify('+1 day')));

        $setting = new PlatformSetting('application_fees', ['enabled' => false, 'legally_approved' => false], $admin, $this->now, 1);
        $this->reject(fn () => $setting->changeValue(['enabled' => true, 'legally_approved' => false], $admin, $end));
        self::assertSame(1, $setting->getVersion());
        $setting->changeValue(['enabled' => true, 'legally_approved' => true], $admin, $end);
        self::assertSame(2, $setting->getVersion());
        self::assertSame($end, $setting->getUpdatedAt());
    }

    private function user(Role $role): User
    {
        return new User('fixture@example.test', '', $role, true, $this->now, 'Fictif', 'Profil');
    }

    private function candidate(): CandidateProfile
    {
        return new CandidateProfile($this->user(Role::CANDIDATE), $this->now);
    }

    private function resume(CandidateProfile $profile): Resume
    {
        return new Resume($profile, 1, 'fixture', 'fictif.pdf', 'application/pdf', 1, str_repeat('0', 64), $this->now);
    }

    private function offer(Category $category, Company $company): JobOffer
    {
        return new JobOffer($category, 'Offre fictive', 'offre', 'Description', 'Ville fictive', 'CDI', 'JUNIOR',
            JobOfferStatus::DRAFT, $this->now, $this->now, company: $company, responsibleRecruiter: $this->user(Role::RECRUITER),
            deadlineAt: $this->now->modify('+1 day'));
    }

    private function application(): Application
    {
        $candidate = $this->candidate();
        $offer = $this->offer(new Category('Catégorie', 'demo', true), new Company('Entreprise fictive', true, $this->now));
        $offer->publish($this->now);

        return new Application($candidate, $offer, $this->resume($candidate), ApplicationStatus::SUBMITTED, $this->now, $this->now, 'test', 0);
    }

    private function plan(): Plan
    {
        return new Plan('test', 'Fictif', PlanKind::UNIVERSAL_CREDIT, 100, 'EUR', 2, true);
    }

    private function order(Plan $plan): Order
    {
        return new Order($plan, 'reference', 100, 'EUR', [], OrderStatus::PENDING, $this->now, candidate: $this->candidate());
    }

    private function reject(callable $operation): void
    {
        try {
            $operation();
        } catch (DomainViolation $error) {
            self::assertNotEmpty($error->getMessage());

            return;
        }
        self::fail('DomainViolation expected.');
    }
}
