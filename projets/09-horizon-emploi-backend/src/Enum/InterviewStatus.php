<?php

declare(strict_types=1);

namespace App\Enum;

enum InterviewStatus: string
{
    case SCHEDULED = 'SCHEDULED';
    case CANCELLED = 'CANCELLED';
    case COMPLETED = 'COMPLETED';
}
