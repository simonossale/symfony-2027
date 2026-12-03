<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Role;
use App\Repository\UserRepository;
use App\Service\DomainViolation;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use JsonSerializable;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, JsonSerializable
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(name: 'email', type: Types::STRING, length: 180, unique: true)]
    private string $email;

    #[ORM\Column(name: 'password_hash', type: Types::STRING, length: 255)]
    private string $passwordHash;

    #[ORM\Column(name: 'role', type: Types::STRING, length: 30, enumType: Role::class)]
    private Role $role;

    #[ORM\Column(name: 'is_active', type: Types::BOOLEAN)]
    private bool $isActive;

    #[ORM\Column(name: 'verified_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $verifiedAt;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'first_name', type: Types::STRING, length: 100)]
    private string $firstName;

    #[ORM\Column(name: 'last_name', type: Types::STRING, length: 100)]
    private string $lastName;

    #[ORM\Column(name: 'phone', type: Types::STRING, length: 30, nullable: true)]
    private ?string $phone;

    public function __construct(
        string $email,
        string $passwordHash,
        Role $role,
        bool $isActive,
        DateTimeImmutable $createdAt,
        string $firstName,
        string $lastName,
        ?DateTimeImmutable $verifiedAt = null,
        ?string $phone = null,
    ) {
        $this->email = self::normalizeEmail($email);
        $this->passwordHash = $passwordHash;
        $this->role = $role;
        $this->isActive = $isActive;
        $this->verifiedAt = $verifiedAt;
        $this->createdAt = $createdAt;
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->phone = $phone;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRole(): Role
    {
        return $this->role;
    }

    public function getVerifiedAt(): ?DateTimeImmutable
    {
        return $this->verifiedAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        return ['ROLE_'.$this->role->value];
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function replacePasswordHash(#[\SensitiveParameter] string $passwordHash): void
    {
        $this->passwordHash = $passwordHash;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function __serialize(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'role' => $this->role,
            'isActive' => $this->isActive,
            'verifiedAt' => $this->verifiedAt,
            'createdAt' => $this->createdAt,
            'firstName' => $this->firstName,
            'lastName' => $this->lastName,
            'phone' => $this->phone,
            'passwordFingerprint' => hash('crc32c', $this->passwordHash),
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->id = $data['id'];
        $this->email = $data['email'];
        $this->role = $data['role'];
        $this->isActive = $data['isActive'];
        $this->verifiedAt = $data['verifiedAt'];
        $this->createdAt = $data['createdAt'];
        $this->firstName = $data['firstName'];
        $this->lastName = $data['lastName'];
        $this->phone = $data['phone'];
        $this->passwordHash = $data['passwordFingerprint'];
    }

    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'email' => $this->email, 'role' => $this->role->value];
    }

    public function activate(): void
    {
        $this->isActive = true;
    }

    public function deactivate(): void
    {
        $this->isActive = false;
    }

    public function changeRole(Role $role): void
    {
        $this->role = $role;
    }

    public function updateIdentity(string $email, string $firstName, string $lastName, ?string $phone): void
    {
        $email = self::normalizeEmail($email);
        $firstName = trim($firstName);
        $lastName = trim($lastName);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180 || $firstName === '' || $lastName === ''
            || mb_strlen($firstName) > 100 || mb_strlen($lastName) > 100 || ($phone !== null && mb_strlen($phone) > 30)) {
            throw new DomainViolation('Invalid candidate identity.');
        }
        if ($this->email !== $email) {
            $this->verifiedAt = null;
        }
        $this->email = $email;
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->phone = $phone;
    }
}
