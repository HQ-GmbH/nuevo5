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

namespace Nuevo5\Components\Acl;

use Shopware\Components\Api\Resource;

/**
 * Rights for the resources of the REST API that have no ACL resource of the same name: those of the module in the
 * backend that edits the same records. As in the backend, catalog and base data that many modules offer for selection
 * can be read by every user, see EntityAccess.
 *
 * @phpstan-type Rights list<array{0: string, 1: string}>
 */
final class ApiRights
{
    private const RIGHTS = [
        Resource\Address::class => [
            'read' => [['customer', 'read'], ['customer', 'detail']],
            'create' => [['customer', 'update']],
            'update' => [['customer', 'update']],
            'delete' => [['customer', 'update']],
        ],
        Resource\Article::class => [
            'create' => [['article', 'create'], ['article', 'save']],
            'update' => [['article', 'update'], ['article', 'save']],
        ],
        Resource\Cache::class => [
            'read' => [['performance', 'read']],
            'delete' => [['performance', 'clear']],
        ],
        Resource\Country::class => self::CONFIG,
        Resource\CustomerGroup::class => self::CONFIG,
        Resource\Manufacturer::class => [
            'read' => [],
            'create' => [['supplier', 'create']],
            'update' => [['supplier', 'update']],
            'delete' => [['supplier', 'delete']],
        ],
        Resource\Media::class => [
            'read' => [],
            'create' => [['mediamanager', 'create'], ['mediamanager', 'upload']],
            'update' => [['mediamanager', 'update']],
            'delete' => [['mediamanager', 'delete']],
        ],
        Resource\PaymentMethods::class => [
            'read' => [],
            'create' => [['payment', 'create']],
            'update' => [['payment', 'update']],
            'delete' => [['payment', 'delete']],
        ],
        Resource\PropertyGroup::class => [
            'read' => [],
            'create' => [['property', 'create']],
            'update' => [['property', 'update']],
            'delete' => [['property', 'delete']],
        ],
        Resource\Shop::class => self::CONFIG,
        Resource\Variant::class => [
            'read' => [['article', 'read']],
            'create' => [['article', 'create'], ['article', 'save']],
            'update' => [['article', 'update'], ['article', 'save']],
            'delete' => [['article', 'delete']],
        ],
    ];

    private const CONFIG = [
        'read' => [],
        'create' => [['config', 'create']],
        'update' => [['config', 'update']],
        'delete' => [['config', 'delete']],
    ];

    /**
     * One of these rights is enough.
     *
     * @return Rights|null null: the resource has no rights of its own here, empty list: everybody may do it
     */
    public static function of(Resource\Resource $resource, string $privilege): ?array
    {
        foreach (self::RIGHTS as $class => $rights) {
            if ($resource instanceof $class) {
                return $rights[strtolower($privilege)] ?? null;
            }
        }

        return null;
    }
}
