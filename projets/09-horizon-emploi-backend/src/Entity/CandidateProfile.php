<?php

declare(strict_types=1);

namespace App\Entity;

use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'candidate_profile')]
class CandidateProfile
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'RESTRICT')]
    private User $user;

    #[ORM\Column(name: 'city', type: Types::STRING, length: 120, nullable: true)]
    private ?string $city;

    #[ORM\Column(name: 'headline', type: Types::STRING, length: 200, nullable: true)]
    private ?string $headline;

    #[ORM\Column(name: 'summary', type: Types::TEXT, nullable: true)]
    private ?string $summary;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $updatedAt;

    /** @var Collection<int, Skill> */
    #[ORM\ManyToMany(targetEntity: Skill::class)]
    #[ORM\JoinTable(name: 'candidate_skill')]
    #[ORM\JoinColumn(name: 'candidate_id', onDelete: 'RESTRICT')]
    #[ORM\InverseJoinColumn(name: 'skill_id', onDelete: 'RESTRICT')]
    private Collection $skills;

    public function __construct(
        User $user,
        DateTimeImmutable $updatedAt,
        ?string $city = null,
        ?string $headline = null,
        ?string $summary = null,
    ) {
        $this->user = $user;
        $this->updateProfile($city, $headline, $summary, $updatedAt);
        $this->skills = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function getHeadline(): ?string
    {
        return $this->headline;
    }

    public function getSummary(): ?string
    {
        return $this->summary;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** @return list<Skill> */
    public function getSkills(): array
    {
        return array_values($this->skills->toArray());
    }

    public function updateProfile(?string $city, ?string $headline, ?string $summary, DateTimeImmutable $at): void
    {
        if (($city !== null && mb_strlen($city) > 120) || ($headline !== null && mb_strlen($headline) > 200)) {
            throw new DomainViolation('Invalid candidate profile.');
        }
        $this->city = $city;
        $this->headline = $headline;
        $this->summary = $summary;
        $this->updatedAt = $at;
    }

    public function addSkill(Skill $skill): void
    {
        if (!$this->skills->contains($skill)) {
            $this->skills->add($skill);
        }
    }

    public function removeSkill(Skill $skill): void
    {
        $this->skills->removeElement($skill);
    }
}
