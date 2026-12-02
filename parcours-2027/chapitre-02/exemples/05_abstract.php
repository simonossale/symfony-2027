<?php

abstract class BaseImporter
{
    abstract public function source(): string;

    public function describe(): string
    {
        return 'Source : '.$this->source();
    }
}
class CsvImporter extends BaseImporter
{
    public function source(): string
    {
        return 'CSV';
    }
}

$importer = new CsvImporter();
echo $importer->describe(), PHP_EOL;
?>
