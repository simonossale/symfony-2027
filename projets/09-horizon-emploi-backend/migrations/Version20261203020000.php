<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203020000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Enforce ownership, accounting, time ranges and immutable histories in PostgreSQL';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS btree_gist');
        $this->addSql("ALTER TABLE app_user ADD CHECK (email <> '' AND email = lower(btrim(email)))");
        $this->addSql("ALTER TABLE skill ADD CHECK (name <> '' AND name = lower(btrim(name)))");
        $this->addSql('ALTER TABLE career_entry ADD CHECK (end_date IS NULL OR end_date >= start_date)');
        $this->addSql("ALTER TABLE resume ADD CHECK (version > 0 AND size_bytes > 0 AND sha256 ~ '^[a-f0-9]{64}$')");
        $this->addSql(<<<'SQL'
            ALTER TABLE job_offer ADD CONSTRAINT chk_job_offer_origin CHECK (
                (external_source_id IS NULL AND external_id IS NULL AND external_url IS NULL
                    AND external_company_name IS NULL AND company_id IS NOT NULL AND responsible_recruiter_id IS NOT NULL)
                OR
                (external_source_id IS NOT NULL AND external_id IS NOT NULL AND external_url IS NOT NULL
                    AND external_url ~ '^https://[^/[:space:]]+' AND company_id IS NULL
                    AND responsible_recruiter_id IS NULL AND publication_entitlement_id IS NULL)
            )
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE job_offer ADD CHECK (
                status <> 'PUBLISHED' OR (published_at IS NOT NULL
                    AND (external_source_id IS NOT NULL OR (deadline_at IS NOT NULL AND deadline_at > published_at)))
            )
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE application ADD CONSTRAINT fk_application_resume_owner
            FOREIGN KEY (resume_id, candidate_id) REFERENCES resume (id, candidate_id) ON DELETE RESTRICT
            SQL);
        foreach (['application', 'ai_analysis'] as $table) {
            $this->addSql("ALTER TABLE $table ADD CHECK (charged_credits >= 0 AND (charged_credits = 0 OR tariff_id IS NOT NULL))");
        }
        $this->addSql(<<<'SQL'
            ALTER TABLE application_activity ADD CHECK (
                (type = 'NOTE' AND actor_id IS NOT NULL AND message IS NOT NULL AND btrim(message) <> ''
                    AND visibility = 'INTERNAL' AND previous_status IS NULL AND new_status IS NULL)
                OR (type = 'STATUS_CHANGE' AND new_status IS NOT NULL
                    AND (previous_status IS NOT NULL OR new_status = 'SUBMITTED')
                    AND (new_status NOT IN ('ACCEPTED', 'REJECTED') OR actor_id IS NOT NULL))
            )
            SQL);
        $this->addSql('ALTER TABLE interview ADD CHECK (duration_minutes > 0)');
        $this->addSql(<<<'SQL'
            ALTER TABLE interview ADD CONSTRAINT no_recruiter_interview_overlap
            EXCLUDE USING gist (recruiter_id WITH =,
                tsrange(scheduled_at AT TIME ZONE 'UTC',
                    (scheduled_at AT TIME ZONE 'UTC') + duration_minutes * interval '1 minute', '[)') WITH &&)
            WHERE (status = 'SCHEDULED')
            SQL);
        $this->addSql("ALTER TABLE plan ADD CHECK (price_minor >= 0 AND currency ~ '^[A-Z]{3}$' AND quota > 0 AND (duration_days IS NULL OR duration_days > 0))");
        foreach (['subscription', 'recruitment_order', 'entitlement'] as $table) {
            $this->addSql("ALTER TABLE $table ADD CHECK (num_nonnulls(company_id, candidate_id) = 1)");
        }
        $this->addSql(<<<'SQL'
            ALTER TABLE subscription ADD CHECK (
                (period_start IS NULL AND period_end IS NULL)
                OR (period_start IS NOT NULL AND period_end IS NOT NULL AND period_end > period_start)
            )
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE recruitment_order ADD CHECK (
                amount_minor >= 0 AND currency ~ '^[A-Z]{3}$' AND (status = 'PAID') = (paid_at IS NOT NULL)
                AND (created_by IS NOT NULL OR (subscription_id IS NOT NULL AND billing_period_start IS NOT NULL))
                AND (billing_period_start IS NULL OR subscription_id IS NOT NULL)
                AND (plan_snapshot->>'kind' IS DISTINCT FROM 'FEATURED' OR job_offer_id IS NOT NULL)
            )
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE payment ADD CHECK (
                amount_minor >= 0 AND refunded_minor BETWEEN 0 AND amount_minor
                AND (status IN ('CAPTURED', 'REFUNDED')) = (confirmed_at IS NOT NULL)
                AND (status <> 'REFUNDED' OR refunded_minor = amount_minor)
            )
            SQL);
        $this->addSql("CREATE UNIQUE INDEX uniq_payment_captured_order ON payment (order_id) WHERE status IN ('CAPTURED', 'REFUNDED')");
        $this->addSql("ALTER TABLE payment_refund ADD CHECK (amount_minor > 0 AND (status = 'SUCCEEDED') = (confirmed_at IS NOT NULL))");
        $this->addSql(<<<'SQL'
            ALTER TABLE entitlement ADD CHECK (
                quota > 0 AND used BETWEEN 0 AND quota AND (valid_until IS NULL OR valid_until > valid_from)
                AND CASE kind
                    WHEN 'FREE_APPLICATION' THEN candidate_id IS NOT NULL AND order_id IS NULL AND job_offer_id IS NULL
                        AND month_start IS NOT NULL AND extract(day FROM month_start) = 1 AND quota = 5
                        AND valid_until IS NOT NULL AND revoked_at IS NULL
                        AND valid_from = (month_start::timestamp AT TIME ZONE 'UTC')
                        AND valid_until = ((month_start + interval '1 month') AT TIME ZONE 'UTC')
                    WHEN 'UNIVERSAL_CREDIT' THEN candidate_id IS NOT NULL AND job_offer_id IS NULL
                        AND order_id IS NOT NULL AND month_start IS NULL
                    WHEN 'PUBLICATION' THEN company_id IS NOT NULL AND job_offer_id IS NULL
                        AND order_id IS NOT NULL AND month_start IS NULL
                    WHEN 'FEATURED' THEN company_id IS NOT NULL AND job_offer_id IS NOT NULL
                        AND order_id IS NOT NULL AND month_start IS NULL
                    ELSE false
                END
            )
            SQL);
        $this->addSql("CREATE UNIQUE INDEX uniq_entitlement_free_month ON entitlement (candidate_id, month_start) WHERE kind = 'FREE_APPLICATION'");
        $this->addSql("ALTER TABLE credit_consumption ADD CHECK (num_nonnulls(application_id, analysis_id) = 1 AND units > 0 AND (status = 'RESERVED') = (finalized_at IS NULL))");
        $this->addSql('CREATE UNIQUE INDEX uniq_consumption_application_lot ON credit_consumption (application_id, entitlement_id) WHERE application_id IS NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_consumption_analysis_lot ON credit_consumption (analysis_id, entitlement_id) WHERE analysis_id IS NOT NULL');
        $this->addSql('ALTER TABLE service_tariff ADD CHECK (version > 0 AND credit_cost > 0 AND (effective_until IS NULL OR effective_until > effective_from))');
        $this->addSql(<<<'SQL'
            ALTER TABLE service_tariff ADD CONSTRAINT no_tariff_overlap
            EXCLUDE USING gist (service_code WITH =, tstzrange(effective_from, effective_until, '[)') WITH &&)
            SQL);
        $this->addSql('ALTER TABLE ai_analysis ADD CHECK ((reviewed_by IS NULL) = (reviewed_at IS NULL))');
        $this->addSql("ALTER TABLE ai_usage ADD CHECK (attempt_no > 0 AND input_tokens >= 0 AND output_tokens >= 0 AND (cost_minor_estimate IS NULL OR (cost_minor_estimate >= 0 AND currency IS NOT NULL AND currency ~ '^[A-Z]{3}$')))");
        $this->addSql('ALTER TABLE platform_setting ADD CHECK (version > 0)');
        $this->addSql(<<<'SQL'
            CREATE FUNCTION protect_history() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE check_violation USING MESSAGE = 'Historical record is immutable: ' || TG_TABLE_NAME;
            END
            $$
            SQL);
        $this->addSql('CREATE TRIGGER protect_activity BEFORE UPDATE OR DELETE ON application_activity FOR EACH ROW EXECUTE FUNCTION protect_history()');
        $this->addSql('CREATE TRIGGER protect_ai_usage BEFORE UPDATE OR DELETE ON ai_usage FOR EACH ROW EXECUTE FUNCTION protect_history()');
        $this->addSql('CREATE TRIGGER protect_credit_delete BEFORE DELETE ON credit_consumption FOR EACH ROW EXECUTE FUNCTION protect_history()');
        $this->addSql('CREATE TRIGGER protect_resume_delete BEFORE DELETE ON resume FOR EACH ROW EXECUTE FUNCTION protect_history()');
        $this->addSql(<<<'SQL'
            CREATE FUNCTION protect_snapshot() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_TABLE_NAME = 'resume' THEN
                    IF (to_jsonb(NEW) - 'archived_at') IS DISTINCT FROM (to_jsonb(OLD) - 'archived_at')
                        OR (OLD.archived_at IS NOT NULL AND NEW.archived_at IS DISTINCT FROM OLD.archived_at) THEN
                        RAISE check_violation USING MESSAGE = 'Resume versions are immutable';
                    END IF;
                ELSIF TG_TABLE_NAME = 'service_tariff' THEN
                    IF (EXISTS (SELECT FROM application WHERE tariff_id = OLD.id)
                        OR EXISTS (SELECT FROM ai_analysis WHERE tariff_id = OLD.id))
                        AND (to_jsonb(NEW) - 'effective_until') IS DISTINCT FROM (to_jsonb(OLD) - 'effective_until') THEN
                        RAISE check_violation USING MESSAGE = 'Used tariff terms are immutable';
                    END IF;
                    IF NEW.effective_until IS DISTINCT FROM OLD.effective_until AND (
                        (OLD.effective_until IS NOT NULL AND (NEW.effective_until IS NULL OR NEW.effective_until > OLD.effective_until))
                        OR EXISTS (SELECT FROM application WHERE tariff_id = OLD.id AND submitted_at >= NEW.effective_until)
                        OR EXISTS (SELECT FROM ai_analysis WHERE tariff_id = OLD.id AND created_at >= NEW.effective_until)
                    ) THEN
                        RAISE check_violation USING MESSAGE = 'Tariff end must preserve past uses';
                    END IF;
                ELSIF NEW.plan_snapshot IS DISTINCT FROM OLD.plan_snapshot OR NEW.plan_id <> OLD.plan_id
                    OR NEW.company_id IS DISTINCT FROM OLD.company_id OR NEW.candidate_id IS DISTINCT FROM OLD.candidate_id
                    OR (TG_TABLE_NAME = 'recruitment_order' AND
                        (to_jsonb(NEW) - ARRAY['status', 'paid_at', 'invoice_reference'])
                            IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['status', 'paid_at', 'invoice_reference'])) THEN
                    RAISE check_violation USING MESSAGE = 'Contract terms are immutable';
                END IF;
                RETURN NEW;
            END
            $$
            SQL);
        foreach (['resume', 'service_tariff', 'recruitment_order', 'subscription'] as $table) {
            $this->addSql("CREATE TRIGGER protect_snapshot BEFORE UPDATE ON $table FOR EACH ROW EXECUTE FUNCTION protect_snapshot()");
        }
        $this->addSql(<<<'SQL'
            CREATE FUNCTION enforce_references() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                CASE TG_TABLE_NAME
                    WHEN 'candidate_profile' THEN
                        IF NOT EXISTS (SELECT FROM app_user WHERE id = NEW.user_id AND role = 'CANDIDATE') THEN
                            RAISE check_violation USING MESSAGE = 'A profile requires a candidate account';
                        END IF;
                    WHEN 'app_user' THEN
                        IF (NEW.role <> 'CANDIDATE' AND EXISTS (SELECT FROM candidate_profile WHERE user_id = NEW.id))
                           OR (NEW.role <> 'RECRUITER' AND (EXISTS (SELECT FROM job_offer WHERE responsible_recruiter_id = NEW.id)
                               OR EXISTS (SELECT FROM interview WHERE recruiter_id = NEW.id)))
                           OR (NEW.role <> OLD.role AND (EXISTS (SELECT FROM application_activity WHERE actor_id = NEW.id)
                               OR EXISTS (SELECT FROM ai_analysis WHERE requested_by = NEW.id OR reviewed_by = NEW.id)
                               OR EXISTS (SELECT FROM payment_refund WHERE requested_by = NEW.id)
                               OR EXISTS (SELECT FROM platform_setting WHERE updated_by = NEW.id)
                               OR EXISTS (SELECT FROM service_tariff WHERE created_by = NEW.id))) THEN
                            RAISE check_violation USING MESSAGE = 'Role is required by an assignment or history';
                        END IF;
                    WHEN 'job_offer' THEN
                        IF NEW.responsible_recruiter_id IS NOT NULL AND NOT EXISTS (
                            SELECT FROM app_user WHERE id = NEW.responsible_recruiter_id AND role = 'RECRUITER'
                        ) THEN
                            RAISE check_violation USING MESSAGE = 'Invalid offer recruiter';
                        END IF;
                        IF NEW.publication_entitlement_id IS NOT NULL AND NOT EXISTS (
                            SELECT FROM entitlement WHERE id = NEW.publication_entitlement_id
                                AND company_id = NEW.company_id AND kind = 'PUBLICATION'
                        ) THEN
                            RAISE check_violation USING MESSAGE = 'Invalid publication entitlement';
                        END IF;
                    WHEN 'application' THEN
                        IF NOT EXISTS (SELECT FROM job_offer WHERE id = NEW.job_offer_id AND external_source_id IS NULL) THEN
                            RAISE check_violation USING MESSAGE = 'Only internal offers accept applications';
                        END IF;
                        IF TG_OP = 'UPDATE' AND OLD.status IN ('ACCEPTED', 'REJECTED', 'WITHDRAWN') AND NEW.status <> OLD.status THEN
                            RAISE check_violation USING MESSAGE = 'Terminal application status';
                        END IF;
                    WHEN 'interview' THEN
                        IF NOT EXISTS (SELECT FROM application a JOIN job_offer j ON j.id = a.job_offer_id
                            WHERE a.id = NEW.application_id AND j.responsible_recruiter_id = NEW.recruiter_id) THEN
                            RAISE check_violation USING MESSAGE = 'Invalid interview recruiter';
                        END IF;
                    WHEN 'recruitment_order' THEN
                        IF NEW.subscription_id IS NOT NULL AND NOT EXISTS (
                            SELECT FROM subscription s WHERE s.id = NEW.subscription_id
                                AND s.plan_id = NEW.plan_id AND s.company_id IS NOT DISTINCT FROM NEW.company_id
                                AND s.candidate_id IS NOT DISTINCT FROM NEW.candidate_id
                        ) THEN
                            RAISE check_violation USING MESSAGE = 'Order and subscription have different beneficiaries or plans';
                        END IF;
                        IF NEW.job_offer_id IS NOT NULL AND NOT EXISTS (
                            SELECT FROM job_offer WHERE id = NEW.job_offer_id AND company_id = NEW.company_id
                        ) THEN
                            RAISE check_violation USING MESSAGE = 'Order targets a different company';
                        END IF;
                    WHEN 'payment' THEN
                        IF NOT EXISTS (SELECT FROM recruitment_order WHERE id = NEW.order_id
                            AND amount_minor = NEW.amount_minor AND currency = NEW.currency) THEN
                            RAISE check_violation USING MESSAGE = 'Payment differs from order terms';
                        END IF;
                    WHEN 'entitlement' THEN
                        IF NEW.order_id IS NOT NULL AND NOT EXISTS (
                            SELECT FROM recruitment_order o JOIN payment p ON p.order_id = o.id
                            WHERE o.id = NEW.order_id AND o.status = 'PAID' AND p.status IN ('CAPTURED', 'REFUNDED')
                                AND o.company_id IS NOT DISTINCT FROM NEW.company_id
                                AND o.candidate_id IS NOT DISTINCT FROM NEW.candidate_id
                                AND o.plan_snapshot->>'kind' = NEW.kind
                                AND (NEW.kind <> 'FEATURED' OR o.job_offer_id = NEW.job_offer_id)
                        ) THEN
                            RAISE check_violation USING MESSAGE = 'Entitlement requires a verified purchase for its beneficiary';
                        END IF;
                    WHEN 'ai_analysis' THEN
                        IF NEW.application_id IS NOT NULL AND NOT EXISTS (
                            SELECT FROM application WHERE id = NEW.application_id
                                AND resume_id = NEW.resume_id AND job_offer_id = NEW.job_offer_id
                        ) THEN
                            RAISE check_violation USING MESSAGE = 'Analysis targets must match the application';
                        END IF;
                END CASE;
                RETURN NEW;
            END
            $$
            SQL);
        foreach (['candidate_profile', 'job_offer', 'application', 'interview', 'recruitment_order',
            'payment', 'entitlement', 'ai_analysis'] as $table) {
            $this->addSql("CREATE TRIGGER enforce_references BEFORE INSERT OR UPDATE ON $table FOR EACH ROW EXECUTE FUNCTION enforce_references()");
        }
        $this->addSql('CREATE TRIGGER enforce_role_references BEFORE UPDATE OF role ON app_user FOR EACH ROW EXECUTE FUNCTION enforce_references()');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Preserve the invariants of recorded data.');
    }
}
