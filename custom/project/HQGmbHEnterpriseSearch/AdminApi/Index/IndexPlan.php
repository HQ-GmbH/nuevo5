<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\AdminApi\Index;

use HQGmbHEnterpriseSearch\Components\CheckElasticsearch;
use Nuevo5\AdminApi\Http\ProblemException;

/**
 * Rebuilding the search index in steps, like "bin/console sw:es:index:populate": one step is one index type of one
 * shop (ShopIndexer::index() with that type), so a single request stays short and the new backend can show progress.
 * The same pattern as the step-wise endpoints of the core (e.g. POST /v1/customer-streams/search-index).
 *
 * Every step creates a new index for its type and switches the alias, exactly as the console command does for each
 * type. Afterwards POST …/index/cleanup removes the old indices (sw:es:index:cleanup).
 */
final class IndexPlan
{
    /**
     * @param array<int, string> $shops shop names by id
     *
     * @return list<array{shopId: int, shop: string, index: string}>
     */
    public static function steps(array $shops): array
    {
        ksort($shops);
        $steps = [];
        foreach ($shops as $id => $name) {
            foreach (CheckElasticsearch::CHECK_INDICES as $index) {
                $steps[] = ['shopId' => (int) $id, 'shop' => $name, 'index' => $index];
            }
        }

        return $steps;
    }

    /**
     * Shop id and index type of a step from the request body.
     *
     * @param array<mixed>       $body
     * @param array<int, string> $shops shop names by id
     *
     * @return array{shopId: int, index: string}
     */
    public static function step(array $body, array $shops): array
    {
        $errors = [];
        $shopId = $body['shopId'] ?? null;
        if (!\is_int($shopId)) {
            $errors[] = ['field' => 'shopId', 'code' => $shopId === null ? 'required' : 'type'];
        } elseif (!isset($shops[$shopId])) {
            $errors[] = ['field' => 'shopId', 'code' => 'option'];
        }
        $index = $body['index'] ?? null;
        if (!\is_string($index)) {
            $errors[] = ['field' => 'index', 'code' => $index === null ? 'required' : 'type'];
        } elseif (!\in_array($index, CheckElasticsearch::CHECK_INDICES, true)) {
            $errors[] = ['field' => 'index', 'code' => 'option'];
        }
        foreach (array_keys($body) as $key) {
            if (!\in_array($key, ['shopId', 'index'], true)) {
                $errors[] = ['field' => (string) $key, 'code' => 'unknown'];
            }
        }
        if ($errors !== [] || !\is_int($shopId) || !\is_string($index)) {
            throw ProblemException::invalidFields($errors);
        }

        return ['shopId' => $shopId, 'index' => $index];
    }
}
