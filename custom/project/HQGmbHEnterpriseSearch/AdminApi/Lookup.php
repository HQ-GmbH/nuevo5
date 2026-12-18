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

namespace HQGmbHEnterpriseSearch\AdminApi;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Shops, shopping worlds and product streams for the selections of the forms, and checks of references.
 */
final class Lookup
{
    /**
     * @var array<int, string>|null
     */
    private ?array $shops = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * All shops (main and sub shops; language shops have their own search index as well), names by id.
     *
     * @return array<int, string>
     */
    public function shops(): array
    {
        if ($this->shops === null) {
            $this->shops = [];
            foreach ($this->connection->fetchAllAssociative('SELECT id, name FROM s_core_shops ORDER BY `default` DESC, position, id') as $row) {
                $this->shops[(int) $row['id']] = (string) $row['name'];
            }
        }

        return $this->shops;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function shopList(): array
    {
        $list = [];
        foreach ($this->shops() as $id => $name) {
            $list[] = ['id' => $id, 'name' => $name];
        }

        return $list;
    }

    /**
     * Shop from "?shopId=" (default: the first shop, i.e. the default shop); 400 if malformed, 404 if unknown.
     */
    public function shopFromQuery(Request $request): int
    {
        $value = $request->query->get('shopId');
        $shops = $this->shops();
        if ($value === null || $value === '') {
            $first = array_key_first($shops);
            if ($first === null) {
                throw ProblemException::notFound('There is no shop.');
            }

            return $first;
        }
        if (!\is_string($value) || preg_match('/^[1-9][0-9]{0,9}$/', $value) !== 1) {
            throw ProblemException::badRequest('"shopId" must be a positive whole number.');
        }
        if (!isset($shops[(int) $value])) {
            throw ProblemException::notFound('Unknown shop.');
        }

        return (int) $value;
    }

    /**
     * @return Closure(string, int): bool ("shop" | "emotion" | "productStream", id)
     */
    public function existsCheck(): Closure
    {
        return function (string $type, int $id): bool {
            return match ($type) {
                'shop' => isset($this->shops()[$id]),
                'emotion' => $this->connection->fetchOne('SELECT 1 FROM s_emotion WHERE id = :id', ['id' => $id]) !== false,
                'productStream' => $this->connection->fetchOne('SELECT 1 FROM s_product_streams WHERE id = :id', ['id' => $id]) !== false,
                default => false,
            };
        };
    }

    /**
     * Shopping worlds for the search page (as the Ext JS module: all of them), at most 1000.
     *
     * @return list<array{id: int, name: string, active: bool}>
     */
    public function emotions(): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'active' => (int) $row['active'] === 1],
            $this->connection->fetchAllAssociative('SELECT id, name, active FROM s_emotion ORDER BY name, id LIMIT 1000')
        );
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function productStreams(): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
            $this->connection->fetchAllAssociative('SELECT id, name FROM s_product_streams ORDER BY name, id LIMIT 1000')
        );
    }
}
