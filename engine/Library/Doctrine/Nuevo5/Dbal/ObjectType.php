<?php

declare(strict_types=1);

/*
 * Based on doctrine/dbal 3.10.7 (src/Types/ObjectType.php), Copyright (c) Doctrine Project,
 * MIT license (see engine/Library/Doctrine/LICENSE).
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors) since 2026-12-13:
 * adapted to the type API of Doctrine DBAL 4 (native signatures, no getName() and no SQL comment hint),
 * conversion errors are reported with the exception of DBAL 4. Doctrine DBAL 4 removed the column type
 * "object"; nuevo5 registers this class under the same name, so existing columns keep their PHP
 * serialize format (bridge, see docs/handbuch/STICHPUNKTE.md).
 * The modifications are licensed under the MIT license as well.
 */

namespace Nuevo5\Doctrine\Dbal;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\SerializationFailed;
use Doctrine\DBAL\Types\Type;

use function is_resource;
use function restore_error_handler;
use function serialize;
use function set_error_handler;
use function stream_get_contents;
use function unserialize;

/**
 * Type that maps a PHP object to a clob SQL type (PHP serialize format, as the type "object" of Doctrine DBAL 3).
 *
 * @deprecated use the type "json" for new columns
 */
class ObjectType extends Type
{
    public const NAME = 'object';

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getClobTypeDeclarationSQL($column);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): string
    {
        return serialize($value);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed
    {
        if ($value === null) {
            return null;
        }

        $value = is_resource($value) ? stream_get_contents($value) : $value;

        set_error_handler(static function (int $code, string $message) use ($value): bool {
            throw SerializationFailed::new($value, self::NAME, $message);
        });

        try {
            return unserialize((string) $value);
        } finally {
            restore_error_handler();
        }
    }
}
