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

namespace Nuevo5\PluginSdk\Internal;

use Closure;

/**
 * Several places of the core that take the changes within the transaction that saves them: the webhooks and the search.
 */
final class ChangeSinks implements ChangeSink
{
    /**
     * @param list<array{Closure(): ChangeSink, bool}> $sinks with whether config.php allows them; the others are never created
     */
    public function __construct(private readonly array $sinks)
    {
    }

    public function isActive(): bool
    {
        return $this->active() !== [];
    }

    public function write(ChangeSet $changes): void
    {
        foreach ($this->active() as $sink) {
            $sink->write(clone $changes);
        }
    }

    /**
     * @return list<ChangeSink>
     */
    private function active(): array
    {
        $active = [];
        foreach ($this->sinks as [$sink, $isAllowed]) {
            if ($isAllowed && $sink()->isActive()) {
                $active[] = $sink();
            }
        }

        return $active;
    }
}
