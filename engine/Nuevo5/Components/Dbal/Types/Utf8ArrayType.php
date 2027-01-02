<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace Nuevo5\Components\Dbal\Types;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Nuevo5\Components\Dbal\SerializedText;
use Shopware\Components\Model\DBAL\Types\AllowInvalidArrayType;

/**
 * Type "array" for columns with the character set utf8mb3, see {@see SerializedText::encode()}. The type
 * "array" itself stays as it is: the columns of plugins may store every character.
 */
final class Utf8ArrayType extends AllowInvalidArrayType
{
    public const NAME = 'utf8_array';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): string
    {
        return SerializedText::encode($value);
    }
}
