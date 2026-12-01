<?php

declare(strict_types=1);

function canApply(bool $published, bool $closed): bool
{
    return $published && !$closed;
}

var_export(canApply(true, false));
echo PHP_EOL;
var_export(canApply(true, true));
