<?php

$offers = [
    ['title' => 'Développeur PHP', 'published' => true],
    ['title' => 'Analyste', 'published' => false],
];

foreach ($offers as $offer) {
    if ($offer['published']) {
        echo $offer['title'], PHP_EOL;
    }
}
?>
