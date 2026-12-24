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

namespace Nuevo5\AdminApi\Usage;

use InvalidArgumentException;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Records of one type that use a record.
 */
#[PluginApi]
final class Usage
{
    public const EFFECT_BLOCKS = 'blocks';
    public const EFFECT_REMOVES = 'removes';
    public const EFFECT_RESETS = 'resets';
    /**
     * Links to the record lead nowhere
     */
    public const EFFECT_BREAKS = 'breaks';

    public const SUGGEST_DEACTIVATE = 'deactivate';
    public const SUGGEST_REASSIGN = 'reassign';

    public const MAX_EXAMPLES = 5;

    /**
     * @param string                               $type       type of the using records: letters, digits, "-" and "_"
     * @param int                                  $count      exact number
     * @param 'blocks'|'removes'|'resets'|'breaks' $effect     what happens to them when the record is deleted
     * @param list<int>                            $exampleIds ids of some of them; UsageCheck adds the names from the entity
     *                                                         type of the same name if the user may read it
     * @param string|null                          $label      text for the user, for types of plugins
     * @param 'deactivate'|'reassign'|null         $suggestion what to do instead of deleting
     */
    public function __construct(
        public readonly string $type,
        public readonly int $count,
        public readonly string $effect,
        public readonly array $exampleIds = [],
        public readonly ?string $label = null,
        public readonly ?string $suggestion = null,
    ) {
        if (preg_match('/^[a-z][a-z0-9_-]*$/D', $type) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid type of usage "%s".', $type));
        }
        if (!\in_array($effect, [self::EFFECT_BLOCKS, self::EFFECT_REMOVES, self::EFFECT_RESETS, self::EFFECT_BREAKS], true)) {
            throw new InvalidArgumentException(sprintf('Invalid effect "%s" of the usage "%s".', $effect, $type));
        }
    }
}
