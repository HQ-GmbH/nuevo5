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

// Checks the licences of all npm packages in tests/accessibility/package-lock.json against
// .github/license-policy.json. The packages are development tools of the CI and are not shipped,
// but the same policy applies so that no incompatible licence enters the repository's tooling.
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const policy = JSON.parse(readFileSync(join(here, '../../.github/license-policy.json'), 'utf8'));
const lock = JSON.parse(readFileSync(join(here, 'package-lock.json'), 'utf8'));
const allowed = new Set(policy.allowed);

const rows = [];
let failed = 0;
for (const [path, pkg] of Object.entries(lock.packages ?? {})) {
    if (path === '') {
        continue;
    }
    const name = path.replace(/^.*node_modules\//, '');
    const license = typeof pkg.license === 'string' ? pkg.license : '';
    // SPDX expressions with OR: one allowed licence is enough (as for Composer packages).
    const options = license.replace(/[()]/g, '').split(/\s+OR\s+/).map((part) => part.trim());
    const ok = options.some((option) => allowed.has(option));
    if (!ok) {
        failed++;
    }
    rows.push(`${ok ? 'ok  ' : 'FAIL'} ${name}@${pkg.version} (${license || 'no licence'})`);
}

console.log(rows.join('\n'));
if (failed > 0) {
    console.error(`${failed} package(s) with a licence outside .github/license-policy.json`);
    process.exit(1);
}
console.log(`${rows.length} package(s) checked, all licences allowed.`);
