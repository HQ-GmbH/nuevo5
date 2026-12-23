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

// Smoke test of the new backend (docs/backend/README.md, "So testet ein Modul"): opens every page of every module in
// a headless Chrome (playwright-core, as storefront-axe.mjs), signed in as the administrator of the demo data.
//
// The pages come from admin-app/src/features/<module>/module.ts, a new module needs no entry here. A page with an id in
// its address ("/customers/:id") is opened through a link found on the other pages, those with an id included; without
// such a link (no record in the demo data) with an id that does not exist, so that at least the "not found" state is
// checked.
//
// A page fails if
//   - it cannot be opened, redirects elsewhere or has no visible h1,
//   - JavaScript throws, writes an error to the console or the Content-Security-Policy blocks something,
//   - an answer of the server is an error; except 404 for the id that does not exist and for functions that are off in
//     a new installation (switchedOff below), there the page must explain it,
//   - a Vuetify component is not registered (element <v-…> in the page),
//   - axe-core (WCAG 2.0/2.1 A and AA) finds a violation with an impact listed in A11Y_FAIL_ON.
//
// Environment (set by .github/scripts/accessibility-backend.sh):
//   A11Y_BASE_URL          base URL of the shop, e.g. http://localhost:8000
//   A11Y_ADMIN_USER        administrator of the demo data (test value)
//   A11Y_ADMIN_PASSWORD    its password (test value)
//   A11Y_REPORT_DIR        output directory (default: ./report)
//   A11Y_FAIL_ON           comma separated impacts that fail the run (default: critical,serious)
//   A11Y_CHROME_CHANNEL    Playwright browser channel (default: chrome)
import { appendFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import * as axePlaywright from '@axe-core/playwright';
import { chromium } from 'playwright-core';
import { modulePages, pageMatcher, placeholderAddress } from './backend-pages.mjs';

const AxeBuilder = axePlaywright.AxeBuilder ?? axePlaywright.default?.AxeBuilder ?? axePlaywright.default?.default ?? axePlaywright.default;

const env = (name, fallback = '') => process.env[name] ?? fallback;
const base = env('A11Y_BASE_URL', 'http://localhost:8000').replace(/\/$/, '');
// Default path of the new backend (config.php: admin.path)
const admin = `${base}/admin`;
const reportDir = env('A11Y_REPORT_DIR', 'report');
const failOn = env('A11Y_FAIL_ON', 'critical,serious').split(',').map((s) => s.trim()).filter(Boolean);
const impacts = ['critical', 'serious', 'moderate', 'minor'];
const tags = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];

// Endpoints that answer 404 until the shop owner switches the function on: plugins that are not installed, and the
// migration tool for plugins (config.php)
const switchedOff = /^404 [A-Z]+ [^ ]*\/v1\/(plugins\/[a-z0-9-]+|plugin-migration)\//;

/** @type {Array<{ module: string, name: string, address: string, note: string, seconds: number, violations: object[], errors: string[] }>} */
const results = [];
/** Addresses of the backend linked on the pages, without the admin path */
const links = new Set();

/** Collects the errors of the page that is open; reset by check() */
let current = { errors: [], missing: [] };

function watch(page) {
    page.on('pageerror', (error) => current.errors.push(`JavaScript: ${error.message.split('\n')[0]}`));
    page.on('console', (message) => {
        // Failed requests are reported below with their address
        if (message.type() === 'error' && !message.text().startsWith('Failed to load resource')) {
            current.errors.push(`console: ${message.text().split('\n')[0]}`);
        }
    });
    // No answer at all (blocked, connection closed); aborted requests are those of a page that was left
    page.on('requestfailed', (request) => {
        const reason = request.failure()?.errorText ?? 'failed';
        if (reason !== 'net::ERR_ABORTED') {
            current.errors.push(`${reason} ${request.method()} ${request.url().replace(base, '')}`);
        }
    });
    page.on('response', (response) => {
        const line = `${response.status()} ${response.request().method()} ${response.url().replace(base, '')}`;
        // The pictures of the demo data are not part of the repository, only their entries in the database
        if (response.status() === 404 && response.url().startsWith(`${base}/media/image/`)) {
            return;
        }
        if (response.status() === 404) {
            current.missing.push(line);
        } else if (response.status() >= 400) {
            current.errors.push(line);
        }
    });
}

async function settle(page) {
    await page.waitForLoadState('networkidle', { timeout: 10000 }).catch(() => {});
    await page.locator('h1').first().waitFor({ state: 'visible' }).catch(() => {
        throw new Error('no visible h1');
    });
    // Loading bars and buttons (not bars that show a value), then the transitions of Vuetify (contrast checks need the
    // final colours)
    await page.waitForFunction(
        () => document.querySelector('.v-progress-linear--active .v-progress-linear__indeterminate, .v-progress-circular--indeterminate, .v-skeleton-loader') === null,
        null,
        { timeout: 15000 },
    ).catch(() => {
        throw new Error('still loading after 15 s');
    });
    await page.waitForTimeout(300);
}

/**
 * @param {{ module: string, name: string }} entry
 * @param {{ note?: string, mayBeMissing?: boolean, signedOut?: boolean, open?: () => Promise<void> }} options
 */
async function check(page, entry, address, { note = '', mayBeMissing = false, signedOut = false, open } = {}) {
    current = { errors: [], missing: [] };
    const started = Date.now();
    const result = { ...entry, address, note, seconds: 0, violations: [], errors: [] };
    try {
        await (open ?? (() => page.goto(`${admin}${address}`)))();
        await settle(page);
        const at = page.url().split(/[?#]/)[0];
        if (at !== `${admin}${address}`) {
            current.errors.push(`redirected to ${at.replace(base, '')}`);
        }
        const unknown = await page.evaluate(() => [...new Set([...document.querySelectorAll('body *')].map((element) => element.localName).filter((name) => name.startsWith('v-')))]);
        if (unknown.length > 0) {
            current.errors.push(`Vuetify components not registered: ${unknown.join(', ')}`);
        }
        // Accepted answers 404 (see above) must be explained to the user, an empty page is a mistake
        if (current.missing.length > 0 && !(await page.locator('main').locator('[role="alert"], [role="status"]').evaluateAll((notices) => notices.some((notice) => notice.checkVisibility() && notice.textContent.trim() !== '')))) {
            current.errors.push(`no message on the page for ${current.missing[0]}`);
        }
        for (const href of await page.locator('a[href]').evaluateAll((anchors) => anchors.map((anchor) => anchor.href))) {
            if (href.startsWith(`${admin}/`)) {
                links.add(href.split(/[?#]/)[0].slice(admin.length));
            }
        }
        const { violations } = await new AxeBuilder({ page }).withTags(tags).analyze();
        result.violations = violations.map((violation) => ({
            id: violation.id,
            impact: violation.impact ?? 'minor',
            help: violation.help,
            nodes: violation.nodes.map((node) => ({ target: node.target.join(' '), html: node.html.slice(0, 300), summary: node.failureSummary ?? '' })),
        }));
        // axe-core is also loaded into the sandboxed frames of the previews, which the browser reports. Only a preview
        // that contains a script itself is a mistake.
        if (!(await page.locator('iframe[srcdoc]').evaluateAll((frames) => frames.some((frame) => /<script|javascript:|\son[a-z]+\s*=/i.test(frame.srcdoc))))) {
            current.errors = current.errors.filter((line) => !line.startsWith("console: Blocked script execution in 'about:srcdoc'"));
        }
    } catch (error) {
        current.errors.push(error instanceof Error ? error.message.split('\n')[0] : String(error));
    }
    const missing = current.missing.filter((line) => !switchedOff.test(line));
    // Before the sign-in the page asks once whether there is a session
    const errors = current.errors.filter((line) => !(signedOut && /^401 GET [^ ]*\/v1\/me$/.test(line)));
    result.errors = [...new Set(mayBeMissing ? errors : [...errors, ...missing])];
    if (missing.length < current.missing.length) {
        result.note = 'Funktion nicht eingeschaltet, nur der Hinweis dazu geprüft';
    }
    result.seconds = (Date.now() - started) / 1000;
    results.push(result);

    const failed = isFailed(result);
    console.log(`${failed ? 'FAIL' : 'ok  '} ${result.name} (${address}, ${result.seconds.toFixed(1)} s): ${impacts.map((impact) => `${impact}=${countOf(result, impact)}`).join(' ')}${result.note ? ` – ${result.note}` : ''}`);
    if (failed) {
        // Screenshot for the diagnosis, part of the report artifact
        mkdirSync(reportDir, { recursive: true });
        await page.screenshot({ path: join(reportDir, `failed-${result.name}.png`), fullPage: true }).catch(() => {});
    }
}

function countOf(result, impact) {
    return result.violations.filter((violation) => violation.impact === impact).length;
}

function isFailed(result) {
    return result.errors.length > 0 || result.violations.some((violation) => failOn.includes(violation.impact));
}

async function run(browser) {
    const context = await browser.newContext({ locale: 'de-DE', viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    page.setDefaultTimeout(20000);
    watch(page);
    const shell = (name) => ({ module: 'shell', name });

    await check(page, shell('login'), '/login', { signedOut: true });
    await check(page, shell('home'), '/', {
        open: async () => {
            await page.locator('input[autocomplete="username"]').fill(env('A11Y_ADMIN_USER'));
            await page.locator('input[autocomplete="current-password"]').fill(env('A11Y_ADMIN_PASSWORD'));
            await page.keyboard.press('Enter');
            await page.waitForURL(`${admin}/`);
            await page.locator('#main-menu').waitFor({ state: 'visible' });
        },
    });
    if (page.url() !== `${admin}/`) {
        throw new Error('Sign-in failed, the pages of the modules were not checked');
    }

    const pages = await modulePages();
    const nameOf = pageMatcher(pages);
    // Fixed addresses first: their links lead to the pages with an id
    const waiting = pages.filter((entry) => entry.address === null);
    for (const entry of pages) {
        if (entry.address !== null) {
            await check(page, entry, entry.address);
        }
    }
    while (waiting.length > 0) {
        // A page with an id may only be linked on another one, so those without a link wait until the others are checked
        const linkedAt = (entry) => [...links].find((address) => nameOf(address) === entry.name);
        const [entry] = waiting.splice(Math.max(0, waiting.findIndex((candidate) => linkedAt(candidate) !== undefined)), 1);
        const linked = linkedAt(entry);
        const address = linked ?? placeholderAddress(entry.path);
        if (address === null) {
            results.push({ ...entry, address: entry.path, note: '', seconds: 0, violations: [], errors: ['no page links to a record, and the parameter is not a number'] });
            console.log(`FAIL ${entry.name}: ${results.at(-1).errors[0]}`);
            continue;
        }
        await check(page, entry, address, { mayBeMissing: linked === undefined, note: linked === undefined ? 'kein Datensatz verlinkt, nur „nicht gefunden“ geprüft' : '' });
    }
    await context.close();
}

function writeReport() {
    mkdirSync(reportDir, { recursive: true });
    writeFileSync(join(reportDir, 'report.json'), JSON.stringify({ base, tags, failOn, results }, null, 2));

    const cell = (text) => String(text).replace(/\|/g, '/').replace(/</g, '&lt;');
    const lines = [
        '## Neues Backend: alle Modulseiten (Browser und axe-core, WCAG 2.1 A/AA)',
        '',
        `Fehlschlag bei Fehlern der Seite und Befunden der Schwere ${failOn.join(', ')}; die übrigen Befunde sind Bericht.`,
        'Geprüft wird jede Seite nach dem Laden, nicht ihre Dialoge, Reiter und Eingaben.',
        '',
        '| Modul | Seite | Adresse | critical | serious | moderate | minor | Fehler, Hinweis |',
        '|---|---|---|---|---|---|---|---|',
        ...results.map((result) => `| ${result.module} | ${result.name} | \`${cell(result.address)}\` | ${impacts.map((impact) => countOf(result, impact)).join(' | ')} | ${cell([...result.errors.map((error) => `**${error}**`), result.note].filter(Boolean).join('; '))} |`),
        '',
        `${results.length} Seiten in ${Math.round(results.reduce((sum, result) => sum + result.seconds, 0))} s.`,
    ];
    // Grouped by rule, as violations of the common layout and of common components appear on many pages
    const findings = new Map();
    for (const result of results) {
        for (const violation of result.violations) {
            const finding = findings.get(violation.id) ?? { violation, names: [], targets: new Set() };
            finding.names.push(result.name);
            violation.nodes.forEach((node) => finding.targets.add(node.target.replace(/`/g, "'")));
            findings.set(violation.id, finding);
        }
    }
    if (findings.size > 0) {
        lines.push('', '### Befunde', '', 'Alle Elemente mit Erklärung stehen in `report.json`.', '');
        for (const { violation, names, targets } of [...findings.values()].sort((a, b) => impacts.indexOf(a.violation.impact) - impacts.indexOf(b.violation.impact))) {
            lines.push(`- **${violation.impact}** \`${violation.id}\`: ${violation.help} – ${names.length > 5 ? `${names.length} Seiten` : names.join(', ')}`);
            for (const target of [...targets].slice(0, 5)) {
                lines.push(`  - \`${target}\``);
            }
            if (targets.size > 5) {
                lines.push(`  - und ${targets.size - 5} weitere`);
            }
        }
    }
    const markdown = `${lines.join('\n')}\n`;
    writeFileSync(join(reportDir, 'report.md'), markdown);
    if (process.env.GITHUB_STEP_SUMMARY) {
        appendFileSync(process.env.GITHUB_STEP_SUMMARY, markdown);
    }
}

const browser = await chromium.launch({ channel: env('A11Y_CHROME_CHANNEL', 'chrome'), headless: true });
try {
    await run(browser);
} finally {
    await browser.close();
    writeReport();
}

const failed = results.filter(isFailed);
for (const result of failed) {
    for (const error of result.errors) {
        console.log(`::error::${result.name} (${result.address}): ${error}`);
    }
    for (const violation of result.violations.filter((entry) => failOn.includes(entry.impact))) {
        console.log(`::error::${result.name} (${result.address}): ${violation.impact} ${violation.id} – ${violation.help} (${violation.nodes.length} element(s), first: ${violation.nodes[0]?.target ?? '-'})`);
    }
}
console.log(`${results.length} pages, ${failed.length} failed.`);
if (failed.length > 0) {
    process.exit(1);
}
