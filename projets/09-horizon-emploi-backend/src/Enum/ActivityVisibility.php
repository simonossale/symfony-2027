<?php

declare(strict_types=1);

namespace App\Enum;

enum ActivityVisibility: string
{
    case INTERNAL = 'INTERNAL';
    case CANDIDATE = 'CANDIDATE';
}
