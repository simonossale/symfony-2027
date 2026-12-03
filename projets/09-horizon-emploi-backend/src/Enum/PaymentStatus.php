<?php

declare(strict_types=1);

namespace App\Enum;

enum PaymentStatus: string
{
    case PENDING = 'PENDING';
    case FAILED = 'FAILED';
    case CAPTURED = 'CAPTURED';
    case REFUNDED = 'REFUNDED';
}
