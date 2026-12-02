<?php

declare(strict_types=1);

function canApply(bool $published, bool $closed): bool
{
    return $published && !$closed;
}

$allowed = canApply(true, false);
var_dump($allowed);
var_dump(canApply(true, true));
?>
