<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Skill;
use App\Entity\User;
use App\Enum\CareerEntryType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

final readonly class CandidateAccount
{
    public function __construct(private Connection $db, private Access $access, private ClockInterface $clock)
    {
    }

    public function updateProfile(int $actor, ?string $city, ?string $headline, ?string $summary): void
    {
        $candidate = $this->access->candidate($actor);
        $this->db->update('candidate_profile', [
            'city' => $city, 'headline' => $headline, 'summary' => $summary,
            'updated_at' => DateSql::timestamp($this->clock->now()),
        ], ['id' => $candidate]);
    }

    public function updateIdentity(int $actor, string $email, string $firstName, string $lastName, ?string $phone): void
    {
        $this->access->candidate($actor);
        $email = User::normalizeEmail($email);
        $firstName = trim($firstName);
        $lastName = trim($lastName);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180 || $firstName === '' || $lastName === ''
            || mb_strlen($firstName) > 100 || mb_strlen($lastName) > 100 || ($phone !== null && mb_strlen($phone) > 30)) {
            throw new DomainViolation('Invalid candidate identity.');
        }
        $this->db->executeStatement('UPDATE app_user SET email=?, first_name=?, last_name=?, phone=?,
            verified_at=CASE WHEN email=? THEN verified_at ELSE NULL END WHERE id=?',
            [$email, $firstName, $lastName, $phone, $email, $actor]);
    }

    public function saveCareerEntry(
        int $actor,
        CareerEntryType $type,
        string $organization,
        string $title,
        \DateTimeImmutable $start,
        ?\DateTimeImmutable $end = null,
        ?string $description = null,
        ?int $entry = null,
    ): int {
        $candidate = $this->access->candidate($actor);
        if (trim($organization) === '' || trim($title) === '' || ($end !== null && $end->format('Y-m-d') < $start->format('Y-m-d'))) {
            throw new DomainViolation('Invalid experience or education period.');
        }
        $data = [$type->value, trim($organization), trim($title), $start->format('Y-m-d'), $end?->format('Y-m-d'), $description];
        if ($entry === null) {
            return (int) $this->db->fetchOne('INSERT INTO career_entry
                (type, organization, title, start_date, end_date, description, candidate_id)
                VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING id', [...$data, $candidate]);
        }
        $updated = $this->db->executeStatement('UPDATE career_entry SET type=?, organization=?, title=?, start_date=?, end_date=?, description=?
            WHERE candidate_id=? AND id=?', [...$data, $candidate, $entry]);
        if ($updated !== 1) {
            throw new DomainViolation('Unknown career entry for this candidate.');
        }

        return $entry;
    }

    public function changeSkill(int $actor, string $name, bool $selected): void
    {
        $candidate = $this->access->candidate($actor);
        $skill = $this->db->fetchOne('SELECT id FROM skill WHERE name = ?', [Skill::normalize($name)]);
        if ($skill === false) {
            throw new DomainViolation('Unknown skill.');
        }
        if ($selected) {
            $this->db->executeStatement('INSERT INTO candidate_skill (candidate_id, skill_id) VALUES (?, ?) ON CONFLICT DO NOTHING', [$candidate, $skill]);
        } else {
            $this->db->delete('candidate_skill', ['candidate_id' => $candidate, 'skill_id' => $skill]);
        }
    }

    public function favorite(int $actor, int $offer, bool $selected): void
    {
        $candidate = $this->access->candidate($actor);
        if ($selected) {
            $now = DateSql::timestamp($this->clock->now());
            $matched = $this->db->fetchOne("SELECT id FROM job_offer WHERE id=? AND status='PUBLISHED' AND (deadline_at IS NULL OR deadline_at>?)", [$offer, $now]);
            if ($matched === false) {
                throw new DomainViolation('Offer is unavailable.');
            }
            $this->db->executeStatement('INSERT INTO favorite (candidate_id, job_offer_id, created_at) VALUES (?, ?, ?) ON CONFLICT DO NOTHING',
                [$candidate, $offer, $now]);
        } else {
            $this->db->delete('favorite', ['candidate_id' => $candidate, 'job_offer_id' => $offer]);
        }
    }
}
