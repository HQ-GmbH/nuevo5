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

// Pages of the new backend for backend-axe.mjs, read from the declarations of the modules
// (admin-app/src/features/<module>/module.ts). Node.js 24 runs these files without a build: they only import types.
import { existsSync, readdirSync } from 'node:fs';
import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';

const adminApp = fileURLToPath(new URL('../../admin-app/', import.meta.url));

/**
 * All pages of all modules. "address" is null if the path needs a parameter, e.g. the id of a record.
 *
 * @returns {Promise<Array<{ module: string, name: string, path: string, address: string | null }>>}
 */
export async function modulePages(features = `${adminApp}src/features/`) {
    const pages = [];
    for (const module of readdirSync(features).sort()) {
        const file = `${features}${module}/module.ts`;
        if (existsSync(file)) {
            const { default: declaration } = await import(pathToFileURL(file).href);
            for (const { name, path } of declaration.routes) {
                pages.push({ module, name, path, address: fixedAddress({ name, path }) });
            }
        }
    }
    if (pages.length === 0) {
        throw new Error(`No pages in ${features}`);
    }
    return pages;
}

/** The router of the backend decides which page belongs to an address ("/articles/new" is not "/articles/:id"). */
export function pageMatcher(pages) {
    const router = createRouter(pages);
    return (address) => router.resolve(address).name;
}

/** Address for a path without a record: an id or a name that does not exist; null if the parameter allows neither. */
export function placeholderAddress(path) {
    const address = path.replaceAll(/:\w+\(((?:\[[^\]]*\]|[^()[\]])+)\)/g, (parameter, pattern) => ['999999999', 'nuevo5-not-there'].find((value) => new RegExp(`^(?:${pattern})$`).test(value)) ?? parameter);
    return address.includes(':') ? null : address;
}

function fixedAddress(page) {
    try {
        return createRouter([page]).resolve({ name: page.name }).path;
    } catch {
        // Missing required parameter
        return null;
    }
}

function createRouter(pages) {
    const { createMemoryHistory, createRouter: create } = createRequire(`${adminApp}package.json`)('vue-router');
    const routes = pages.map(({ name, path }) => ({ name, path, component: {} }));
    return create({ history: createMemoryHistory(), routes: [...routes, { path: '/:rest(.*)*', component: {} }] });
}
