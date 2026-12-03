<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\EntitlementKind;
use App\Enum\JobOfferStatus;
use App\Enum\Role;
use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'job_offer')]
#[ORM\UniqueConstraint(name: 'uniq_job_offer_external_source_id_external_id', columns: ['external_source_id', 'external_id'])]
#[ORM\Index(name: 'idx_job_offer_status_published_at', columns: ['status', 'published_at'])]
#[ORM\Index(name: 'idx_job_offer_status_deadline_at', columns: ['status', 'deadline_at'])]
#[ORM\Index(name: 'idx_job_offer_company_id', columns: ['company_id'])]
#[ORM\Index(name: 'idx_job_offer_category_id', columns: ['category_id'])]
#[ORM\Index(name: 'idx_job_offer_responsible_recruiter_id', columns: ['responsible_recruiter_id'])]
#[ORM\Index(name: 'idx_job_offer_created_by_user_id', columns: ['created_by_user_id'])]
#[ORM\Index(name: 'idx_job_offer_publication_entitlement_id', columns: ['publication_entitlement_id'])]
class JobOffer
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Company::class)]
    #[ORM\JoinColumn(name: 'company_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Company $company;

    #[ORM\ManyToOne(targetEntity: Category::class)]
    #[ORM\JoinColumn(name: 'category_id', nullable: false, onDelete: 'RESTRICT')]
    private Category $category;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'responsible_recruiter_id', nullable: true, onDelete: 'RESTRICT')]
    private ?User $responsibleRecruiter;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_user_id', nullable: true, onDelete: 'RESTRICT')]
    private ?User $createdBy;

    #[ORM\ManyToOne(targetEntity: ExternalJobSource::class)]
    #[ORM\JoinColumn(name: 'external_source_id', nullable: true, onDelete: 'RESTRICT')]
    private ?ExternalJobSource $externalSource;

    #[ORM\Column(name: 'external_id', type: Types::STRING, length: 200, nullable: true)]
    private ?string $externalId;

    #[ORM\Column(name: 'external_url', type: Types::TEXT, nullable: true)]
    private ?string $externalUrl;

    #[ORM\Column(name: 'external_company_name', type: Types::STRING, length: 180, nullable: true)]
    private ?string $externalCompanyName;

    #[ORM\Column(name: 'title', type: Types::STRING, length: 180)]
    private string $title;

    #[ORM\Column(name: 'slug', type: Types::STRING, length: 200, unique: true)]
    private string $slug;

    #[ORM\Column(name: 'description', type: Types::TEXT)]
    private string $description;

    #[ORM\Column(name: 'city', type: Types::STRING, length: 120)]
    private string $city;

    #[ORM\Column(name: 'contract_type', type: Types::STRING, length: 30)]
    private string $contractType;

    #[ORM\Column(name: 'experience_level', type: Types::STRING, length: 30)]
    private string $experienceLevel;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, enumType: JobOfferStatus::class)]
    private JobOfferStatus $status;

    #[ORM\Column(name: 'published_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $publishedAt;

    #[ORM\Column(name: 'deadline_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $deadlineAt;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $updatedAt;

    #[ORM\ManyToOne(targetEntity: Entitlement::class)]
    #[ORM\JoinColumn(name: 'publication_entitlement_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Entitlement $publicationEntitlement;

    /** @var Collection<int, Skill> */
    #[ORM\ManyToMany(targetEntity: Skill::class)]
    #[ORM\JoinTable(name: 'job_offer_skill')]
    #[ORM\JoinColumn(name: 'job_offer_id', onDelete: 'RESTRICT')]
    #[ORM\InverseJoinColumn(name: 'skill_id', onDelete: 'RESTRICT')]
    private Collection $requiredSkills;

    public function __construct(
        Category $category,
        string $title,
        string $slug,
        string $description,
        string $city,
        string $contractType,
        string $experienceLevel,
        JobOfferStatus $status,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
        ?Company $company = null,
        ?User $responsibleRecruiter = null,
        ?User $createdBy = null,
        ?ExternalJobSource $externalSource = null,
        ?string $externalId = null,
        ?string $externalUrl = null,
        ?string $externalCompanyName = null,
        ?DateTimeImmutable $publishedAt = null,
        ?DateTimeImmutable $deadlineAt = null,
        ?Entitlement $publicationEntitlement = null,
    ) {
        $this->company = $company;
        $this->category = $category;
        $this->responsibleRecruiter = $responsibleRecruiter;
        $this->createdBy = $createdBy;
        $this->externalSource = $externalSource;
        $this->externalId = $externalId;
        $this->externalUrl = $externalUrl;
        $this->externalCompanyName = $externalCompanyName;
        $this->changeDescription($title, $slug, $description, $city, $contractType, $experienceLevel);
        $this->status = $status;
        $this->publishedAt = $publishedAt;
        $this->deadlineAt = $deadlineAt;
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
        $this->publicationEntitlement = $publicationEntitlement;
        $this->requiredSkills = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCompany(): ?Company
    {
        return $this->company;
    }

    public function getCategory(): Category
    {
        return $this->category;
    }

    public function getResponsibleRecruiter(): ?User
    {
        return $this->responsibleRecruiter;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function getExternalSource(): ?ExternalJobSource
    {
        return $this->externalSource;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function getExternalUrl(): ?string
    {
        return $this->externalUrl;
    }

    public function getExternalCompanyName(): ?string
    {
        return $this->externalCompanyName;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function getContractType(): string
    {
        return $this->contractType;
    }

    public function getExperienceLevel(): string
    {
        return $this->experienceLevel;
    }

    public function getStatus(): JobOfferStatus
    {
        return $this->status;
    }

    public function getPublishedAt(): ?DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function getDeadlineAt(): ?DateTimeImmutable
    {
        return $this->deadlineAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getPublicationEntitlement(): ?Entitlement
    {
        return $this->publicationEntitlement;
    }

    /** @return list<Skill> */
    public function getRequiredSkills(): array
    {
        return array_values($this->requiredSkills->toArray());
    }

    public function edit(
        Category $category,
        string $title,
        string $slug,
        string $description,
        string $city,
        string $contractType,
        string $experienceLevel,
        DateTimeImmutable $deadline,
        DateTimeImmutable $at,
    ): void {
        if ($this->status === JobOfferStatus::ARCHIVED || ($this->status === JobOfferStatus::PUBLISHED && $deadline <= $at)) {
            throw new DomainViolation('Offer is archived or has an invalid deadline.');
        }
        $this->changeDescription($title, $slug, $description, $city, $contractType, $experienceLevel);
        $this->category = $category;
        $this->deadlineAt = $deadline;
        $this->updatedAt = $at;
    }

    public function publish(DateTimeImmutable $at, ?Entitlement $entitlement = null): void
    {
        $this->requireStatus(JobOfferStatus::DRAFT, JobOfferStatus::UNPUBLISHED);
        $this->validatePublication($at);
        if ($entitlement !== null && $this->publicationEntitlement === null) {
            if ($this->publishedAt !== null || $this->company === null || $entitlement->getCompany() !== $this->company
                || $entitlement->getKind() !== EntitlementKind::PUBLICATION) {
                throw new DomainViolation('Publication entitlement is unavailable for this offer.');
            }
            $entitlement->reserve(1, $at);
            $this->publicationEntitlement = $entitlement;
        }
        $this->recordPublication($at);
    }

    public function unpublish(DateTimeImmutable $at): void
    {
        $this->requireStatus(JobOfferStatus::PUBLISHED);
        $this->moveTo(JobOfferStatus::UNPUBLISHED, $at);
    }

    public function close(DateTimeImmutable $at): void
    {
        $this->requireStatus(JobOfferStatus::PUBLISHED, JobOfferStatus::UNPUBLISHED);
        $this->moveTo(JobOfferStatus::CLOSED, $at);
    }

    public function reopen(DateTimeImmutable $at): void
    {
        $this->requireStatus(JobOfferStatus::CLOSED);
        $this->validatePublication($at);
        $this->recordPublication($at);
    }

    public function archive(DateTimeImmutable $at): void
    {
        $this->requireStatus(JobOfferStatus::DRAFT, JobOfferStatus::UNPUBLISHED, JobOfferStatus::CLOSED);
        $this->moveTo(JobOfferStatus::ARCHIVED, $at);
    }

    public function acceptsApplications(DateTimeImmutable $at): bool
    {
        return $this->externalSource === null && $this->status === JobOfferStatus::PUBLISHED
            && $this->deadlineAt !== null && $at < $this->deadlineAt
            && $this->company?->getIsActive() === true && $this->category->getIsActive()
            && $this->responsibleRecruiter?->isActive() === true && $this->responsibleRecruiter->getRole() === Role::RECRUITER;
    }

    private function validatePublication(DateTimeImmutable $at): void
    {
        if (!$this->category->getIsActive()) {
            throw new DomainViolation('An active category is required.');
        }
        if ($this->externalSource !== null) {
            if (!$this->externalSource->getEnabled()) {
                throw new DomainViolation('An enabled source is required.');
            }

            return;
        }
        if ($this->company?->getIsActive() !== true || $this->deadlineAt === null || $this->deadlineAt <= $at
            || $this->responsibleRecruiter?->isActive() !== true || $this->responsibleRecruiter->getRole() !== Role::RECRUITER) {
            throw new DomainViolation('An active company and recruiter and a future deadline are required.');
        }
    }

    private function recordPublication(DateTimeImmutable $at): void
    {
        $this->publishedAt = $at;
        $this->moveTo(JobOfferStatus::PUBLISHED, $at);
    }

    private function requireStatus(JobOfferStatus ...$allowed): void
    {
        if (!in_array($this->status, $allowed, true)) {
            throw new DomainViolation('Offer transition is unavailable.');
        }
    }

    private function moveTo(JobOfferStatus $status, DateTimeImmutable $at): void
    {
        $this->status = $status;
        $this->updatedAt = $at;
    }

    private function changeDescription(string $title, string $slug, string $description, string $city, string $contractType, string $experienceLevel): void
    {
        if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) || strlen($slug) > 200
            || trim($title) === '' || mb_strlen(trim($title)) > 180 || trim($description) === ''
            || mb_strlen(trim($city)) > 120 || mb_strlen($contractType) > 30 || mb_strlen($experienceLevel) > 30) {
            throw new DomainViolation('Title, description and a valid slug are required.');
        }
        $this->title = trim($title);
        $this->slug = $slug;
        $this->description = trim($description);
        $this->city = trim($city);
        $this->contractType = $contractType;
        $this->experienceLevel = $experienceLevel;
    }
}
