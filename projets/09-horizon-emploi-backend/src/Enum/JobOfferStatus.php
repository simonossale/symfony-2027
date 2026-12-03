<?php

declare(strict_types=1);

namespace App\Enum;

enum JobOfferStatus: string
{
    case DRAFT = 'DRAFT';
    case PUBLISHED = 'PUBLISHED';
    case UNPUBLISHED = 'UNPUBLISHED';
    case CLOSED = 'CLOSED';
    case ARCHIVED = 'ARCHIVED';
}
