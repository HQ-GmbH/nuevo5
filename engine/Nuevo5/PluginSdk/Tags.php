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

namespace Nuevo5\PluginSdk;

/**
 * Service tags of the plugin SDK. Plugins write them into their services.xml. A plugin whose SDK version does not fit
 * loses the services with these tags, see {@see Internal\OutdatedPluginPass}.
 */
final class Tags
{
    public const CONTROLLER = 'nuevo5.admin_api.controller';
    public const DASHBOARD_TILE = 'nuevo5.admin_api.dashboard_tile';
    public const DASHBOARD_TASK = 'nuevo5.admin_api.dashboard_task';
    public const REPORT = 'nuevo5.admin_api.report';
    public const SEARCH_PROVIDER = 'nuevo5.admin_api.search_provider';
    public const USAGE_PROVIDER = 'nuevo5.admin_api.usage_provider';
    public const ENTITY_TYPE = 'nuevo5.admin_api.entity_type';
    public const ENTITY_TYPE_PROVIDER = 'nuevo5.admin_api.entity_type_provider';
    public const TRANSLATION_TYPE = 'nuevo5.admin_api.translation_type';
    public const TRANSLATION_TYPE_PROVIDER = 'nuevo5.admin_api.translation_type_provider';
    public const EMOTION_ELEMENT = 'nuevo5.admin_api.emotion_element';
    public const BACKGROUND_RUN_HANDLER = 'nuevo5.background_run_handler';
    public const LIST_COLUMN = 'nuevo5.plugin_sdk.list_column';
    public const CHANGE_LISTENER = 'nuevo5.plugin_sdk.change_listener';
    public const SYSTEM_CHECK = 'nuevo5.plugin_sdk.system_check';
    public const SECRET_STORE = 'nuevo5.plugin_sdk.secret_store';

    public const ALL = [
        self::CONTROLLER,
        self::DASHBOARD_TILE,
        self::DASHBOARD_TASK,
        self::REPORT,
        self::SEARCH_PROVIDER,
        self::USAGE_PROVIDER,
        self::ENTITY_TYPE,
        self::ENTITY_TYPE_PROVIDER,
        self::TRANSLATION_TYPE,
        self::TRANSLATION_TYPE_PROVIDER,
        self::EMOTION_ELEMENT,
        self::BACKGROUND_RUN_HANDLER,
        self::LIST_COLUMN,
        self::CHANGE_LISTENER,
        self::SYSTEM_CHECK,
        self::SECRET_STORE,
    ];
}
