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

namespace Nuevo5\AdminApi\Plugin;

use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadCheck;

/**
 * Safe mode for troubleshooting: switches off all plugins that do not belong to the shop and remembers them, so that
 * they can be switched on again together.
 *
 * @phpstan-type Failure array{name: string, label: string, reason: string|null}
 */
final class PluginSafeMode
{
    public function __construct(private readonly PluginRecords $records, private readonly PluginActions $actions, private readonly ?PluginLoadCheck $loadCheck = null)
    {
    }

    /**
     * @return array{enabled: bool, switchedOff: list<array{name: string, label: string}>, active: list<array{name: string, label: string}>}
     */
    public function state(): array
    {
        $switchedOff = [];
        $active = [];
        foreach ($this->records->thirdParty() as $plugin) {
            $entry = ['name' => $plugin['name'], 'label' => $plugin['label']];
            if ($plugin['active'] && $plugin['installed']) {
                $active[] = $entry;
            } elseif ($plugin['inSafeMode'] && $plugin['installed']) {
                $switchedOff[] = $entry;
            }
        }

        return ['enabled' => $switchedOff !== [], 'switchedOff' => $switchedOff, 'active' => $active];
    }

    /**
     * A plugin that fails while it is switched off is switched off anyway, without its own code.
     *
     * @return array{failed: list<Failure>, caches: list<string>}
     */
    public function enable(): array
    {
        $failed = [];
        $caches = [];
        foreach ($this->records->thirdParty() as $plugin) {
            if (!$plugin['active'] || !$plugin['installed']) {
                continue;
            }
            $this->records->setSafeMode($plugin['id'], true);
            try {
                $caches[] = $this->actions->deactivate($plugin['name'])['caches'];
            } catch (ProblemException $problem) {
                if (self::isBusy($problem)) {
                    $this->records->setSafeMode($plugin['id'], false);
                    throw $problem;
                }
                $failed[] = self::failure($plugin['name'], $plugin['label'], $problem);
            }
            $this->records->forceInactive($plugin['id']);
        }

        return ['failed' => $failed, 'caches' => self::merge($caches)];
    }

    /**
     * Switches on again what enable() switched off. A plugin that fails stays off. If it makes further actions in this
     * request impossible, the others stay remembered, so that ending the safe mode once more switches them on.
     *
     * @return array{failed: list<Failure>, caches: list<string>}
     */
    public function disable(): array
    {
        $failed = [];
        $caches = [];
        // In the order of their installation: a plugin can need an older one
        $plugins = array_values(array_filter(array_reverse($this->records->thirdParty()), static fn (array $plugin): bool => $plugin['inSafeMode']));
        if (\count($plugins) > 1) {
            // One trial start for all; only if it fails, each plugin gets its own
            $this->loadCheck?->check(array_column($plugins, 'name'));
        }
        foreach ($plugins as $plugin) {
            if ($plugin['installed'] && !$plugin['active']) {
                try {
                    $caches[] = $this->actions->activate($plugin['name'])['caches'];
                } catch (ProblemException $problem) {
                    if (self::isBusy($problem)) {
                        throw $problem;
                    }
                    $failed[] = self::failure($plugin['name'], $plugin['label'], $problem);
                }
            }
            $this->records->setSafeMode($plugin['id'], false);
            if (!$this->actions->isUsable()) {
                break;
            }
        }

        return ['failed' => $failed, 'caches' => self::merge($caches)];
    }

    private static function isBusy(ProblemException $problem): bool
    {
        return ($problem->toArray()['code'] ?? null) === 'busy';
    }

    /**
     * @return Failure
     */
    private static function failure(string $name, string $label, ProblemException $problem): array
    {
        $reason = $problem->toArray()['reason'] ?? null;

        return ['name' => $name, 'label' => $label, 'reason' => \is_string($reason) ? $reason : null];
    }

    /**
     * @param list<list<string>> $caches
     *
     * @return list<string>
     */
    private static function merge(array $caches): array
    {
        return array_values(array_unique(array_merge(...$caches)));
    }
}
