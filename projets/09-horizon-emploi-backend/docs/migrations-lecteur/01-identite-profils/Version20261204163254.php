<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204163254 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "ALTER TABLE skill ADD CONSTRAINT chk_skill_name
     CHECK (name <> '' AND name = lower(btrim(name)))"
        );

        $this->addSql(
            "ALTER TABLE career_entry
     ADD CONSTRAINT chk_career_period
     CHECK (end_date IS NULL OR end_date >= start_date)"
        );
        $this->addSql(
            "ALTER TABLE app_user ADD CONSTRAINT chk_user_email
     CHECK (email <> '' AND email = lower(btrim(email)))"
        );
        $this->addSql(
            "ALTER TABLE app_user ADD CONSTRAINT chk_user_role
     CHECK (role IN ('CANDIDATE', 'RECRUITER', 'ADMIN'))"
        );
        $this->addSql(
            "ALTER TABLE career_entry ADD CONSTRAINT chk_career_type
     CHECK (type IN ('EXPERIENCE', 'EDUCATION'))"
        );
        $this->addSql(
            "ALTER TABLE resume ADD CONSTRAINT chk_resume_metadata
     CHECK (version > 0 AND size_bytes > 0
            AND sha256 ~ '^[a-f0-9]{64}$')"
        );
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
