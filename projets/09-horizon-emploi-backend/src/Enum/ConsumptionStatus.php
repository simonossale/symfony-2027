<?php

declare(strict_types=1);

namespace App\Enum;

enum ConsumptionStatus: string
{
    case RESERVED = 'RESERVED';
    case COMMITTED = 'COMMITTED';
    case RELEASED = 'RELEASED';
}
