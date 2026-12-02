<?php

class JobOffer
{
    private string $title;
    private bool $published = false;

    public function __construct(string $title)
    {
        $this->title = $title;
    }
    public function publish(): void
    {
        $this->published = true;
    }
    public function getTitle(): string
    {
        return $this->title;
    }
}

$offer = new JobOffer('Développeur PHP');
$offer->publish();
echo $offer->getTitle(), PHP_EOL;
?>
