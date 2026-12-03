<?php

declare(strict_types=1);

namespace App\Enum;

enum ApplicationStatus: string
{
    case SUBMITTED = 'SUBMITTED';
    case IN_REVIEW = 'IN_REVIEW';
    case SHORTLISTED = 'SHORTLISTED';
    case ACCEPTED = 'ACCEPTED';
    case REJECTED = 'REJECTED';
    case WITHDRAWN = 'WITHDRAWN';
}
