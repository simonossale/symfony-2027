<?php

function checkTitle(string $title): void
{
    if (trim($title) === '') {
        throw new InvalidArgumentException('Titre vide');
    }
}

try {
    checkTitle('   ');
    echo 'Titre accepté', PHP_EOL;
} catch (InvalidArgumentException $error) {
    echo $error->getMessage(), PHP_EOL;
}
?>
