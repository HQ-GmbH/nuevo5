<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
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
use Doctrine\DBAL\Types\JsonType;

/**
 * Bridge for the column type "json_array", which Doctrine DBAL 3 removed.
 *
 * Behaves like the former DBAL 2 type: an empty column value is returned as an
 * empty array. Plugins should switch their mappings to type="json".
 *
 * @deprecated since nuevo5 (Doctrine DBAL 3 upgrade), will be removed together with
 *             the upgrade to Doctrine DBAL 4. Use the type "json" instead.
 */
class JsonArrayType extends JsonType
{
    public const NAME = 'json_array';

    /**
     * @return array<mixed>
     */
    public function convertToPHPValue($value, AbstractPlatform $platform): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $result = parent::convertToPHPValue($value, $platform);

        return \is_array($result) ? $result : [];
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function requiresSQLCommentHint(AbstractPlatform $platform): bool
    {
        return true;
    }
}
