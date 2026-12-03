<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203040000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Validate temporal credits, reimbursement totals and workflow actors';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE FUNCTION enforce_consumption() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE lot entitlement%ROWTYPE;
            DECLARE owner_id bigint;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF OLD.status <> 'RESERVED' OR NEW.status NOT IN ('COMMITTED', 'RELEASED')
                        OR (to_jsonb(NEW) - ARRAY['status', 'finalized_at'])
                            IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['status', 'finalized_at']) THEN
                        RAISE check_violation USING MESSAGE = 'Invalid or repeated consumption settlement';
                    END IF;
                    RETURN NEW;
                END IF;
                IF NEW.application_id IS NOT NULL THEN
                    SELECT candidate_id INTO owner_id FROM application WHERE id=NEW.application_id FOR NO KEY UPDATE;
                ELSE
                    SELECT c.id INTO owner_id FROM ai_analysis a JOIN candidate_profile c ON c.user_id=a.requested_by
                        WHERE a.id=NEW.analysis_id FOR NO KEY UPDATE OF a;
                END IF;
                SELECT * INTO lot FROM entitlement WHERE id=NEW.entitlement_id FOR NO KEY UPDATE;
                IF owner_id IS NULL OR lot.candidate_id IS DISTINCT FROM owner_id
                    OR lot.revoked_at IS NOT NULL OR NEW.created_at < lot.valid_from
                    OR (lot.valid_until IS NOT NULL AND NEW.created_at >= lot.valid_until) THEN
                    RAISE check_violation USING MESSAGE = 'Consumption beneficiary or validity mismatch';
                END IF;
                IF lot.kind = 'FREE_APPLICATION' THEN
                    IF NEW.application_id IS NULL OR NEW.units <> 1 OR NEW.status <> 'COMMITTED'
                        OR EXISTS (SELECT FROM credit_consumption WHERE application_id=NEW.application_id)
                        OR EXISTS (SELECT FROM application WHERE id=NEW.application_id AND charged_credits <> 0) THEN
                        RAISE check_violation USING MESSAGE = 'Invalid free application allocation';
                    END IF;
                ELSIF lot.kind <> 'UNIVERSAL_CREDIT'
                    OR (NEW.analysis_id IS NOT NULL AND NEW.status <> 'RESERVED')
                    OR (NEW.application_id IS NOT NULL AND (NEW.status <> 'COMMITTED'
                        OR NOT EXISTS (SELECT FROM application WHERE id=NEW.application_id AND charged_credits > 0))) THEN
                    RAISE check_violation USING MESSAGE = 'Invalid universal credit allocation';
                END IF;
                RETURN NEW;
            END
            $$
            SQL);
        $this->addSql('CREATE TRIGGER enforce_consumption BEFORE INSERT OR UPDATE ON credit_consumption FOR EACH ROW EXECUTE FUNCTION enforce_consumption()');
        $this->addSql(<<<'SQL'
            CREATE FUNCTION check_credit_total() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE lot_id bigint;
            DECLARE recorded integer;
            DECLARE allocated bigint;
            BEGIN
                IF TG_TABLE_NAME = 'entitlement' THEN
                    lot_id := NEW.id;
                ELSE
                    lot_id := NEW.entitlement_id;
                END IF;
                SELECT used INTO recorded FROM entitlement WHERE id=lot_id AND kind IN ('FREE_APPLICATION', 'UNIVERSAL_CREDIT');
                IF FOUND THEN
                    SELECT COALESCE(sum(units), 0) INTO allocated FROM credit_consumption
                        WHERE entitlement_id=lot_id AND status IN ('RESERVED', 'COMMITTED');
                    IF allocated <> recorded THEN
                        RAISE check_violation USING MESSAGE = 'Entitlement balance must match its allocations';
                    END IF;
                END IF;
                RETURN NULL;
            END
            $$
            SQL);
        foreach (['entitlement', 'credit_consumption'] as $table) {
            $this->addSql("CREATE CONSTRAINT TRIGGER check_credit_total AFTER INSERT OR UPDATE ON $table DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION check_credit_total()");
        }
        $this->addSql(<<<'SQL'
            CREATE FUNCTION enforce_refund() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE captured bigint;
            DECLARE reserved numeric;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF OLD.status <> 'PENDING' OR NEW.status NOT IN ('SUCCEEDED', 'FAILED')
                        OR (to_jsonb(NEW) - ARRAY['status', 'confirmed_at', 'provider_refund_id'])
                            IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['status', 'confirmed_at', 'provider_refund_id']) THEN
                        RAISE check_violation USING MESSAGE = 'Refund terms and final states are immutable';
                    END IF;
                ELSIF NEW.status <> 'PENDING' THEN
                    RAISE check_violation USING MESSAGE = 'Refund must first be reserved';
                END IF;
                SELECT amount_minor INTO captured FROM payment
                    WHERE id=NEW.payment_id AND status IN ('CAPTURED', 'REFUNDED') FOR NO KEY UPDATE;
                SELECT COALESCE(sum(amount_minor), 0) INTO reserved FROM payment_refund
                    WHERE payment_id=NEW.payment_id AND status IN ('PENDING', 'SUCCEEDED') AND id<>NEW.id;
                IF captured IS NULL OR (NEW.status <> 'FAILED' AND reserved + NEW.amount_minor > captured) THEN
                    RAISE check_violation USING MESSAGE = 'Refund exceeds the captured amount';
                END IF;
                RETURN NEW;
            END
            $$
            SQL);
        $this->addSql('CREATE TRIGGER enforce_refund BEFORE INSERT OR UPDATE ON payment_refund FOR EACH ROW EXECUTE FUNCTION enforce_refund()');
        $this->addSql('CREATE TRIGGER protect_refund_delete BEFORE DELETE ON payment_refund FOR EACH ROW EXECUTE FUNCTION protect_history()');
        $this->addSql(<<<'SQL'
            CREATE FUNCTION check_refund_total() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE payment_key bigint;
            DECLARE recorded bigint;
            DECLARE actual numeric;
            BEGIN
                IF TG_TABLE_NAME = 'payment' THEN
                    payment_key := NEW.id;
                ELSE
                    payment_key := NEW.payment_id;
                END IF;
                SELECT refunded_minor INTO recorded FROM payment WHERE id=payment_key;
                SELECT COALESCE(sum(amount_minor), 0) INTO actual FROM payment_refund WHERE payment_id=payment_key AND status='SUCCEEDED';
                IF recorded <> actual THEN
                    RAISE check_violation USING MESSAGE = 'Payment refunded amount must match its successful refunds';
                END IF;
                RETURN NULL;
            END
            $$
            SQL);
        foreach (['payment', 'payment_refund'] as $table) {
            $this->addSql("CREATE CONSTRAINT TRIGGER check_refund_total AFTER INSERT OR UPDATE ON $table DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION check_refund_total()");
        }
        $this->addSql(<<<'SQL'
            CREATE FUNCTION enforce_activity_actor() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE candidate bigint;
            DECLARE recruiter bigint;
            BEGIN
                SELECT c.user_id, j.responsible_recruiter_id INTO candidate, recruiter
                    FROM application a JOIN candidate_profile c ON c.id=a.candidate_id JOIN job_offer j ON j.id=a.job_offer_id
                    WHERE a.id=NEW.application_id;
                IF (NEW.type = 'NOTE' AND NEW.actor_id IS DISTINCT FROM recruiter)
                    OR (NEW.type = 'STATUS_CHANGE' AND
                        ((NEW.new_status IN ('SUBMITTED', 'WITHDRAWN') AND NEW.actor_id IS DISTINCT FROM candidate)
                        OR (NEW.new_status NOT IN ('SUBMITTED', 'WITHDRAWN') AND NEW.actor_id IS DISTINCT FROM recruiter))) THEN
                    RAISE check_violation USING MESSAGE = 'Invalid human actor for a recruitment activity';
                END IF;
                RETURN NEW;
            END
            $$
            SQL);
        $this->addSql('CREATE TRIGGER enforce_activity_actor BEFORE INSERT ON application_activity FOR EACH ROW EXECUTE FUNCTION enforce_activity_actor()');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Preserve accounting and recruitment integrity.');
    }
}
