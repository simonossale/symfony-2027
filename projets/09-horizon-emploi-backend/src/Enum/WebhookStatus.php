<?php

declare(strict_types=1);

namespace App\Enum;

enum WebhookStatus: string
{
    case RECEIVED = 'RECEIVED';
    case PROCESSED = 'PROCESSED';
    case FAILED = 'FAILED';
}
