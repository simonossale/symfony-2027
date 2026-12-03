<?php

declare(strict_types=1);

namespace App\Enum;

enum EntitlementKind: string
{
    case FREE_APPLICATION = 'FREE_APPLICATION';
    case PUBLICATION = 'PUBLICATION';
    case FEATURED = 'FEATURED';
    case UNIVERSAL_CREDIT = 'UNIVERSAL_CREDIT';
}
