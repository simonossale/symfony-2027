<?php

declare(strict_types=1);

namespace App\Enum;

enum Role: string
{
    case CANDIDATE = 'CANDIDATE';
    case RECRUITER = 'RECRUITER';
    case ADMIN = 'ADMIN';
}
