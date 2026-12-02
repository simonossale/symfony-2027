<?php

class ExerciseJobOffer
{
    private bool $published = false;
    public function __construct(private string $title) {}
    public function publish(): void
    {
        $this->published = true;
    }
    public function getTitle(): string
    {
        return $this->title;
    }
    public function isPublished(): bool
    {
        return $this->published;
    }
}

$offer = new ExerciseJobOffer('Développeur PHP');
var_dump($offer->isPublished());
$offer->publish();
var_dump($offer->isPublished());
?>
