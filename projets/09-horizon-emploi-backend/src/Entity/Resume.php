<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'resume')]
#[ORM\UniqueConstraint(name: 'uniq_resume_candidate_id_version', columns: ['candidate_id', 'version'])]
#[ORM\UniqueConstraint(name: 'uniq_resume_id_candidate_id', columns: ['id', 'candidate_id'])]
class Resume
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CandidateProfile::class)]
    #[ORM\JoinColumn(name: 'candidate_id', nullable: false, onDelete: 'RESTRICT')]
    private CandidateProfile $candidate;

    #[ORM\Column(name: 'version', type: Types::INTEGER)]
    private int $version;

    #[ORM\Column(name: 'storage_key', type: Types::STRING, length: 255, unique: true)]
    private string $storageKey;

    #[ORM\Column(name: 'original_name', type: Types::STRING, length: 255)]
    private string $originalName;

    #[ORM\Column(name: 'mime_type', type: Types::STRING, length: 100)]
    private string $mimeType;

    #[ORM\Column(name: 'size_bytes', type: Types::BIGINT)]
    private int $sizeBytes;

    #[ORM\Column(name: 'sha256', type: Types::STRING, length: 64, options: ['fixed' => true])]
    private string $sha256;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'archived_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $archivedAt;

    public function __construct(
        CandidateProfile $candidate,
        int $version,
        string $storageKey,
        string $originalName,
        string $mimeType,
        int $sizeBytes,
        string $sha256,
        DateTimeImmutable $createdAt,
        ?DateTimeImmutable $archivedAt = null,
    ) {
        $this->candidate = $candidate;
        $this->version = $version;
        $this->storageKey = $storageKey;
        $this->originalName = $originalName;
        $this->mimeType = $mimeType;
        $this->sizeBytes = $sizeBytes;
        $this->sha256 = $sha256;
        $this->createdAt = $createdAt;
        $this->archivedAt = $archivedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCandidate(): CandidateProfile
    {
        return $this->candidate;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSizeBytes(): int
    {
        return $this->sizeBytes;
    }

    public function getSha256(): string
    {
        return $this->sha256;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getArchivedAt(): ?DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function storageKey(): string
    {
        return $this->storageKey;
    }

    public function archive(DateTimeImmutable $at): void
    {
        $this->archivedAt ??= $at;
    }
}
