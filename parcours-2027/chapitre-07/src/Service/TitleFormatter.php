<?php

namespace App\Service;

class TitleFormatter
{
    public function format(string $title): string
    {
        return mb_strtoupper(trim($title), 'UTF-8');
    }
}
