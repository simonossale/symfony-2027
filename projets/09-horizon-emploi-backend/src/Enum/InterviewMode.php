<?php

declare(strict_types=1);

namespace App\Enum;

enum InterviewMode: string
{
    case ONSITE = 'ONSITE';
    case VIDEO = 'VIDEO';
    case PHONE = 'PHONE';
}
