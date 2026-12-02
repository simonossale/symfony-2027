<?php

namespace App\Entity;

class NamespacedJobOffer
{
    public function getTitle(): string
    {
        return 'Développeur PHP';
    }
}

namespace App;

use App\Entity\NamespacedJobOffer;

$offer = new NamespacedJobOffer();
echo $offer->getTitle(), PHP_EOL;
?>
