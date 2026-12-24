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

namespace Nuevo5\AdminApi\SystemCheck;

use Nuevo5\PluginSdk\Check\PluginCheck;

/**
 * Check of a plugin, translated by PluginChecks. It brings its texts itself.
 */
final class PluginSystemCheck extends SystemCheck
{
    public function __construct(
        public readonly PluginCheck $source,
        public readonly string $plugin,
        private readonly ListCheck $check,
    ) {
        parent::__construct($check->key, $check->group, $check->rights);
    }

    public function run(CheckContext $context): CheckResult
    {
        return $this->check->run($context);
    }

    public function findings(CheckContext $context, int $limit, ?array $entityIds = null): array
    {
        return $this->check->findings($context, $limit, $entityIds);
    }
}
