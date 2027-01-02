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

use LogicException;
use Nuevo5\AdminApi\Controller\DashboardController;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\Components\ClassOrigin;
use Nuevo5\PluginSdk\Internal\PluginEntries;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Checks before deleting whether other records use a record. A plugin that should answer and cannot
 * ({@see MissingUsageProviders}) counts as a usage that blocks: otherwise the shop would delete what is still needed.
 *
 * @phpstan-type Described array{forceable: bool, suggestion: string|null, usages: list<array<string, mixed>>}
 */
final class UsageCheck
{
    /**
     * Type of the usage that stands for plugins that cannot answer; its label is a whole sentence
     */
    public const PLUGIN_CHECK = 'plugin-check';

    /**
     * @var array<string, list<UsageProvider>>|null
     */
    private ?array $byType = null;

    /**
     * Plugins that cannot answer, by type; '' for all types
     *
     * @var array<string, array<string, string>>
     */
    private array $silent = [];

    /**
     * @param iterable<UsageProvider>       $providers
     * @param iterable<UsageProviderSource> $sources
     */
    public function __construct(
        private readonly iterable $providers,
        private readonly EntityTypeRegistry $types,
        private readonly iterable $sources = [],
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly ?MissingUsageProviders $missing = null,
    ) {
    }

    /**
     * Record types someone reports usages for.
     *
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys($this->providers());
    }

    public function supports(string $type): bool
    {
        return (isset($this->providers()[$type]) || $this->silentPlugins($type) !== []) && $this->types->get($type) !== null;
    }

    /**
     * Throws a 409 with the usages if the record is in use. $force permits usages that are removed or reset, never
     * those that block. Call it in the transaction that deletes the record.
     *
     * @param AdminApiContext|null $context user; without one the answer has no names of using records
     */
    public function assertDeletable(string $type, int $id, bool $force, ?AdminApiContext $context = null): void
    {
        $described = $this->describe($type, [$id], $context)[$id];
        if ($described['usages'] === [] || ($force && $described['forceable'])) {
            return;
        }

        $silent = $this->silentPlugins($type);
        $detail = $silent !== [] ? $this->missing?->explain($silent, 'en') : null;

        throw new ProblemException(409, 'Conflict', $detail ?? 'The record is still in use.', 'about:blank', [], null, ['code' => 'in_use'] + $described);
    }

    /**
     * Throws a 409 if a plugin cannot answer for this type, for places that find the usages another way.
     */
    public function assertComplete(string $type, ?AdminApiContext $context = null): void
    {
        $this->providers();
        if ($this->silentPlugins($type) !== []) {
            $this->assertDeletable($type, 0, false, $context);
        }
    }

    /**
     * Usages of several records, in the form of the API.
     *
     * @param list<int> $ids
     *
     * @return array<int, Described> for every id
     */
    public function describe(string $type, array $ids, ?AdminApiContext $context): array
    {
        $providers = $this->providers()[$type] ?? [];
        $silent = $this->silentPlugins($type);
        if ($providers === [] && $silent === []) {
            throw new LogicException(sprintf('No usage provider for "%s".', $type));
        }
        $usages = array_fill_keys($ids, []);
        foreach ($providers as $provider) {
            foreach ($provider->usages($ids) as $id => $found) {
                if (isset($usages[$id])) {
                    array_push($usages[$id], ...$found);
                }
            }
        }
        if ($silent !== []) {
            $label = $this->missing?->explain($silent, $context === null ? 'en' : DashboardController::language($context));
            foreach ($ids as $id) {
                $usages[$id][] = new Usage(self::PLUGIN_CHECK, \count($silent), Usage::EFFECT_BLOCKS, [], $label);
            }
        }
        $names = $this->names(array_merge(...array_values($usages)), $context);

        return array_map(static function (array $found) use ($names): array {
            // Blocking usages first
            $order = [Usage::EFFECT_BLOCKS => 0, Usage::EFFECT_BREAKS => 1, Usage::EFFECT_RESETS => 2, Usage::EFFECT_REMOVES => 3];
            usort($found, static fn (Usage $a, Usage $b): int => $order[$a->effect] <=> $order[$b->effect]);
            $suggestions = array_map(static fn (Usage $usage): ?string => $usage->effect === Usage::EFFECT_BLOCKS ? $usage->suggestion : null, $found);

            return [
                'forceable' => array_filter($found, static fn (Usage $usage): bool => $usage->effect === Usage::EFFECT_BLOCKS) === [],
                // A record that must stay because of one usage can only be deactivated, whatever helps for the others
                'suggestion' => \in_array(Usage::SUGGEST_DEACTIVATE, $suggestions, true)
                    ? Usage::SUGGEST_DEACTIVATE
                    : (\in_array(Usage::SUGGEST_REASSIGN, $suggestions, true) ? Usage::SUGGEST_REASSIGN : null),
                'usages' => array_map(static fn (Usage $usage): array => ['type' => $usage->type]
                    + ($usage->label !== null ? ['label' => $usage->label] : [])
                    + [
                        'count' => $usage->count,
                        'effect' => $usage->effect,
                        'examples' => array_values(array_intersect_key($names[$usage->type] ?? [], array_flip($usage->exampleIds))),
                    ], $found),
            ];
        }, $usages);
    }

    /**
     * Only what plugins report, e.g. if the caller finds the usages in the shop itself. A plugin that cannot answer counts
     * as a usage of every record.
     *
     * @param list<int> $ids
     *
     * @return array<int, list<Usage>> by id; only records in use
     */
    public function fromPlugins(string $type, array $ids): array
    {
        $usages = [];
        foreach ($this->providers()[$type] ?? [] as $provider) {
            if (!ClassOrigin::isIn($provider, 'Nuevo5\AdminApi')) {
                foreach (array_intersect_key($provider->usages($ids), array_flip($ids)) as $id => $found) {
                    $usages[$id] = [...($usages[$id] ?? []), ...$found];
                }
            }
        }
        $silent = $this->silentPlugins($type);
        foreach ($silent === [] ? [] : $ids as $id) {
            $usages[$id][] = new Usage(self::PLUGIN_CHECK, \count($silent), Usage::EFFECT_BLOCKS, [], $this->missing?->explain($silent, 'en'));
        }

        return array_filter($usages);
    }

    /**
     * Names of the examples whose type the user may read.
     *
     * @param list<Usage> $usages
     *
     * @return array<string, array<int, array{id: int, label: string, description: string|null}>> by type and id
     */
    private function names(array $usages, ?AdminApiContext $context): array
    {
        $ids = [];
        foreach ($usages as $usage) {
            foreach (\array_slice($usage->exampleIds, 0, Usage::MAX_EXAMPLES) as $id) {
                $ids[$usage->type][$id] = $id;
            }
        }
        $names = [];
        foreach ($ids as $name => $wanted) {
            $type = $this->types->get($name);
            if ($type === null || $context === null || !RegisteredRights::isAllowed($context, $type->rights())) {
                continue;
            }
            foreach ($type->resolve(array_values($wanted), 'id') as $item) {
                $names[$name][$item->id] = ['id' => $item->id, 'label' => $item->label, 'description' => $item->description];
            }
        }

        return $names;
    }

    /**
     * Plugins that should answer for this type and cannot.
     *
     * @return list<string>
     */
    private function silentPlugins(string $type): array
    {
        $this->providers();

        return array_values(($this->silent[$type] ?? []) + ($this->silent[''] ?? []));
    }

    /**
     * @return array<string, list<UsageProvider>>
     */
    private function providers(): array
    {
        if ($this->byType === null) {
            $byType = [];
            PluginEntries::add(
                [...PluginEntries::of($this->providers), ...PluginEntries::of($this->sources, static fn (UsageProviderSource $source): iterable => $source->providers())],
                static function (UsageProvider $provider) use (&$byType): void {
                    $byType[$provider->recordType()][] = $provider;
                },
                $this->logger,
                function (string $plugin): void {
                    $this->silent[''][$plugin] = $plugin;
                }
            );
            $this->byType = $byType;
            foreach ($this->missing?->all() ?? [] as ['plugin' => $plugin, 'type' => $type]) {
                $this->silent[$type ?? ''][$plugin] = $plugin;
            }
        }

        return $this->byType;
    }
}
