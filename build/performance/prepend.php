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

// auto_prepend_file of a test shop: writes the peak memory of requests of measure.py to NUEVO5_MEASURE_LOG.
// Also runs in Shopware 5.7.20 with PHP 7.4, therefore without newer syntax.
if (isset($_SERVER['HTTP_X_MEASURE_ID']) && getenv('NUEVO5_MEASURE_LOG')) {
    register_shutdown_function(static function () {
        // Registered during the shutdown, so that it runs after the functions of the shop.
        register_shutdown_function(static function () {
            file_put_contents(getenv('NUEVO5_MEASURE_LOG'), json_encode([
                'id' => (string) $_SERVER['HTTP_X_MEASURE_ID'],
                'peak' => memory_get_peak_usage(),
                'files' => count(get_included_files()),
            ]) . "\n", FILE_APPEND);
        });
    });
}
