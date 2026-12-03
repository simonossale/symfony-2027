<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ConsumptionStatus;
use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'credit_consumption')]
#[ORM\Index(name: 'idx_credit_consumption_operation_key', columns: ['operation_key'])]
#[ORM\Index(name: 'idx_credit_consumption_entitlement_id', columns: ['entitlement_id'])]
#[ORM\Index(name: 'idx_credit_consumption_application_id', columns: ['application_id'])]
#[ORM\Index(name: 'idx_credit_consumption_analysis_id', columns: ['analysis_id'])]
class CreditConsumption
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Entitlement::class)]
    #[ORM\JoinColumn(name: 'entitlement_id', nullable: false, onDelete: 'RESTRICT')]
    private Entitlement $entitlement;

    #[ORM\ManyToOne(targetEntity: Application::class)]
    #[ORM\JoinColumn(name: 'application_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Application $application;

    #[ORM\ManyToOne(targetEntity: AiAnalysis::class)]
    #[ORM\JoinColumn(name: 'analysis_id', nullable: true, onDelete: 'RESTRICT')]
    private ?AiAnalysis $analysis;

    #[ORM\Column(name: 'units', type: Types::INTEGER)]
    private int $units;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, enumType: ConsumptionStatus::class)]
    private ConsumptionStatus $status;

    #[ORM\Column(name: 'allocation_key', type: Types::STRING, length: 180, unique: true)]
    private string $allocationKey;

    #[ORM\Column(name: 'operation_key', type: Types::STRING, length: 180)]
    private string $operationKey;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'finalized_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $finalizedAt;

    public function __construct(
        Entitlement $entitlement,
        int $units,
        ConsumptionStatus $status,
        string $allocationKey,
        string $operationKey,
        DateTimeImmutable $createdAt,
        ?Application $application = null,
        ?AiAnalysis $analysis = null,
        ?DateTimeImmutable $finalizedAt = null,
    ) {
        $this->entitlement = $entitlement;
        $this->application = $application;
        $this->analysis = $analysis;
        $this->units = $units;
        $this->status = $status;
        $this->allocationKey = $allocationKey;
        $this->operationKey = $operationKey;
        $this->createdAt = $createdAt;
        $this->finalizedAt = $finalizedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEntitlement(): Entitlement
    {
        return $this->entitlement;
    }

    public function getApplication(): ?Application
    {
        return $this->application;
    }

    public function getAnalysis(): ?AiAnalysis
    {
        return $this->analysis;
    }

    public function getUnits(): int
    {
        return $this->units;
    }

    public function getStatus(): ConsumptionStatus
    {
        return $this->status;
    }

    public function getAllocationKey(): string
    {
        return $this->allocationKey;
    }

    public function getOperationKey(): string
    {
        return $this->operationKey;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getFinalizedAt(): ?DateTimeImmutable
    {
        return $this->finalizedAt;
    }

    public function commit(DateTimeImmutable $at): void
    {
        if ($this->status !== ConsumptionStatus::RESERVED) {
            throw new DomainViolation('Only reserved credits can be committed.');
        }
        $this->status = ConsumptionStatus::COMMITTED;
        $this->finalizedAt = $at;
    }

    public function release(DateTimeImmutable $at): void
    {
        if ($this->status !== ConsumptionStatus::RESERVED || $this->analysis === null) {
            throw new DomainViolation('Only reserved analysis credits can be released.');
        }
        $this->entitlement->release($this->units, $at);
        $this->status = ConsumptionStatus::RELEASED;
        $this->finalizedAt = $at;
    }
}
