<?php

declare(strict_types=1);

namespace App\Enum;

enum SubscriptionStatus: string
{
    case PENDING = 'PENDING';
    case ACTIVE = 'ACTIVE';
    case CANCELLED = 'CANCELLED';
    case EXPIRED = 'EXPIRED';
}
