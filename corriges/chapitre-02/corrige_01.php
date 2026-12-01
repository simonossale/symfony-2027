<?php

declare(strict_types=1);

function canApply(
    bool $published,
    bool $closed,
    bool $candidateActive,
): bool {
    return $published && !$closed && $candidateActive;
}

var_export(canApply(true, false, true));
echo PHP_EOL;
var_export(canApply(true, false, false));
