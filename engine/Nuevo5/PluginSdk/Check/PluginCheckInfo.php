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

namespace Nuevo5\PluginSdk\Check;

use InvalidArgumentException;
use Nuevo5\AdminApi\Dashboard\BackendLink;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Texts of a check in one language, plain text without HTML.
 */
#[PluginApi]
final class PluginCheckInfo
{
    /**
     * @param string                $description what is checked and what a finding means for the shop
     * @param array<string, string> $findings    text by code of the finding; the page adds the number
     * @param string                $advice      what to do, shown if there is a finding
     * @param BackendLink|null      $link        page to repair it
     */
    public function __construct(
        public readonly string $title,
        public readonly string $description,
        public readonly array $findings,
        public readonly string $advice = '',
        public readonly ?BackendLink $link = null,
    ) {
        if (trim($title) === '' || array_filter($findings, static fn (mixed $text): bool => !\is_string($text)) !== []) {
            throw new InvalidArgumentException('A check needs a title and one text for each code.');
        }
    }
}
