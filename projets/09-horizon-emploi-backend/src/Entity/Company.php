<?php

declare(strict_types=1);

namespace App\Entity;

use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'company')]
class Company
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 180)]
    private string $name;

    #[ORM\Column(name: 'registration_no', type: Types::STRING, length: 80, nullable: true)]
    private ?string $registrationNo;

    #[ORM\Column(name: 'contact_email', type: Types::STRING, length: 180, nullable: true)]
    private ?string $contactEmail;

    #[ORM\Column(name: 'contact_name', type: Types::STRING, length: 160, nullable: true)]
    private ?string $contactName;

    #[ORM\Column(name: 'phone', type: Types::STRING, length: 30, nullable: true)]
    private ?string $phone;

    #[ORM\Column(name: 'billing_address', type: Types::TEXT, nullable: true)]
    private ?string $billingAddress;

    #[ORM\Column(name: 'is_active', type: Types::BOOLEAN)]
    private bool $isActive;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    public function __construct(
        string $name,
        bool $isActive,
        DateTimeImmutable $createdAt,
        ?string $registrationNo = null,
        ?string $contactEmail = null,
        ?string $contactName = null,
        ?string $phone = null,
        ?string $billingAddress = null,
    ) {
        $this->rename($name);
        $this->registrationNo = $registrationNo;
        $this->contactEmail = $contactEmail;
        $this->contactName = $contactName;
        $this->phone = $phone;
        $this->billingAddress = $billingAddress;
        $this->isActive = $isActive;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getRegistrationNo(): ?string
    {
        return $this->registrationNo;
    }

    public function getContactEmail(): ?string
    {
        return $this->contactEmail;
    }

    public function getContactName(): ?string
    {
        return $this->contactName;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getBillingAddress(): ?string
    {
        return $this->billingAddress;
    }

    public function getIsActive(): bool
    {
        return $this->isActive;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function rename(string $name): void
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 180) {
            throw new DomainViolation('Invalid company name.');
        }
        $this->name = $name;
    }

    public function deactivate(): void
    {
        $this->isActive = false;
    }
}
