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

namespace Nuevo5\AdminApi\UserSettings;

/**
 * Settings of the frame and of the shared list of the new backend, and of the modules that kept them in the browser.
 */
final class BackendUserSettings implements UserSettingProviderInterface
{
    private const COLUMN = ['type' => 'string', 'maxLength' => 100, 'pattern' => '/^[\w.-]+$/D'];

    /**
     * Columns of plugins of one list, also of plugins that are switched off at the moment
     */
    private const MAX_EXTRA = 50;

    /**
     * A list is named by its resource, e.g. "/customers"; ids in it are replaced by "0"
     */
    private const LIST_PATTERN = '~^(?:/[A-Za-z0-9_-]{1,60}){1,6}$~D';

    public function getUserSettings(): array
    {
        $columns = static fn (int $max): array => ['type' => 'array', 'maxItems' => $max, 'uniqueItems' => true, 'items' => self::COLUMN];

        return [
            new UserSetting('nuevo5.shell', [
                'type' => 'object',
                'properties' => [
                    'theme' => ['type' => 'string', 'enum' => ['system', 'light', 'dark']],
                    'menuHints' => ['type' => 'boolean'],
                    // Keys of menu entries (admin-app/src/navigation.ts) or "view:<list>:<id>"
                    'favorites' => ['type' => 'array', 'maxItems' => 20, 'uniqueItems' => true, 'items' => ['type' => 'string', 'maxLength' => 200, 'pattern' => '~^[\w:/.-]+$~D']],
                ],
            ], [
                'theme' => 'system',
                'menuHints' => true,
                'favorites' => ['orders', 'article-new', 'vouchers', 'snippets'],
            ]),
            new UserSetting('nuevo5.lists', [
                'type' => 'object',
                'properties' => [
                    'hidden' => ['type' => 'object', 'maxProperties' => 200, 'keyPattern' => self::LIST_PATTERN, 'additionalProperties' => $columns(100)],
                    // Columns of plugins that were switched on
                    'extra' => ['type' => 'object', 'maxProperties' => 200, 'keyPattern' => self::LIST_PATTERN, 'additionalProperties' => $columns(self::MAX_EXTRA)],
                ],
            ], ['hidden' => [], 'extra' => []], 32768),
            new UserSetting('nuevo5.views', [
                'type' => 'object',
                'properties' => [
                    'lists' => [
                        'type' => 'object',
                        'maxProperties' => 100,
                        'keyPattern' => self::LIST_PATTERN,
                        'additionalProperties' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'required' => ['id', 'name', 'path', 'query'],
                                'properties' => [
                                    'id' => ['type' => 'string', 'maxLength' => 20, 'pattern' => '/^[a-z0-9]+$/D'],
                                    'name' => ['type' => 'string', 'maxLength' => 60, 'pattern' => '/\S/u'],
                                    // Page of the list below the address of the backend
                                    'path' => ['type' => 'string', 'maxLength' => 200, 'pattern' => '~^/[\w/-]*$~D'],
                                    'query' => [
                                        'type' => 'object',
                                        'maxProperties' => 40,
                                        'keyPattern' => '/^[\w.\[\]-]{1,120}$/D',
                                        'additionalProperties' => ['type' => 'string', 'maxLength' => 500],
                                    ],
                                    'hidden' => $columns(100),
                                    'extra' => $columns(self::MAX_EXTRA),
                                ],
                            ],
                        ],
                    ],
                ],
            ], ['lists' => []], 65536),
            new UserSetting('nuevo5.articles', [
                'type' => 'object',
                'properties' => ['columns' => $columns(50), 'attributeColumns' => $columns(30)],
            ], ['columns' => [], 'attributeColumns' => []]),
            new UserSetting('nuevo5.snippets', [
                'type' => 'object',
                'properties' => [
                    'set' => ['type' => 'string', 'maxLength' => 30, 'pattern' => '/^(?:\d+-\d+)?$/D'],
                    'technical' => ['type' => 'boolean'],
                ],
            ], ['set' => '', 'technical' => false], 1024),
            new UserSetting('nuevo5.media', [
                'type' => 'object',
                'properties' => [
                    'view' => ['type' => 'string', 'enum' => ['grid', 'table']],
                    'limit' => ['type' => 'integer', 'enum' => [24, 48, 96]],
                ],
            ], ['view' => 'grid', 'limit' => 48], 1024),
        ];
    }
}
