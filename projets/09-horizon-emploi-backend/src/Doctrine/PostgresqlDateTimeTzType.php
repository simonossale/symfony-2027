<?php

declare(strict_types=1);

namespace App\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\DateTimeTzImmutableType;
use Doctrine\DBAL\Types\Exception\InvalidFormat;

final class PostgresqlDateTimeTzType extends DateTimeTzImmutableType
{
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return 'TIMESTAMP(6) WITH TIME ZONE';
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return $value instanceof DateTimeImmutable
            ? $value->format('Y-m-d H:i:s.uP')
            : parent::convertToDatabaseValue($value, $platform);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            return parent::convertToPHPValue($value, $platform);
        }

        // PostgreSQL omits trailing fractional zeros in its textual representation.
        $format = str_contains($value, '.') ? 'Y-m-d H:i:s.uO' : $platform->getDateTimeTzFormatString();

        return DateTimeImmutable::createFromFormat($format, $value)
            ?: throw InvalidFormat::new($value, self::class, $format);
    }
}
