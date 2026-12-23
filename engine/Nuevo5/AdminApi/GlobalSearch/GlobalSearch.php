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

namespace Nuevo5\AdminApi\GlobalSearch;

use LogicException;
use Nuevo5\AdminApi\Dashboard\DashboardRegistry;
use Nuevo5\AdminApi\Dashboard\QueryTimeLimit;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Asks every group the user has a right for. A group that fails or takes too long is reported as failed, the others
 * answer.
 */
class GlobalSearch
{
    public const MIN_LENGTH = 2;
    public const MAX_LENGTH = 100;

    /**
     * Hits per group
     */
    public const MAX_HITS = 5;

    /**
     * Limit of each group and of all together; groups that do not get their turn are reported as failed
     */
    private const GROUP_MILLISECONDS = 1500;
    private const TOTAL_MILLISECONDS = 4000;

    /**
     * @var array<string, SearchProvider>|null
     */
    private ?array $providers = null;

    /**
     * @param iterable<SearchProvider> $services
     */
    public function __construct(
        private readonly iterable $services,
        private readonly QueryTimeLimit $limit,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<array{name: string, plugin: string|null, failed: bool, items: list<array<string, mixed>>}>
     */
    public function search(string $term, AdminApiContext $context, string $language): array
    {
        // The tables hold no characters above U+FFFF; compared with one, MySQL would not use the indexes
        $term = trim((string) preg_replace('/[\s\x{10000}-\x{10FFFF}]+/u', ' ', $term));
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }
        $start = hrtime(true);
        $groups = [];
        foreach ($this->providers() as $name => $provider) {
            if (!RegisteredRights::isAllowed($context, $provider->rights())) {
                continue;
            }
            $items = null;
            if (hrtime(true) - $start < self::TOTAL_MILLISECONDS * 1_000_000) {
                try {
                    $items = $this->limit->run(self::GROUP_MILLISECONDS, static fn (): array => $provider->search($term, self::MAX_HITS, $context, $language));
                } catch (Throwable $exception) {
                    // Without the search text, which may be a name
                    $this->logger->error('Search: the group "' . $name . '" failed.', ['exception' => $exception::class, 'code' => $exception->getCode()]);
                }
            }
            $groups[] = [
                'name' => $name,
                'plugin' => DashboardRegistry::plugin($provider),
                'failed' => $items === null,
                'items' => \array_slice($items ?? [], 0, self::MAX_HITS),
            ];
        }

        return $groups;
    }

    /**
     * @return array<string, SearchProvider> by name
     */
    public function providers(): array
    {
        if ($this->providers !== null) {
            return $this->providers;
        }
        $providers = [];
        foreach ($this->services as $service) {
            try {
                $name = $service->name();
                if (preg_match(DashboardRegistry::NAME, $name) !== 1 || isset($providers[$name])) {
                    throw new LogicException(sprintf('The name "%s" is not valid or used already.', $name));
                }
                RegisteredRights::validate($service::class, $service->rights(), false);
                $providers[$name] = $service;
            } catch (Throwable $exception) {
                $this->logger->error('Search: ' . $service::class . ' is left out. ' . $exception->getMessage(), ['plugin' => ServiceClasses::pluginOf($service::class), 'exception' => $exception]);
            }
        }

        return $this->providers = $providers;
    }
}
