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

namespace Nuevo5\Components\Newsletter;

use Shopware_Components_Config;

/**
 * Basic setting "nuevo5NewsletterTracking" (migration 3221): whether opened newsletters and clicks are counted. Off,
 * newsletters have neither the picture that counts nor the mark in their links, and marks of older ones are ignored.
 */
final class NewsletterTracking
{
    public const SETTING = 'nuevo5NewsletterTracking';

    /**
     * Address of the picture in the templates, also in those of plugins and older themes
     */
    private const PIXEL = '#<img\b[^>]*\bsrc\s*=\s*(["\'])[^"\'>]*/backend/newsletter/log\b[^"\'>]*\1[^>]*>#i';

    public function __construct(private readonly Shopware_Components_Config $config)
    {
    }

    public function isEnabled(): bool
    {
        // Without the setting (before its migration) as in older versions
        return (bool) ($this->config->get(self::SETTING) ?? true);
    }

    public static function withoutPixel(string $html): string
    {
        return preg_replace(self::PIXEL, '', $html) ?? $html;
    }
}
