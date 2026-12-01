<?php

declare(strict_types=1);

abstract class OfferImporter
{
    abstract public function source(): string;

    public function describe(): string
    {
        return 'Import : ' . $this->source();
    }
}

final class CsvImporter extends OfferImporter
{
    public function source(): string
    {
        return 'CSV';
    }
}

echo (new CsvImporter())->describe();
