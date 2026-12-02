<?php

class OfferTitle
{
    public function __construct(private string $title)
    {
    }
    public function getTitle(): string
    {
        return $this->title;
    }
}

$first = new OfferTitle('Développeur PHP');
$second = new OfferTitle('Analyste');
echo $first->getTitle(), PHP_EOL;
echo $second->getTitle(), PHP_EOL;
?>
