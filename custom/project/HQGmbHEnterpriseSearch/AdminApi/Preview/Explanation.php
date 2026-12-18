<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\AdminApi\Preview;

/**
 * Score explanation of Elasticsearch ("_explanation" of a hit with "explain": true, collected by the DebugFacetHandler)
 * in a bounded form for the preview: value, description and details, at most MAX_DEPTH levels and MAX_DETAILS
 * details per level. Explanations of large queries can have thousands of nodes.
 */
final class Explanation
{
    public const MAX_DEPTH = 8;
    public const MAX_DETAILS = 25;
    public const MAX_DESCRIPTION = 500;

    /**
     * @param array<mixed> $node
     *
     * @return array{value: float, description: string, details: list<array<string, mixed>>, omitted: int}|null
     */
    public static function normalize(array $node, int $depth = 0): ?array
    {
        $value = $node['value'] ?? null;
        if (!\is_int($value) && !\is_float($value)) {
            return null;
        }
        $description = \is_string($node['description'] ?? null) ? $node['description'] : '';
        if (mb_strlen($description) > self::MAX_DESCRIPTION) {
            $description = mb_substr($description, 0, self::MAX_DESCRIPTION - 1) . '…';
        }

        $details = [];
        $omitted = 0;
        $children = \is_array($node['details'] ?? null) ? $node['details'] : [];
        foreach ($children as $child) {
            if (!\is_array($child)) {
                continue;
            }
            if ($depth + 1 >= self::MAX_DEPTH || \count($details) >= self::MAX_DETAILS) {
                ++$omitted;
                continue;
            }
            $normalized = self::normalize($child, $depth + 1);
            if ($normalized !== null) {
                $details[] = $normalized;
            }
        }

        return ['value' => (float) $value, 'description' => $description, 'details' => $details, 'omitted' => $omitted];
    }
}
