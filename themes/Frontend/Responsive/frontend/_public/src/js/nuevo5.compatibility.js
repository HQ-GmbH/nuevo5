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

/**
 * Names of old helpers that plugins may still call. The helpers themselves are gone, every browser that runs the theme
 * brings the functions: <picture> and srcset (picturefill), CustomEvent, Symbol. See docs/handbuch/plugin-anpassen.md.
 */
(function (window) {
    'use strict';

    // As picturefill 3 did in browsers with <picture>: nothing. Scripts that replace the function are still called.
    window.picturefill = window.picturefill || function () {};
    window.picturefillCFG = window.picturefillCFG || [];
})(window);
