<?php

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
class TimestampedJobOffer
{
    use Timestampable;
}

$offer = new TimestampedJobOffer();
var_dump($offer->hasUpdatedAt());
$offer->touch();
var_dump($offer->hasUpdatedAt());
?>
