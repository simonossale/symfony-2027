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
}

$offer = new JobOffer('Développeur PHP');
$offer->publish();
echo $offer->getTitle();
