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

// Automated WCAG 2.1 A/AA test of the storefront (docs/ROADMAP.md, R5 "Automatischer Test der Storefront").
//
// Opens the pages of the reference test shop in a headless Chrome (playwright-core, no browser download: the
// Chrome of the CI runner is used), runs axe-core with the WCAG 2.0/2.1 A and AA rules and writes a report
// (report.json, report.md) to A11Y_REPORT_DIR. Exits with 1 if a violation has an impact listed in
// A11Y_FAIL_ON (default "critical") or if a page cannot be checked.
//
// Environment (set by .github/scripts/accessibility-storefront.sh):
//   A11Y_BASE_URL          base URL of the shop, e.g. http://localhost:8000
//   A11Y_CATEGORY_ID       category with products (listing with filter)
//   A11Y_VARIANT_ID        article with variants (s_articles.id)
//   A11Y_CART_ID           article that can be put into the cart (s_articles.id)
//   A11Y_FORM_ID           id of the contact form (s_cms_support)
//   A11Y_STATEMENT_ID      id of the shop page "Erklärung zur Barrierefreiheit" (s_cms_static)
//   A11Y_SEARCH            search term
//   A11Y_CUSTOMER_EMAIL    demo customer of the demo data (test value, no real data)
//   A11Y_CUSTOMER_PASSWORD password of the demo customer (test value of the demo data)
//   A11Y_REPORT_DIR        output directory (default: ./report)
//   A11Y_FAIL_ON           comma separated impacts that fail the run (default: critical)
//   A11Y_CHROME_CHANNEL    Playwright browser channel (default: chrome)
import { mkdirSync, writeFileSync, appendFileSync } from 'node:fs';
import { join } from 'node:path';
import { chromium } from 'playwright-core';
import * as axePlaywright from '@axe-core/playwright';

const AxeBuilder = axePlaywright.AxeBuilder ?? axePlaywright.default?.AxeBuilder ?? axePlaywright.default?.default ?? axePlaywright.default;

const env = (name, fallback = '') => process.env[name] ?? fallback;
const base = env('A11Y_BASE_URL', 'http://localhost:8000').replace(/\/$/, '');
const reportDir = env('A11Y_REPORT_DIR', 'report');
const failOn = env('A11Y_FAIL_ON', 'critical').split(',').map((s) => s.trim()).filter(Boolean);
const impacts = ['critical', 'serious', 'moderate', 'minor'];
// WCAG 2.0 and 2.1, levels A and AA: the level of EN 301 549 V3.2.1, chapter 9 (web content).
const tags = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];

const pages = [];
const problems = [];

function url(path) {
    return `${base}${path}`;
}

async function settle(page) {
    // The storefront loads its JavaScript at the end of the page; give the jQuery plugins time to start.
    await page.waitForLoadState('load');
    await page.waitForLoadState('networkidle', { timeout: 10000 }).catch(() => {});
}

async function scan(page, key, label, note = '') {
    await settle(page);
    const result = await new AxeBuilder({ page }).withTags(tags).analyze();
    const violations = result.violations.map((v) => ({
        id: v.id,
        impact: v.impact ?? 'minor',
        help: v.help,
        helpUrl: v.helpUrl,
        tags: v.tags.filter((t) => /^wcag\d/.test(t)),
        nodes: v.nodes.map((n) => ({
            target: n.target.join(' '),
            html: n.html.length > 300 ? `${n.html.slice(0, 300)}…` : n.html,
            summary: n.failureSummary ?? '',
        })),
    }));
    pages.push({ key, label, note, url: page.url().replace(base, ''), violations, incomplete: result.incomplete.length });
    const counts = impacts.map((i) => `${i}=${violations.filter((v) => v.impact === i).length}`).join(' ');
    console.log(`${label} (${page.url().replace(base, '')}): ${violations.length} rule(s) violated, ${counts}`);
}

async function step(page, key, label, fn) {
    try {
        await fn();
    } catch (error) {
        const message = error instanceof Error ? error.message.split('\n')[0] : String(error);
        const at = page.url().replace(base, '');
        problems.push({ key, label, message: `${message} (at ${at})` });
        console.log(`::error::${label}: not checked (${message}, at ${at})`);
        // Screenshot for the diagnosis, part of the report artifact.
        mkdirSync(reportDir, { recursive: true });
        await page.screenshot({ path: join(reportDir, `failed-${key}.png`), fullPage: true }).catch(() => {});
    }
}

async function guestFlow(browser) {
    const context = await browser.newContext({ locale: 'de-DE', viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    page.setDefaultTimeout(30000);

    await step(page, 'home', 'Startseite', async () => {
        await page.goto(url('/'));
        await settle(page);
        // Guard: the scan is only meaningful with the compiled theme (contrast, visibility, off-canvas).
        const styled = await page.evaluate(() => [...document.styleSheets].some((sheet) => {
            try {
                return sheet.cssRules.length > 100;
            } catch {
                return false;
            }
        }));
        if (!styled) {
            throw new Error('theme CSS not loaded (check web/cache and the web server)');
        }
        await scan(page, 'home', 'Startseite');
    });
    await step(page, 'category', 'Kategorie (Listing mit Filter)', async () => {
        await page.goto(url(`/shopware.php?sViewport=cat&sCategory=${env('A11Y_CATEGORY_ID')}`));
        await scan(page, 'category', 'Kategorie (Listing mit Filter)');
    });
    await step(page, 'product', 'Produkt mit Varianten', async () => {
        await page.goto(url(`/shopware.php?sViewport=detail&sArticle=${env('A11Y_VARIANT_ID')}`));
        await scan(page, 'product', 'Produkt mit Varianten');
    });
    await step(page, 'search', 'Suche', async () => {
        await page.goto(url(`/search?sSearch=${encodeURIComponent(env('A11Y_SEARCH', 'a'))}`));
        await scan(page, 'search', 'Suche');
    });
    await step(page, 'contact', 'Kontaktformular', async () => {
        await page.goto(url(`/shopware.php?sViewport=forms&sFid=${env('A11Y_FORM_ID')}`));
        await scan(page, 'contact', 'Kontaktformular');
    });
    await step(page, 'statement', 'Erklärung zur Barrierefreiheit', async () => {
        await page.goto(url(`/shopware.php?sViewport=custom&sCustom=${env('A11Y_STATEMENT_ID')}`));
        await scan(page, 'statement', 'Erklärung zur Barrierefreiheit');
    });
    await step(page, 'login', 'Anmeldung und Registrierung', async () => {
        await page.goto(url('/account'));
        await scan(page, 'login', 'Anmeldung und Registrierung');
    });
    await step(page, 'offcanvas-cart', 'Warenkorb (Offcanvas)', async () => {
        await page.goto(url(`/shopware.php?sViewport=detail&sArticle=${env('A11Y_CART_ID')}`));
        await settle(page);
        await page.locator('.buybox--button').first().click();
        await page.locator('.ajax--cart >> visible=true').first().waitFor({ state: 'visible', timeout: 20000 });
        // Let the slide-in animation finish before the scan.
        await page.waitForTimeout(1000);
        await scan(page, 'offcanvas-cart', 'Warenkorb (Offcanvas)', 'nach „In den Warenkorb“ auf der Produktseite');
    });
    await step(page, 'cart', 'Warenkorb', async () => {
        await page.goto(url('/checkout/cart'));
        await scan(page, 'cart', 'Warenkorb');
    });
    await step(page, 'checkout-register', 'Checkout: Anmeldung oder Gastbestellung', async () => {
        await page.goto(url('/checkout/confirm'));
        await scan(page, 'checkout-register', 'Checkout: Anmeldung oder Gastbestellung');
    });
    await step(page, 'checkout-confirm', 'Checkout: Bestellung prüfen (Gast)', async () => {
        await fillGuestRegistration(page);
        await page.waitForURL(/checkout\/confirm/, { timeout: 30000 });
        await scan(page, 'checkout-confirm', 'Checkout: Bestellung prüfen (Gast)');
    });
    await step(page, 'checkout-shipping-payment', 'Checkout: Zahlung und Versand (Gast)', async () => {
        await page.goto(url('/checkout/shippingPayment'));
        await scan(page, 'checkout-shipping-payment', 'Checkout: Zahlung und Versand (Gast)');
    });

    await context.close();
}

async function fillGuestRegistration(page) {
    const form = page.locator('#register--form');
    await form.waitFor({ state: 'visible' });
    const salutation = form.locator('select[name="register[personal][salutation]"]');
    if (await salutation.count()) {
        const value = await salutation.locator('option:not([disabled])').first().getAttribute('value');
        await salutation.selectOption(value ?? '');
    }
    await form.locator('input[name="register[personal][firstname]"]').fill('Erika');
    await form.locator('input[name="register[personal][lastname]"]').fill('Musterfrau');
    const skipLogin = form.locator('#register_personal_skipLogin');
    if (await skipLogin.count()) {
        await skipLogin.check();
    }
    await form.locator('input[name="register[personal][email]"]').fill(`a11y-${Date.now()}@example.org`);
    const password = form.locator('input[name="register[personal][password]"]');
    if (await password.isVisible().catch(() => false)) {
        await password.fill('A11y-Test-1234');
    }
    await form.locator('input[name="register[billing][street]"]').fill('Musterstraße 1');
    await form.locator('input[name="register[billing][zipcode]"]:visible').first().fill('12345');
    await form.locator('input[name="register[billing][city]"]:visible').first().fill('Musterstadt');
    const country = form.locator('select[name="register[billing][country]"]');
    if (await country.count() && !(await country.inputValue())) {
        const value = await country.locator('option:not([disabled])').first().getAttribute('value');
        await country.selectOption(value ?? '');
    }
    const privacy = form.locator('#dpacheckbox');
    if (await privacy.count()) {
        await privacy.check();
    }
    await form.locator('.register--submit').click();
}

async function customerFlow(browser) {
    const context = await browser.newContext({ locale: 'de-DE', viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    page.setDefaultTimeout(30000);
    await step(page, 'account', 'Konto (Übersicht)', async () => {
        await page.goto(url('/account'));
        await settle(page);
        const login = page.locator('form[name="sLogin"]').first();
        await login.locator('input[name="email"]').fill(env('A11Y_CUSTOMER_EMAIL'));
        await login.locator('input[name="password"]').fill(env('A11Y_CUSTOMER_PASSWORD'));
        await Promise.all([
            page.waitForNavigation({ timeout: 30000 }),
            login.locator('button[type="submit"]').click(),
        ]);
        await page.locator('.account--welcome').first().waitFor({ state: 'attached', timeout: 30000 });
        await scan(page, 'account', 'Konto (Übersicht)');
    });
    await context.close();
}

async function mobileFlow(browser) {
    // Small viewport: off-canvas navigation instead of the main menu (WCAG 1.4.10 reflow is checked manually).
    const context = await browser.newContext({ locale: 'de-DE', viewport: { width: 375, height: 812 }, isMobile: true, hasTouch: true });
    const page = await context.newPage();
    page.setDefaultTimeout(30000);
    await step(page, 'home-mobile', 'Startseite (mobil, Menü geöffnet)', async () => {
        await page.goto(url('/'));
        await settle(page);
        await page.locator('.entry--menu-left .entry--link, .navigation--entry.entry--menu-left a').first().click();
        await page.locator('.sidebar-main').first().waitFor({ state: 'visible', timeout: 10000 });
        // Let the slide-in animation finish before the scan (contrast checks need the final position).
        await page.waitForTimeout(1000);
        await scan(page, 'home-mobile', 'Startseite (mobil, Menü geöffnet)');
    });
    await context.close();
}

function writeReport() {
    mkdirSync(reportDir, { recursive: true });
    const totals = Object.fromEntries(impacts.map((i) => [i, 0]));
    for (const p of pages) {
        for (const v of p.violations) {
            totals[v.impact] = (totals[v.impact] ?? 0) + 1;
        }
    }
    const failing = pages.flatMap((p) => p.violations.filter((v) => failOn.includes(v.impact)).map((v) => ({ page: p, v })));
    writeFileSync(join(reportDir, 'report.json'), JSON.stringify({ base, tags, failOn, totals, problems, pages }, null, 2));

    const lines = [];
    lines.push('## Barrierefreiheit der Storefront (axe-core, WCAG 2.1 A/AA)');
    lines.push('');
    lines.push(`Regeln: ${tags.join(', ')}. Der Job schlägt fehl bei: ${failOn.join(', ')}; die übrigen Befunde sind Bericht.`);
    lines.push('Der automatische Test ersetzt die manuelle Prüfung mit Tastatur, Screenreader und 200 % Zoom nicht.');
    lines.push('');
    lines.push('| Seite | Pfad | critical | serious | moderate | minor |');
    lines.push('|---|---|---|---|---|---|');
    for (const p of pages) {
        const c = (i) => p.violations.filter((v) => v.impact === i).length;
        lines.push(`| ${p.label} | \`${p.url}\` | ${c('critical')} | ${c('serious')} | ${c('moderate')} | ${c('minor')} |`);
    }
    for (const problem of problems) {
        lines.push(`| ${problem.label} | – | nicht geprüft: ${problem.message.replace(/\|/g, '/')} | | | |`);
    }
    lines.push('');
    lines.push('Werte je Seite: Zahl der verletzten Regeln (nicht der betroffenen Elemente).');
    lines.push('');
    lines.push('### Befunde');
    for (const p of pages) {
        if (p.violations.length === 0) {
            continue;
        }
        lines.push('');
        lines.push(`#### ${p.label} (\`${p.url}\`)${p.note ? ` – ${p.note}` : ''}`);
        for (const v of [...p.violations].sort((a, b) => impacts.indexOf(a.impact) - impacts.indexOf(b.impact))) {
            lines.push(`- **${v.impact}** \`${v.id}\` (${v.tags.join(', ')}): ${v.help} – ${v.nodes.length} Element(e)`);
            for (const n of v.nodes.slice(0, 5)) {
                lines.push(`  - \`${n.target.replace(/`/g, "'")}\``);
            }
        }
    }
    const markdown = lines.join('\n') + '\n';
    writeFileSync(join(reportDir, 'report.md'), markdown);
    if (process.env.GITHUB_STEP_SUMMARY) {
        appendFileSync(process.env.GITHUB_STEP_SUMMARY, markdown);
    }
    return { totals, failing };
}

const browser = await chromium.launch({ channel: env('A11Y_CHROME_CHANNEL', 'chrome'), headless: true });
try {
    await guestFlow(browser);
    await customerFlow(browser);
    await mobileFlow(browser);
} finally {
    await browser.close();
}

const { totals, failing } = writeReport();
console.log(`Totals (rules violated per page, summed): ${JSON.stringify(totals)}`);
for (const { page, v } of failing) {
    console.log(`::error::${page.label}: ${v.impact} ${v.id} – ${v.help} (${v.nodes.length} element(s), first: ${v.nodes[0]?.target ?? '-'})`);
}
if (failing.length > 0 || problems.length > 0) {
    process.exit(1);
}
console.log('No violations with impact ' + failOn.join(', ') + '.');
