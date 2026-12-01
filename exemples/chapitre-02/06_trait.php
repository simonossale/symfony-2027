<?php

declare(strict_types=1);

trait Timestampable
{
    private ?DateTimeImmutable $updatedAt = null;

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    public function hasUpdatedAt(): bool
    {
        return $this->updatedAt !== null;
    }
}

final class JobOffer
{
    use Timestampable;
}

$offer = new JobOffer();
$offer->touch();
var_export($offer->hasUpdatedAt());
