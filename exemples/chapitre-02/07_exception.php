<?php

declare(strict_types=1);

$closed = true;

try {
    if ($closed) {
        throw new DomainException('Offre clôturée');
    }
} catch (DomainException $e) {
    echo $e->getMessage();
}
