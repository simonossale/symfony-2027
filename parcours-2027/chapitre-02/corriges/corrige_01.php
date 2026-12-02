<?php

declare(strict_types=1);

function canApplyWithActiveAccount(
    bool $published,
    bool $closed,
    bool $candidateActive
): bool {
    return $published && !$closed && $candidateActive;
}

$allowed = canApplyWithActiveAccount(true, false, true);
var_dump($allowed);
$allowed = canApplyWithActiveAccount(true, false, false);
var_dump($allowed);
?>
