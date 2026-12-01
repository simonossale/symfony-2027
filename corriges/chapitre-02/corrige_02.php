<?php

declare(strict_types=1);

final class JobOffer
{
    public function __construct(
        private string $title,
        private bool $published = false,
    ) {}

    public function getTitle(): string
    {
        return $this->title;
    }

    public function publish(): void
    {
        $this->published = true;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }
}

$offer = new JobOffer('Développeur PHP');
var_export($offer->isPublished());
echo PHP_EOL;
$offer->publish();
var_export($offer->isPublished());
