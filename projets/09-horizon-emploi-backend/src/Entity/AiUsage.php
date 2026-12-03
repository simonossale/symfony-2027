<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'ai_usage')]
#[ORM\UniqueConstraint(name: 'uniq_ai_usage_analysis_id_attempt_no', columns: ['analysis_id', 'attempt_no'])]
class AiUsage
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: AiAnalysis::class)]
    #[ORM\JoinColumn(name: 'analysis_id', nullable: false, onDelete: 'RESTRICT')]
    private AiAnalysis $analysis;

    #[ORM\Column(name: 'attempt_no', type: Types::INTEGER)]
    private int $attemptNo;

    #[ORM\Column(name: 'provider', type: Types::STRING, length: 30)]
    private string $provider;

    #[ORM\Column(name: 'model', type: Types::STRING, length: 120)]
    private string $model;

    #[ORM\Column(name: 'input_tokens', type: Types::BIGINT, nullable: true)]
    private ?int $inputTokens;

    #[ORM\Column(name: 'output_tokens', type: Types::BIGINT, nullable: true)]
    private ?int $outputTokens;

    #[ORM\Column(name: 'cost_minor_estimate', type: Types::BIGINT, nullable: true)]
    private ?int $costMinorEstimate;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3, nullable: true, options: ['fixed' => true])]
    private ?string $currency;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    public function __construct(
        AiAnalysis $analysis,
        int $attemptNo,
        string $provider,
        string $model,
        DateTimeImmutable $createdAt,
        ?int $inputTokens = null,
        ?int $outputTokens = null,
        ?int $costMinorEstimate = null,
        ?string $currency = null,
    ) {
        $this->analysis = $analysis;
        $this->attemptNo = $attemptNo;
        $this->provider = $provider;
        $this->model = $model;
        $this->inputTokens = $inputTokens;
        $this->outputTokens = $outputTokens;
        $this->costMinorEstimate = $costMinorEstimate;
        $this->currency = $currency;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAnalysis(): AiAnalysis
    {
        return $this->analysis;
    }

    public function getAttemptNo(): int
    {
        return $this->attemptNo;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getInputTokens(): ?int
    {
        return $this->inputTokens;
    }

    public function getOutputTokens(): ?int
    {
        return $this->outputTokens;
    }

    public function getCostMinorEstimate(): ?int
    {
        return $this->costMinorEstimate;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
