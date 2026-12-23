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
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\PluginSdk\Internal\PluginEntries;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Checks before deleting whether other records use a record.
 *
 * @phpstan-type Described array{forceable: bool, suggestion: string|null, usages: list<array<string, mixed>>}
 */
final class UsageCheck
{
    /**
     * @var array<string, list<UsageProvider>>|null
     */
    private ?array $byType = null;

    /**
     * @param iterable<UsageProvider>       $providers
     * @param iterable<UsageProviderSource> $sources
     */
    public function __construct(
        private readonly iterable $providers,
        private readonly EntityTypeRegistry $types,
        private readonly iterable $sources = [],
        private readonly LoggerInterface $logger = new NullLogger(),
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
        return isset($this->providers()[$type]) && $this->types->get($type) !== null;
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

        throw new ProblemException(409, 'Conflict', 'The record is still in use.', 'about:blank', [], null, ['code' => 'in_use'] + $described);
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
        $providers = $this->providers()[$type] ?? throw new LogicException(sprintf('No usage provider for "%s".', $type));
        $usages = array_fill_keys($ids, []);
        foreach ($providers as $provider) {
            foreach ($provider->usages($ids) as $id => $found) {
                if (isset($usages[$id])) {
                    array_push($usages[$id], ...$found);
                }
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
                $this->logger
            );
            $this->byType = $byType;
        }

        return $this->byType;
    }
}
