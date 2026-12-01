<?php

declare(strict_types=1);

$offer = [
    'title' => 'Développeur PHP',
    'published' => true,
    'salary' => null,
];

echo $offer['title'], PHP_EOL;
echo $offer['salary'] ?? 'Non précisé', PHP_EOL;
