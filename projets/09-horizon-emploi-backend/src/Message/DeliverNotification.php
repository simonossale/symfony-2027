<?php

declare(strict_types=1);

namespace App\Message;

final readonly class DeliverNotification
{
    public function __construct(public int $notification)
    {
    }
}
