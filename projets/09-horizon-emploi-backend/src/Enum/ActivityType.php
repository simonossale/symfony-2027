<?php

declare(strict_types=1);

namespace App\Enum;

enum ActivityType: string
{
    case NOTE = 'NOTE';
    case STATUS_CHANGE = 'STATUS_CHANGE';
}
