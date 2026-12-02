<?php

declare(strict_types=1);

function displayCity(?string $city): void
{
    echo $city ?? 'Ville inconnue', PHP_EOL;
}

$city = 'Rabat';
displayCity($city);
displayCity(null);
?>
