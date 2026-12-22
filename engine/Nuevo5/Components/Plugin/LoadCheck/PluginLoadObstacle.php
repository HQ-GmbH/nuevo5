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

namespace Nuevo5\Components\Plugin\LoadCheck;

/**
 * Why the shop cannot try plugins before they are switched on, or not reliably.
 */
final class PluginLoadObstacle
{
    /**
     * Switched off in config.php.
     */
    public const DISABLED = 'disabled';

    /**
     * PHP has switched off functions that processes need; detail "functions".
     */
    public const FUNCTIONS_BLOCKED = 'functions_blocked';

    /**
     * No PHP for the command line was found, or there is none at the path in config.php.
     */
    public const NO_PHP = 'no_php';

    /**
     * The process did not start.
     */
    public const NOT_STARTED = 'not_started';

    /**
     * The process has another PHP version than the shop; details "process" and "shop".
     */
    public const OTHER_VERSION = 'other_version';

    /**
     * The process lacks extensions of the shop; detail "extensions". A start that works still counts, one that fails
     * does not.
     */
    public const MISSING_EXTENSIONS = 'missing_extensions';

    /**
     * The shop does not start in the process, even without the plugin.
     */
    public const SHOP_FAILS = 'shop_fails';

    /**
     * @param self::*               $code
     * @param array<string, string> $details names and versions only, no paths
     */
    public function __construct(public readonly string $code, public readonly array $details = [])
    {
    }

    /**
     * English text for the console and the log.
     */
    public function message(): string
    {
        return match ($this->code) {
            self::DISABLED => 'The check is switched off in config.php (plugin_management, load_check).',
            self::FUNCTIONS_BLOCKED => sprintf('PHP is not allowed to start processes here (disable_functions: %s).', $this->details['functions'] ?? ''),
            self::NO_PHP => 'No PHP for the command line was found (config.php: plugin_management, load_check, php_binary).',
            self::NOT_STARTED => 'The PHP process did not start.',
            self::OTHER_VERSION => sprintf('The PHP process has version %s, but the shop runs with %s.', $this->details['process'] ?? '', $this->details['shop'] ?? ''),
            self::MISSING_EXTENSIONS => sprintf('The PHP process lacks extensions of the shop: %s.', $this->details['extensions'] ?? ''),
            self::SHOP_FAILS => 'The shop does not start in a PHP process of its own, even without the plugin.',
        };
    }
}
