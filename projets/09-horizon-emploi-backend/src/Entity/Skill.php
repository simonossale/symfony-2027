<?php

declare(strict_types=1);

namespace App\Entity;

use App\Service\DomainViolation;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'skill')]
class Skill
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 120, unique: true)]
    private string $name;

    public function __construct(
        string $name,
    ) {
        $this->rename($name);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public static function normalize(string $name): string
    {
        return mb_strtolower(trim($name), 'UTF-8');
    }

    public function rename(string $name): void
    {
        $name = self::normalize($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new DomainViolation('Invalid skill.');
        }
        $this->name = $name;
    }
}
