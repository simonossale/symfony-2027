<?php

declare(strict_types=1);

namespace App\Enum;

enum PlanKind: string
{
    case PUBLICATION = 'PUBLICATION';
    case FEATURED = 'FEATURED';
    case UNIVERSAL_CREDIT = 'UNIVERSAL_CREDIT';
}
