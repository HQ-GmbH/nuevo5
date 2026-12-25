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
// A11Y_FAIL_ON (default "critical,serious") or if a page cannot be checked.
//
// Keyboard and form checks (R5, part 2; axe-core cannot test them): the product filter with Tab, Enter, Space
// and Escape, the price slider with the arrow keys, the off-canvas cart and the mobile menu as modal dialogs
// (focus inside, focus trap, Escape closes, focus returns to the trigger), visible labels of the form fields,
// error texts at the fields after an empty submit (aria-invalid, aria-describedby, error summary with focus), the
// status message "in den Warenkorb gelegt", a visible focus indicator and reflow at 320 px width (no horizontal
// scrolling). Forms, checkout and account (formChecks): error text when a field is left, calendar with the keyboard
// (keys, names, Escape, focus back), selects that only submit with Enter, titles and headings of the checkout pages,
// current step, named groups and delete buttons, column names of the cart, address window, rating filter.
// Content elements (contentChecks): landmarks, stopping automatic movement, reduced motion, image gallery, cookie
// settings and product comparison with the keyboard, footer panels on small screens.
// A failed check fails the run; a check without the needed shop data (e.g. no price filter) is
// reported as skipped.
//
// Environment (set by .github/scripts/accessibility-storefront.sh):
//   A11Y_BASE_URL          base URL of the shop, e.g. http://localhost:8000
//   A11Y_CATEGORY_ID       category with products (listing with filter)
//   A11Y_VARIANT_ID        article with variants (s_articles.id)
//   A11Y_VARIANT_RADIO_ID  article with the configurator type "image" (radio buttons), optional
//   A11Y_VARIANT_RADIO_PATH  its SEO URL without leading slash, optional
//   A11Y_GALLERY_ID        article with several images, optional
//   A11Y_BLOG_ID           blog article (s_blog.id), optional
//   A11Y_CART_ID           article that can be put into the cart (s_articles.id)
//   A11Y_FORM_ID           id of the contact form (s_cms_support)
//   A11Y_STATEMENT_ID      id of the shop page "Erklärung zur Barrierefreiheit" (s_cms_static)
//   A11Y_SEARCH            search term
//   A11Y_CUSTOMER_EMAIL    demo customer of the demo data (test value, no real data)
//   A11Y_CUSTOMER_PASSWORD password of the demo customer (test value of the demo data)
//   A11Y_REPORT_DIR        output directory (default: ./report)
//   A11Y_FAIL_ON           comma separated impacts that fail the run (default: critical,serious)
//   A11Y_CHROME_CHANNEL    Playwright browser channel (default: chrome)
import { mkdirSync, writeFileSync, appendFileSync } from 'node:fs';
import { join } from 'node:path';
import { chromium } from 'playwright-core';
import * as axePlaywright from '@axe-core/playwright';

const AxeBuilder = axePlaywright.AxeBuilder ?? axePlaywright.default?.AxeBuilder ?? axePlaywright.default?.default ?? axePlaywright.default;

const env = (name, fallback = '') => process.env[name] ?? fallback;
const base = env('A11Y_BASE_URL', 'http://localhost:8000').replace(/\/$/, '');
const reportDir = env('A11Y_REPORT_DIR', 'report');
const failOn = env('A11Y_FAIL_ON', 'critical,serious').split(',').map((s) => s.trim()).filter(Boolean);
const impacts = ['critical', 'serious', 'moderate', 'minor'];
// WCAG 2.0 and 2.1, levels A and AA: the level of EN 301 549 V3.2.1, chapter 9 (web content).
const tags = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];

const pages = [];
const problems = [];
// Results of the keyboard and form checks: { key, label, status: 'ok' | 'fail' | 'skipped', detail }
const checks = [];

class Skip extends Error {}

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

async function check(page, key, label, fn) {
    try {
        const detail = await fn();
        checks.push({ key, label, status: 'ok', detail: detail ?? '' });
        console.log(`${label}: ok${detail ? ` (${detail})` : ''}`);
    } catch (error) {
        const message = error instanceof Error ? error.message.split('\n')[0] : String(error);
        if (error instanceof Skip) {
            checks.push({ key, label, status: 'skipped', detail: message });
            console.log(`${label}: skipped (${message})`);
            return;
        }
        const at = page.url().replace(base, '');
        checks.push({ key, label, status: 'fail', detail: `${message} (at ${at})` });
        console.log(`::error::${label}: ${message} (at ${at})`);
        mkdirSync(reportDir, { recursive: true });
        await page.screenshot({ path: join(reportDir, `failed-${key}.png`), fullPage: true }).catch(() => {});
    }
}

function expect(condition, message) {
    if (!condition) {
        throw new Error(message);
    }
}

// Description of the focused element for messages.
async function focused(page) {
    return page.evaluate(() => {
        const el = document.activeElement;
        if (!el || el === document.body) {
            return 'body';
        }
        const cls = typeof el.className === 'string' && el.className ? `.${el.className.trim().split(/\s+/).join('.')}` : '';
        return `${el.tagName.toLowerCase()}${el.id ? `#${el.id}` : ''}${cls}`;
    });
}

// Presses Tab until the predicate (evaluated in the page with the focused element) is true.
async function tabTo(page, predicate, max = 60) {
    for (let i = 0; i < max; i++) {
        await page.keyboard.press('Tab');
        if (await page.evaluate(predicate)) {
            return i + 1;
        }
    }
    throw new Error(`not reachable with Tab within ${max} steps (focus on ${await focused(page)})`);
}

// Off-canvas dialog: role, focus inside, focus trap, Escape, focus back to the trigger (WCAG 2.1.2, 2.4.3, 4.1.2).
async function checkDialog(page, dialogSelector, returnSelector) {
    const locator = page.locator(dialogSelector).first();
    await locator.waitFor({ state: 'visible', timeout: 10000 });
    // Fixed handle: the selector contains ".is--open" and no longer matches after closing.
    const dialog = await locator.elementHandle({ timeout: 5000 });
    expect(dialog, 'dialog element not found');
    await page.waitForTimeout(700);
    const info = await dialog.evaluate((el) => ({
        role: el.getAttribute('role'),
        modal: el.getAttribute('aria-modal'),
        name: el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') || '',
        focusInside: el.contains(document.activeElement),
    }));
    expect(info.role === 'dialog', `role="dialog" missing (role=${info.role})`);
    expect(info.modal === 'true', 'aria-modal="true" missing');
    expect(info.name.trim() !== '', 'dialog without accessible name');
    expect(info.focusInside, `focus not moved into the dialog (focus on ${await focused(page)})`);
    for (let i = 0; i < 40; i++) {
        await page.keyboard.press(i % 7 === 6 ? 'Shift+Tab' : 'Tab');
        const inside = await dialog.evaluate((el) => el.contains(document.activeElement));
        expect(inside, `Tab leaves the dialog after ${i + 1} step(s) (focus on ${await focused(page)})`);
    }
    await page.keyboard.press('Escape');
    await page.waitForTimeout(800);
    const open = await dialog.evaluate((el) => el.classList.contains('is--open'));
    expect(!open, 'Escape does not close the dialog');
    await dialog.dispose();
    const back = await page.evaluate((sel) => {
        const el = document.activeElement;
        return !!el && el !== document.body && !!el.closest(sel);
    }, returnSelector);
    expect(back, `focus not returned to the trigger ${returnSelector} (focus on ${await focused(page)})`);
    return 'role=dialog, focus inside, Tab stays inside, Escape closes, focus back';
}

// Visible, explicitly linked labels instead of placeholders (WCAG 1.3.1, 3.3.2).
async function checkLabels(page, formSelector) {
    const missing = await page.evaluate((sel) => {
        const result = [];
        for (const form of document.querySelectorAll(sel)) {
            for (const el of form.querySelectorAll('input, select, textarea')) {
                const type = (el.getAttribute('type') || '').toLowerCase();
                if (['hidden', 'submit', 'button', 'reset', 'image'].includes(type)) {
                    continue;
                }
                const style = window.getComputedStyle(el);
                const hidden = !el.getClientRects().length || style.visibility === 'hidden';
                // Custom checkboxes and radios are transparent; their box is visible.
                if (hidden && !['checkbox', 'radio'].includes(type)) {
                    continue;
                }
                if (el.closest('[aria-hidden="true"], .is--hidden') || el.name === 'sCaptcha' && !el.labels?.length) {
                    continue;
                }
                // The visible field of a calendar takes the label of the original field (aria-labelledby).
                const referenced = (el.getAttribute('aria-labelledby') || '').split(/\s+/).filter(Boolean).map((id) => document.getElementById(id)).filter(Boolean);
                const visibleLabel = [...(el.labels || []), ...referenced].some((l) => l.getClientRects().length && window.getComputedStyle(l).visibility !== 'hidden' && l.textContent.trim() !== '');
                // Accepted without own visible label: parts of a group with a visible label that carry an
                // aria-label (birthday month/year, second part of street/number) and custom checkboxes with a
                // linked label. Not accepted: a placeholder as the only label.
                const otherName = !!(el.labels?.length || el.getAttribute('aria-labelledby') || el.getAttribute('aria-label'));
                if (!visibleLabel && (!otherName || el.getAttribute('placeholder'))) {
                    result.push(el.name || el.id || el.outerHTML.slice(0, 60));
                }
            }
        }
        return result;
    }, formSelector);
    expect(missing.length === 0, `fields without visible label: ${missing.slice(0, 8).join(', ')}`);
}

// Empty submit (browser validation off): error texts at the fields and error summary (WCAG 3.3.1, 1.4.1).
async function checkServerErrors(page, formSelector, submitSelector, summaryRequired) {
    const form = page.locator(formSelector).first();
    await form.waitFor({ state: 'visible' });
    await form.evaluate((el) => {
        el.noValidate = true;
    });
    await Promise.all([
        page.waitForNavigation({ timeout: 30000 }),
        form.locator(submitSelector).first().click(),
    ]);
    await settle(page);
    const result = await page.evaluate(() => {
        const invalid = [...document.querySelectorAll('[aria-invalid="true"]')];
        const broken = invalid.filter((el) => {
            const ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
            return ids.length === 0 || ids.some((id) => {
                const target = document.getElementById(id);
                return !target || target.textContent.trim() === '';
            });
        }).map((el) => el.name || el.id);
        const summary = document.querySelector('[data-error-summary="true"], .alert.is--error');
        const focusInSummary = !!summary && (summary === document.activeElement || summary.contains(document.activeElement));
        return { invalid: invalid.length, broken, summary: !!summary, focusInSummary, role: summary?.querySelector('[role="alert"]') ? 'alert' : summary?.getAttribute('role') ?? '' };
    });
    expect(result.invalid > 0, 'no field with aria-invalid="true" after an empty submit');
    expect(result.broken.length === 0, `aria-describedby without error text: ${result.broken.slice(0, 8).join(', ')}`);
    expect(result.summary, 'no error summary above the form');
    if (summaryRequired) {
        expect(result.focusInSummary, `error summary does not get the focus (focus on ${await focused(page)})`);
    }
    return `${result.invalid} field(s) marked with error text${result.focusInSummary ? ', focus on the summary' : ''}`;
}

async function keyboardChecks(browser) {
    const context = await browser.newContext({ locale: 'de-DE', viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    page.setDefaultTimeout(30000);

    await check(page, 'kb-focus-visible', 'Sichtbarer Fokus (Startseite, Tab)', async () => {
        await page.goto(url('/'));
        await settle(page);
        const without = [];
        for (let i = 0; i < 20; i++) {
            await page.keyboard.press('Tab');
            const info = await page.evaluate(() => {
                const el = document.activeElement;
                if (!el || el === document.body) {
                    return null;
                }
                const style = window.getComputedStyle(el);
                const outline = style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) >= 2;
                const shadow = style.boxShadow && style.boxShadow !== 'none';
                return { ok: outline || shadow, name: `${el.tagName.toLowerCase()}${el.className && typeof el.className === 'string' ? `.${el.className.trim().split(/\s+/)[0]}` : ''}` };
            });
            if (info && !info.ok) {
                without.push(info.name);
            }
        }
        expect(without.length === 0, `focus without visible indicator: ${[...new Set(without)].slice(0, 8).join(', ')}`);
        return '20 Tab steps';
    });

    await check(page, 'kb-filter', 'Produktfilter per Tastatur (Tab, Enter, Leertaste, Escape)', async () => {
        await page.goto(url(`/shopware.php?sViewport=cat&sCategory=${env('A11Y_CATEGORY_ID')}`));
        await settle(page);
        const trigger = page.locator('[data-filter-trigger="true"]:visible').first();
        if (await trigger.count()) {
            await tabTo(page, () => !!document.activeElement?.matches('[data-filter-trigger="true"]'), 120);
            await page.keyboard.press('Enter');
            await page.waitForTimeout(400);
            expect(await trigger.getAttribute('aria-expanded') === 'true', 'filter button: aria-expanded not "true" after Enter');
        }
        const titleSelector = '.filter-panel:not(.filter--value):not(.is--disabled) .filter-panel--title';
        if (!(await page.locator(`${titleSelector}:visible`).count())) {
            throw new Skip('no filter panel in this category');
        }
        await tabTo(page, () => !!document.activeElement?.matches('.filter-panel:not(.filter--value):not(.is--disabled) .filter-panel--title'), 120);
        const panel = page.locator('.filter-panel', { has: page.locator(':focus') }).first();
        await page.keyboard.press('Enter');
        await page.waitForTimeout(300);
        expect(await panel.evaluate((el) => el.classList.contains('is--collapsed')), 'Enter does not open the filter panel');
        expect(await page.evaluate(() => document.activeElement?.getAttribute('aria-expanded')) === 'true', 'panel title: aria-expanded not "true"');
        await page.keyboard.press('Tab');
        const inPanel = await panel.evaluate((el) => el.contains(document.activeElement) && !document.activeElement.classList.contains('filter-panel--title'));
        expect(inPanel, `Tab does not move into the open panel (focus on ${await focused(page)})`);
        const option = await page.evaluate(() => {
            const el = document.activeElement;
            return el.matches('input[type="checkbox"], input[type="radio"]') ? 'choice' : (el.getAttribute('role') === 'slider' ? 'slider' : 'other');
        });
        if (option === 'choice') {
            await page.keyboard.press('Space');
            await page.waitForTimeout(300);
            expect(await page.evaluate(() => document.activeElement.checked === true), 'Space does not select the filter option');
        }
        await page.keyboard.press('Escape');
        await page.waitForTimeout(300);
        expect(!(await panel.evaluate((el) => el.classList.contains('is--collapsed'))), 'Escape does not close the filter panel');
        expect(await page.evaluate(() => !!document.activeElement?.classList.contains('filter-panel--title')), `focus not back on the panel title after Escape (focus on ${await focused(page)})`);
        if (option === 'choice') {
            const chip = page.locator('.filter--active[role="button"]:not([data-filter-param="reset"])').first();
            await chip.waitFor({ state: 'visible', timeout: 10000 });
            expect(((await chip.getAttribute('aria-label')) ?? '').trim() !== '', 'active filter without accessible name');
        }
        return `panel opened with Enter, option ${option === 'choice' ? 'selected with Space' : 'reached with Tab'}, closed with Escape`;
    });

    await check(page, 'kb-range', 'Preisfilter (Schieberegler) per Pfeiltasten', async () => {
        const handle = page.locator('.range-slider--handle[role="slider"]').first();
        if (!(await handle.count())) {
            throw new Skip('no range filter in this category');
        }
        const panel = page.locator('.filter-panel', { has: handle }).first();
        if (!(await panel.evaluate((el) => el.classList.contains('is--collapsed')))) {
            await panel.locator('.filter-panel--title').first().focus();
            await page.keyboard.press('Enter');
            await page.waitForTimeout(300);
        }
        await handle.focus();
        const before = Number(await handle.getAttribute('aria-valuenow'));
        expect(!Number.isNaN(before), 'aria-valuenow missing');
        expect(((await handle.getAttribute('aria-label')) ?? '').trim() !== '', 'slider without accessible name');
        await page.keyboard.press('ArrowRight');
        await page.keyboard.press('ArrowRight');
        await page.waitForTimeout(200);
        const after = Number(await handle.getAttribute('aria-valuenow'));
        expect(after > before, `ArrowRight does not change the value (${before} -> ${after})`);
        return `${before} -> ${after}`;
    });

    await check(page, 'kb-offcanvas-cart', 'Warenkorb (Offcanvas) als Dialog, Statusmeldung', async () => {
        await page.goto(url(`/shopware.php?sViewport=detail&sArticle=${env('A11Y_CART_ID')}`));
        await settle(page);
        await page.locator('.buybox--button').first().focus();
        await page.keyboard.press('Enter');
        await page.locator('.ajax--cart >> visible=true').first().waitFor({ state: 'visible', timeout: 20000 });
        await page.waitForFunction(() => (document.getElementById('a11y--status')?.textContent ?? '').trim() !== '', null, { timeout: 5000 })
            .catch(() => {
                throw new Error('no status message in the live region #a11y--status after adding to the cart');
            });
        return checkDialog(page, '[role="dialog"].is--open, .container--ajax-cart.is--open', '.buybox--button');
    });

    await check(page, 'kb-search-combobox', 'Suchvorschläge als Combobox (Pfeiltasten, Escape, Ansage)', async () => {
        await page.goto(url('/'));
        await settle(page);
        const field = page.locator('.main-search--field').first();
        expect(await field.getAttribute('role') === 'combobox', 'search field: role "combobox" missing');
        expect(await field.getAttribute('aria-expanded') === 'false', 'search field: aria-expanded not "false" before typing');
        const controls = await field.getAttribute('aria-controls');
        expect(!!controls && (await page.locator(`#${controls}`).count()) === 1, 'search field: aria-controls does not point to the results');
        await field.focus();
        await page.keyboard.type(env('A11Y_SEARCH', 'Sommer'), { delay: 50 });
        await page.locator('.main-search--results [role="listbox"]').first().waitFor({ state: 'visible', timeout: 20000 });
        expect(await field.getAttribute('aria-expanded') === 'true', 'aria-expanded not "true" with suggestions');
        const options = await page.locator('.main-search--results [role="option"]').count();
        expect(options > 0, 'no options in the listbox');
        await page.keyboard.press('ArrowDown');
        const active = await field.getAttribute('aria-activedescendant');
        expect(!!active, 'ArrowDown: aria-activedescendant not set');
        expect(await page.locator(`#${active}`).getAttribute('aria-selected') === 'true', 'highlighted option without aria-selected="true"');
        expect(await focused(page) !== 'body' && await field.evaluate((el) => el === document.activeElement), 'focus left the search field');
        const status = ((await page.locator('#a11y--status').textContent().catch(() => '')) ?? '').trim();
        await page.keyboard.press('Escape');
        await page.waitForTimeout(200);
        expect(await field.getAttribute('aria-expanded') === 'false', 'Escape: aria-expanded not "false"');
        expect(!(await field.getAttribute('aria-activedescendant')), 'Escape: aria-activedescendant not removed');
        expect(await field.evaluate((el) => el === document.activeElement), 'Escape: focus left the search field');
        return `${options} options${status ? `, announced "${status}"` : ''}`;
    });

    await check(page, 'kb-variant-radio', 'Variantenauswahl (Radiogruppe, Fokus, Ansage)', async () => {
        const id = env('A11Y_VARIANT_RADIO_ID', '');
        if (!id) {
            throw new Skip('no article with the configurator type "image" in the demo data');
        }
        // SEO URL: the variant switch requests the path of the page without its query string (see the script)
        const path = env('A11Y_VARIANT_RADIO_PATH', '');
        await page.goto(url(path ? `/${path}` : `/shopware.php?sViewport=detail&sArticle=${id}`));
        await settle(page);
        const group = page.locator('.configurator--variant [role="radiogroup"]').first();
        expect(await group.count() === 1, 'no element with role "radiogroup"');
        const nameId = await group.getAttribute('aria-labelledby');
        expect(!!nameId && ((await page.locator(`[id="${nameId}"]`).textContent()) ?? '').trim() !== '', 'radio group without name');
        const radios = group.locator('.option--input:not([disabled])');
        expect(await radios.count() > 1, 'fewer than two selectable options');
        await tabTo(page, () => !!document.activeElement?.matches('.configurator--variant .option--input'), 120);
        const outline = await page.evaluate(() => {
            const label = document.activeElement?.parentElement?.querySelector('.option--label');
            const style = label ? window.getComputedStyle(label) : null;
            return !!style && style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) >= 2;
        });
        expect(outline, 'focused option without visible focus on its label');
        const before = await page.evaluate(() => document.activeElement?.getAttribute('name'));
        const pageErrors = [];
        page.on('pageerror', (error) => pageErrors.push(String(error.message).slice(0, 200)));
        page.on('console', (message) => {
            if (message.type() === 'error' || message.type() === 'warning') {
                pageErrors.push(`${message.type()}: ${message.text().slice(0, 300)}`);
            }
        });
        await page.evaluate(() => {
            window.a11yVariantLog = [];
            ['onChange', 'onBeforeRequestData', 'onRequestData', 'onRequestDataCompleted'].forEach((name) => {
                window.jQuery.subscribe(`plugin/swAjaxVariant/${name}`, () => window.a11yVariantLog.push(name));
            });
            window.jQuery.subscribe('plugin/swAjaxVariant/onRequestDataCompleted', (event, plugin, response, status) => window.a11yVariantLog.push(`completed:${status}:${response?.status}:${String(response?.responseText ?? '').length}`));
            window.jQuery.subscribe('plugin/a11y/onAnnounce', (event, text) => window.a11yVariantLog.push(`announce:${text}`));
        });
        const request = page.waitForResponse((response) => response.url().includes('template=ajax'), { timeout: 20000 }).catch(() => null);
        await page.keyboard.press('ArrowRight');
        expect(await request, `ArrowRight did not switch the variant (no AJAX request; checked: ${await page.evaluate(() => document.activeElement?.getAttribute('id'))})`);
        await page.waitForFunction(() => (document.getElementById('a11y--status')?.textContent ?? '').trim() !== '', null, { timeout: 20000 })
            .catch(async () => {
                const found = await page.evaluate(() => ({
                    price: document.querySelector('.product--buybox .product--price.price--default .price--content')?.textContent?.trim() ?? null,
                    delivery: document.querySelector('.product--buybox .delivery--information .delivery--text')?.textContent?.trim() ?? null,
                    region: document.getElementById('a11y--status') !== null,
                    a11y: typeof window.jQuery?.a11y?.announce === 'function',
                    log: window.a11yVariantLog ?? null,
                }));
                found.errors = pageErrors;
                throw new Error(`no status message after changing the variant (${JSON.stringify(found)})`);
            });
        await page.waitForTimeout(300);
        const after = await page.evaluate(() => (document.activeElement?.matches('.configurator--variant .option--input') ? document.activeElement.getAttribute('name') : null));
        expect(after === before, `focus not back on the selection after the variant switch (focus on ${await focused(page)})`);
        return `${await radios.count()} options`;
    });

    await check(page, 'kb-modal', 'Modales Fenster als Dialog (Versandkosten, Escape, Fokus zurück)', async () => {
        await page.goto(url(`/shopware.php?sViewport=detail&sArticle=${env('A11Y_CART_ID')}`));
        await settle(page);
        const trigger = page.locator('.product--tax a').first();
        if (!(await trigger.count())) {
            throw new Skip('no shipping cost link on the product page');
        }
        await trigger.focus();
        await page.keyboard.press('Enter');
        const dialog = page.locator('.js--modal[role="dialog"]').first();
        await dialog.waitFor({ state: 'visible', timeout: 20000 });
        await page.waitForTimeout(600);
        expect(await dialog.getAttribute('aria-modal') === 'true', 'aria-modal not "true"');
        expect(await dialog.evaluate((el) => el.contains(document.activeElement)), `focus not inside the dialog (focus on ${await focused(page)})`);
        const labelledBy = await dialog.getAttribute('aria-labelledby');
        const name = labelledBy ? ((await page.locator(`[id="${labelledBy}"]`).first().textContent()) ?? '').trim() : '';
        expect(name !== '', 'dialog without name (no title and no heading in the content)');
        const close = dialog.locator('.modal--close');
        expect(((await close.getAttribute('aria-label')) ?? '').trim() !== '', 'close button without name');
        for (let i = 0; i < 12; i++) {
            await page.keyboard.press(i % 5 === 4 ? 'Shift+Tab' : 'Tab');
            expect(await dialog.evaluate((el) => el.contains(document.activeElement)), `Tab left the dialog (focus on ${await focused(page)})`);
        }
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden', timeout: 5000 });
        expect(await trigger.evaluate((el) => el === document.activeElement), `focus not back on the link (focus on ${await focused(page)})`);
        return `name "${name.slice(0, 40)}"`;
    });

    await check(page, 'kb-labels-register', 'Sichtbare Labels (Anmeldung und Registrierung)', async () => {
        await page.goto(url('/account'));
        await settle(page);
        await checkLabels(page, '#register--form, form[name="sLogin"]');
    });

    await check(page, 'kb-errors-register', 'Fehlertexte am Feld (Registrierung, leer abgeschickt)', async () => {
        await page.goto(url('/account'));
        await settle(page);
        return checkServerErrors(page, '#register--form', '.register--submit', true);
    });

    await check(page, 'kb-labels-contact', 'Sichtbare Labels (Kontaktformular)', async () => {
        await page.goto(url(`/shopware.php?sViewport=forms&sFid=${env('A11Y_FORM_ID')}`));
        await settle(page);
        await checkLabels(page, '#support');
    });

    await check(page, 'kb-errors-contact', 'Fehlertexte am Feld (Kontaktformular, leer abgeschickt)', async () => {
        return checkServerErrors(page, '#support', 'button[type="submit"], input[type="submit"]', false);
    });

    await context.close();
}

// Text of the elements referenced by an id list attribute (aria-labelledby, aria-describedby).
async function referencedText(locator, attribute) {
    return locator.evaluate((el, name) => (el.getAttribute(name) || '').split(/\s+/).filter(Boolean)
        .map((id) => document.getElementById(id)?.textContent.trim() ?? '').join(' ').trim(), attribute);
}

// Behaviour of forms, checkout and account that axe-core cannot see (R5).
async function formChecks(browser) {
    const context = await browser.newContext({ locale: 'de-DE', viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    page.setDefaultTimeout(30000);

    await check(page, 'form-error-on-leave', 'Fehlertext beim Verlassen eines Feldes (Registrierung)', async () => {
        await page.goto(url('/account'));
        await settle(page);
        const field = page.locator('#register--form input[name="register[personal][lastname]"]');
        await field.focus();
        await page.keyboard.type('x');
        await page.keyboard.press('Backspace');
        await page.keyboard.press('Tab');
        await page.waitForFunction(() => document.querySelector('[name="register[personal][lastname]"]')?.getAttribute('aria-invalid') === 'true', null, { timeout: 5000 })
            .catch(() => {
                throw new Error('empty required field without aria-invalid="true" after leaving it');
            });
        const text = await referencedText(field, 'aria-describedby');
        expect(text !== '', 'aria-describedby does not point to an error text');
        await page.waitForFunction(() => [...document.querySelectorAll('[aria-live], [role="status"], [role="alert"]')].some((el) => el.textContent.trim() !== ''), null, { timeout: 5000 })
            .catch(() => {
                throw new Error('error is not announced');
            });
        await field.focus();
        await page.keyboard.type('Musterfrau');
        await page.keyboard.press('Tab');
        await page.waitForTimeout(500);
        expect(await field.getAttribute('aria-invalid') !== 'true', 'aria-invalid stays after the correction');
        return `"${text.replace(/\s+/g, ' ').slice(0, 60)}"`;
    });

    await check(page, 'form-calendar', 'Kalender per Tastatur (Pfeiltasten, Monat, Escape, Fokus zurück)', async () => {
        await page.goto(url('/account'));
        await settle(page);
        // The demo data show no calendar, so the plugin gets a field of its own on the page.
        await page.evaluate(() => {
            window.jQuery('<label for="a11y-date">Datum</label><input type="text" id="a11y-date" value="2026-03-15">').prependTo('.content-main--inner');
            window.jQuery('#a11y-date').swDatePicker();
        });
        const field = page.locator('[role="combobox"][aria-haspopup="dialog"]').first();
        await field.waitFor({ state: 'visible', timeout: 5000 });
        await field.focus();
        await page.keyboard.press('ArrowDown');
        await page.waitForTimeout(400);
        const day = () => page.evaluate(() => (document.activeElement?.matches('.flatpickr-day') ? document.activeElement.getAttribute('aria-label') : null));
        expect(await field.getAttribute('aria-expanded') === 'true', 'aria-expanded not "true" with the open calendar');
        const first = await day();
        expect(!!first, `ArrowDown does not move the focus into the calendar (focus on ${await focused(page)})`);
        const dialog = page.locator('.flatpickr-calendar.open').first();
        expect(await dialog.getAttribute('role') === 'dialog', 'calendar without role "dialog"');
        expect(((await dialog.getAttribute('aria-label')) ?? '').trim() !== '', 'calendar without name');
        await page.keyboard.press('ArrowRight');
        const next = await day();
        expect(!!next && next !== first, 'ArrowRight does not move to the next day');
        await page.keyboard.press('PageDown');
        await page.waitForTimeout(200);
        const month = await day();
        expect(!!month && month !== next, 'PageDown does not move to the next month');
        for (let i = 0; i < 8; i++) {
            await page.keyboard.press('Tab');
            expect(await dialog.evaluate((el) => el.contains(document.activeElement)), `Tab left the calendar (focus on ${await focused(page)})`);
        }
        await page.keyboard.press('Escape');
        await page.waitForTimeout(300);
        expect(await field.getAttribute('aria-expanded') === 'false', 'Escape does not close the calendar');
        expect(await field.evaluate((el) => el === document.activeElement), `focus not back on the field (focus on ${await focused(page)})`);
        const before = await field.inputValue();
        await page.keyboard.press('ArrowDown');
        await page.waitForTimeout(300);
        await page.keyboard.press('ArrowRight');
        await page.keyboard.press('Enter');
        await page.waitForTimeout(300);
        expect(await field.inputValue() !== before, 'Enter does not select the day');
        return `${first} -> ${next} -> ${month}`;
    });

    await check(page, 'form-select', 'Sortierung: Pfeiltaste lädt die Seite nicht neu (WCAG 3.2.2)', async () => {
        await page.goto(url(`/shopware.php?sViewport=cat&sCategory=${env('A11Y_CATEGORY_ID')}`));
        await settle(page);
        const select = page.locator('.action--sort select').first();
        if (!(await select.count()) || await select.locator('option').count() < 2) {
            throw new Skip('no sorting with two options in this category');
        }
        expect(((await select.getAttribute('aria-label')) ?? '').trim() !== '', 'sorting without name');
        await page.evaluate(() => {
            window.a11yStay = true;
        });
        // Same events on every platform: some systems open the list with the arrow key instead of changing the value.
        await select.evaluate((el) => {
            el.focus();
            el.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', keyCode: 40, which: 40, bubbles: true }));
            el.selectedIndex = (el.selectedIndex + 1) % el.options.length;
            el.dispatchEvent(new Event('change', { bubbles: true }));
        });
        await page.waitForTimeout(1500);
        expect(await page.evaluate(() => window.a11yStay === true).catch(() => false), 'the page is reloaded by an arrow key');
        await Promise.all([
            page.waitForNavigation({ timeout: 30000 }),
            page.keyboard.press('Enter'),
        ]);
        return 'submitted with Enter';
    });

    await check(page, 'form-rating-filter', 'Bewertungsfilter per Tastatur, Sterne als Text', async () => {
        const ratings = page.locator('.filter-panel input[name="rating"]');
        await settle(page);
        if (!(await ratings.count())) {
            throw new Skip('no rating filter in this category');
        }
        const broken = await ratings.evaluateAll((list) => list.filter((el) => window.getComputedStyle(el).display === 'none' || !(el.getAttribute('aria-label') || '').trim()).length);
        expect(broken === 0, `${broken} rating(s) without name or not reachable with the keyboard`);
        return `${await ratings.count()} options`;
    });

    await check(page, 'form-cart', 'Warenkorb: Spalten, Menge und Löschen sind benannt', async () => {
        await page.goto(url(`/shopware.php?sViewport=detail&sArticle=${env('A11Y_CART_ID')}`));
        await settle(page);
        await page.locator('.buybox--button').first().click();
        await page.locator('.ajax--cart >> visible=true').first().waitFor({ state: 'visible', timeout: 20000 });
        await page.goto(url('/checkout/cart'));
        await settle(page);
        const row = page.locator('.row--product').first();
        const name = ((await row.locator('.content--title').first().textContent()) ?? '').trim();
        const remove = (await row.locator('.column--actions-link').first().getAttribute('aria-label')) ?? '';
        expect(name !== '' && remove.includes(name), `delete button without the product name ("${remove}")`);
        const quantity = row.locator('select[name="sQuantity"]');
        if (await quantity.count()) {
            expect(((await quantity.getAttribute('aria-label')) ?? '').includes(name), 'quantity without the product name');
        }
        const hidden = await row.locator('.column--label').evaluateAll((list) => list.filter((el) => window.getComputedStyle(el).display === 'none').length);
        expect(hidden === 0, `${hidden} column name(s) not exposed`);
        return `"${remove.slice(0, 60)}"`;
    });

    await check(page, 'form-checkout', 'Kasse: Seitentitel, aktueller Schritt, benannte Gruppen', async () => {
        await page.goto(url('/account'));
        await settle(page);
        const login = page.locator('form[name="sLogin"]').first();
        await login.locator('input[name="email"]').fill(env('A11Y_CUSTOMER_EMAIL'));
        await login.locator('input[name="password"]').fill(env('A11Y_CUSTOMER_PASSWORD'));
        await Promise.all([
            page.waitForNavigation({ timeout: 30000 }),
            login.locator('button[type="submit"]').click(),
        ]);
        const titles = [];
        for (const path of ['/checkout/shippingPayment', '/checkout/confirm']) {
            await page.goto(url(path));
            await settle(page);
            titles.push(await page.title());
            expect(await page.locator('.steps--entry[aria-current="step"]').count() === 1, `${path}: current step without aria-current`);
            expect(await page.locator('h1, h2, h3, [role="heading"]').count() > 0, `${path}: no headings`);
            if (path.endsWith('shippingPayment')) {
                for (const name of ['payment', 'sDispatch']) {
                    const group = page.locator('[role="radiogroup"]', { has: page.locator(`input[name="${name}"]`) }).first();
                    expect(await group.count() === 1 && (await referencedText(group, 'aria-labelledby')) !== '', `${name}: radio buttons without a named group`);
                }
            }
        }
        expect(titles[0] !== titles[1], `the checkout pages share the title "${titles[0]}"`);
        return titles.join(' / ').slice(0, 120);
    });

    await check(page, 'form-address', 'Adressfenster: Name, Fokus auf dem ersten Fehler, Escape', async () => {
        await page.goto(url('/checkout/confirm'));
        await settle(page);
        const trigger = page.locator('[data-address-editor="true"]').first();
        if (!(await trigger.count())) {
            throw new Skip('no address editor on the confirm page');
        }
        await trigger.focus();
        await page.keyboard.press('Enter');
        const dialog = page.locator('.js--modal[role="dialog"]').first();
        await dialog.waitFor({ state: 'visible', timeout: 20000 });
        const field = dialog.locator('input[name="address[firstname]"]');
        await field.waitFor({ state: 'visible', timeout: 20000 });
        await page.waitForTimeout(600);
        const name = (await referencedText(dialog, 'aria-labelledby')) || ((await dialog.getAttribute('aria-label')) ?? '').trim();
        expect(name !== '', 'address window without name');
        await field.fill('');
        await dialog.locator('form').first().evaluate((el) => {
            el.noValidate = true;
        });
        // With the keyboard: the cookie notice can cover the button.
        await dialog.locator('.address--form-submit').first().focus();
        await page.keyboard.press('Enter');
        await page.waitForFunction(() => document.activeElement?.getAttribute('aria-invalid') === 'true', null, { timeout: 20000 })
            .catch(async () => {
                throw new Error(`focus not on the first invalid field (focus on ${await focused(page)})`);
            });
        expect((await referencedText(field, 'aria-describedby')) !== '', 'invalid field without error text');
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden', timeout: 5000 });
        expect(await trigger.evaluate((el) => el === document.activeElement), `focus not back on the button (focus on ${await focused(page)})`);
        return `name "${name.slice(0, 40)}"`;
    });

    await context.close();
}

// Content elements: sliders, image gallery, cookie settings, comparison, footer (WCAG 2.1.1, 2.2.2, 2.4.3, 4.1.2, 4.1.3).
async function contentChecks(browser) {
    const context = await browser.newContext({ locale: 'de-DE', viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    page.setDefaultTimeout(30000);
    const nameOf = (locator) => locator.evaluate((el) => (el.getAttribute('aria-label') || el.textContent || '').trim());
    const liveText = () => page.evaluate(() => [...document.querySelectorAll('[aria-live="polite"]')].map((el) => el.textContent.trim()).join(' ').trim());
    // Positions of all sliders that move on their own.
    const positions = () => page.evaluate(() => [...document.querySelectorAll('.has--pause')].map((el) => {
        const slide = el.querySelector('.image-slider--slide');
        const container = el.matches('.product-slider--container') ? el : el.querySelector('.product-slider--container');
        return `${slide ? slide.style.transform + slide.style.left : ''}/${container ? container.scrollLeft : ''}`;
    }).join(' '));

    if (env('A11Y_BLOG_ID')) {
        await step(page, 'blog-detail', 'Blogartikel', async () => {
            await page.goto(url(`/shopware.php?sViewport=blog&sAction=detail&blogArticle=${env('A11Y_BLOG_ID')}`));
            await settle(page);
            await scan(page, 'blog-detail', 'Blogartikel');
        });
    }

    await step(page, 'sitemap', 'Sitemap', async () => {
        await page.goto(url('/sitemap'));
        await scan(page, 'sitemap', 'Sitemap');
    });

    await check(page, 'kb-landmarks', 'Hauptbereich, benannte Navigationen, Überschriften im Fußbereich', async () => {
        await page.goto(url('/'));
        await settle(page);
        const result = await page.evaluate(() => ({
            main: document.querySelectorAll('main, [role="main"]').length,
            navs: [...document.querySelectorAll('nav, [role="navigation"]')].map((el) => (el.getAttribute('aria-label') || '').trim()),
            headlines: document.querySelectorAll('.footer--column .column--headline').length,
            headings: document.querySelectorAll('.footer--column .column--headline[role="heading"]').length,
        }));
        expect(result.main === 1, `${result.main} main landmarks`);
        expect(result.navs.length > 1 && result.navs.every((name) => name !== ''), `navigation without name: ${JSON.stringify(result.navs)}`);
        expect(result.headlines > 0 && result.headlines === result.headings, `${result.headings} of ${result.headlines} footer headlines are headings`);
        return result.navs.join(', ');
    });

    await check(page, 'kb-motion-stop', 'Automatische Bewegung anhalten (Tastatur)', async () => {
        await page.goto(url('/'));
        await settle(page);
        const buttons = page.locator('.a11y--pause');
        const count = await buttons.count();
        if (!count) {
            throw new Skip('no moving slider on the home page');
        }
        for (let i = 0; i < count; i++) {
            const button = buttons.nth(i);
            const before = await nameOf(button);
            expect(before !== '', 'button without name');
            await button.focus();
            await page.keyboard.press('Enter');
            expect(await nameOf(button) !== before, 'name of the button does not change');
        }
        // Without focus on a slider, which would stop it as well
        await page.evaluate(() => document.activeElement.blur());
        await page.waitForTimeout(1000);
        const before = await positions();
        await page.waitForTimeout(7000);
        expect(await positions() === before, 'the slider still moves');
        const reachable = await page.evaluate(() => [...document.querySelectorAll('.image-slider--slide')].every((el) => [...el.children].filter((item) => !item.hasAttribute('inert')).length === 1));
        expect(reachable, 'hidden slides can be reached with Tab');
        return `${count} button(s)`;
    });

    await check(page, 'kb-gallery', 'Bildergalerie per Tastatur (öffnen, blättern, Ansage, Escape)', async () => {
        if (!env('A11Y_GALLERY_ID')) {
            throw new Skip('no article with several images');
        }
        await page.goto(url(`/shopware.php?sViewport=detail&sArticle=${env('A11Y_GALLERY_ID')}`));
        await settle(page);
        await tabTo(page, () => !!document.activeElement?.matches('.image-gallery--open'), 60);
        await page.keyboard.press('Enter');
        const dialog = page.locator('.js--modal[role="dialog"]').first();
        await dialog.waitFor({ state: 'visible', timeout: 20000 });
        await page.waitForTimeout(700);
        expect(((await dialog.getAttribute('aria-label')) ?? '').trim() !== '', 'dialog without name');
        expect(await dialog.evaluate((el) => el.contains(document.activeElement)), `focus not inside the dialog (focus on ${await focused(page)})`);
        const unnamed = await dialog.evaluate((el) => [...el.querySelectorAll('[role="button"], button, a[href]')].filter((item) => item.getClientRects().length && !(item.getAttribute('aria-label') || item.textContent).trim()).length);
        expect(unnamed === 0, `${unnamed} control(s) without name`);
        await scan(page, 'gallery', 'Bildergalerie (geöffnet)');
        await page.keyboard.press('ArrowRight');
        await page.waitForTimeout(800);
        const message = await liveText();
        expect(/2/.test(message), `next image not announced ("${message}")`);
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden', timeout: 5000 });
        await page.waitForTimeout(300);
        expect(await page.evaluate(() => !!document.activeElement?.matches('.image-gallery--open')), `focus not back on the button (focus on ${await focused(page)})`);
        return message;
    });

    await check(page, 'kb-cookie-settings', 'Cookie-Einstellungen per Tastatur (Dialog, Auswahl)', async () => {
        await page.goto(url('/'));
        await settle(page);
        if (!(await page.locator('#cookie-consent').count())) {
            throw new Skip('no cookie settings');
        }
        const service = page.locator('.entry--service-toggle').first();
        const openSettings = async () => {
            await service.focus();
            await page.evaluate(() => window.openCookieConsentManager());
            await page.locator('#cookie-consent.is--open').waitFor({ state: 'visible', timeout: 5000 });
        };
        await openSettings();
        await page.waitForTimeout(700);
        await scan(page, 'cookie-settings', 'Cookie-Einstellungen (geöffnet)');
        await tabTo(page, () => !!document.activeElement?.matches('#cookie-consent input[type="checkbox"]'), 20);
        const state = () => page.evaluate(() => document.activeElement.checked);
        const before = await state();
        await page.keyboard.press('Space');
        expect(await state() !== before, 'Space does not change the choice');
        await page.keyboard.press('Space');
        await page.keyboard.press('Escape');
        await page.waitForTimeout(700);
        await openSettings();
        return checkDialog(page, '#cookie-consent.is--open', '.entry--service');
    });

    await check(page, 'kb-compare', 'Artikelvergleich per Tastatur (Ansage, Menü, Dialog, Entfernen)', async () => {
        await page.goto(url(`/shopware.php?sViewport=detail&sArticle=${env('A11Y_CART_ID')}`));
        await settle(page);
        const add = page.locator('.action--compare').first();
        if (!(await add.count())) {
            throw new Skip('comparison switched off');
        }
        await add.focus();
        await page.keyboard.press('Enter');
        const toggle = page.locator('.entry--compare-toggle');
        await toggle.waitFor({ state: 'visible', timeout: 20000 });
        await page.waitForTimeout(1200);
        expect(await liveText() !== '', 'adding is not announced');
        await toggle.focus();
        await page.keyboard.press('Enter');
        expect(await toggle.getAttribute('aria-expanded') === 'true', 'aria-expanded not "true"');
        await tabTo(page, () => !!document.activeElement?.matches('.btn--compare-start'), 10);
        await page.keyboard.press('Enter');
        const dialog = page.locator('.js--modal[role="dialog"]').first();
        await dialog.waitFor({ state: 'visible', timeout: 20000 });
        await page.waitForTimeout(700);
        await scan(page, 'compare', 'Artikelvergleich');
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden', timeout: 5000 });
        await page.waitForTimeout(300);
        expect(await toggle.evaluate((el) => el === document.activeElement), `focus not back on the menu (focus on ${await focused(page)})`);
        await page.keyboard.press('Enter');
        await tabTo(page, () => !!document.activeElement?.matches('.btn--item-delete'), 10);
        expect(await nameOf(page.locator('.btn--item-delete').first()) !== '', 'delete button without name');
        await page.keyboard.press('Enter');
        await toggle.waitFor({ state: 'detached', timeout: 20000 });
        await page.waitForTimeout(300);
        expect(await focused(page) !== 'body', 'focus lost after deleting');
        return await liveText();
    });
    await context.close();

    const reduced = await browser.newContext({ locale: 'de-DE', viewport: { width: 1280, height: 900 }, reducedMotion: 'reduce' });
    const reducedPage = await reduced.newPage();
    await check(reducedPage, 'kb-reduced-motion', 'Weniger Bewegung: Slider laufen nicht von selbst', async () => {
        await reducedPage.goto(url('/'));
        await settle(reducedPage);
        const buttons = reducedPage.locator('.a11y--pause');
        if (!(await buttons.count())) {
            throw new Skip('no moving slider on the home page');
        }
        expect(await reducedPage.evaluate(() => [...document.querySelectorAll('.a11y--pause')].every((el) => el.classList.contains('is--stopped'))), 'a slider moves on its own');
        return '';
    });
    await reduced.close();

    const small = await browser.newContext({ locale: 'de-DE', viewport: { width: 375, height: 812 }, isMobile: true, hasTouch: true });
    const smallPage = await small.newPage();
    smallPage.setDefaultTimeout(30000);
    await step(smallPage, 'product-mobile', 'Produktseite (mobil)', async () => {
        await smallPage.goto(url(`/shopware.php?sViewport=detail&sArticle=${env('A11Y_CART_ID')}`));
        await scan(smallPage, 'product-mobile', 'Produktseite (mobil)');
    });
    await check(smallPage, 'kb-footer-panels', 'Aufklappbare Bereiche im Fußbereich (mobil, Tastatur)', async () => {
        await smallPage.goto(url('/'));
        await settle(smallPage);
        const headline = smallPage.locator('.footer--column .column--headline').first();
        await headline.focus();
        const before = await headline.getAttribute('aria-expanded');
        expect(await headline.getAttribute('role') === 'button' && before !== null, 'headline is no button with aria-expanded');
        await smallPage.keyboard.press('Enter');
        await smallPage.waitForTimeout(600);
        expect(await headline.getAttribute('aria-expanded') !== before, 'Enter does not open the panel');
        return '';
    });
    await small.close();
}

async function reflowChecks(browser) {
    // WCAG 1.4.10: 320 CSS px width (400 % zoom of 1280 px) without horizontal scrolling.
    const context = await browser.newContext({ locale: 'de-DE', viewport: { width: 320, height: 640 } });
    const page = await context.newPage();
    page.setDefaultTimeout(30000);
    const targets = [
        ['home', '/'],
        ['category', `/shopware.php?sViewport=cat&sCategory=${env('A11Y_CATEGORY_ID')}`],
        ['product', `/shopware.php?sViewport=detail&sArticle=${env('A11Y_VARIANT_ID')}`],
        ['account', '/account'],
        ['contact', `/shopware.php?sViewport=forms&sFid=${env('A11Y_FORM_ID')}`],
    ];
    for (const [key, path] of targets) {
        await check(page, `reflow-${key}`, `Reflow 320 px: ${path}`, async () => {
            await page.goto(url(path));
            await settle(page);
            const result = await page.evaluate(() => {
                const width = document.documentElement.clientWidth;
                const scroll = document.documentElement.scrollWidth;
                const wide = [...document.querySelectorAll('body *')].filter((el) => {
                    const r = el.getBoundingClientRect();
                    const style = window.getComputedStyle(el);
                    return r.width > 0 && r.right > width + 1 && style.position !== 'fixed' && style.visibility !== 'hidden'
                        && !el.closest('.off-canvas, [aria-hidden="true"], .is--hidden');
                }).slice(0, 5).map((el) => `${el.tagName.toLowerCase()}${typeof el.className === 'string' && el.className ? `.${el.className.trim().split(/\s+/)[0]}` : ''}`);
                return { width, scroll, wide };
            });
            expect(result.scroll <= result.width + 1, `horizontal scrolling: ${result.scroll}px content at ${result.width}px (${result.wide.join(', ') || 'element not found'})`);
            return `${result.scroll}px <= ${result.width}px`;
        });
    }
    await context.close();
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
        // The registration leads to payment and shipping first.
        await page.goto(url('/checkout/confirm'));
        await page.locator('#confirm--form').waitFor({ state: 'attached' });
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
    // Only shown if the shop also serves business customers.
    const customerType = form.locator('select[name="register[personal][customer_type]"]');
    if (await customerType.count()) {
        await customerType.selectOption('private');
    }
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
    await Promise.all([
        page.waitForNavigation({ timeout: 30000 }),
        form.locator('.register--submit').click(),
    ]);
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
    // Small viewport: off-canvas navigation instead of the main menu (reflow at 320 px: reflowChecks).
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
    await check(page, 'kb-mobile-menu', 'Mobiles Menü als Dialog (Tastatur)', async () => {
        await page.goto(url('/'));
        await settle(page);
        await page.locator('.entry--menu-left .entry--link, .navigation--entry.entry--menu-left a').first().focus();
        await page.keyboard.press('Enter');
        return checkDialog(page, '.sidebar-main.is--open', '.entry--menu-left');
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
    writeFileSync(join(reportDir, 'report.json'), JSON.stringify({ base, tags, failOn, totals, problems, checks, pages }, null, 2));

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
    lines.push('### Tastatur, Formulare und Reflow');
    lines.push('');
    lines.push('| Prüfung | Ergebnis | Details |');
    lines.push('|---|---|---|');
    for (const c of checks) {
        const status = { ok: 'ok', fail: '**fehlgeschlagen**', skipped: 'übersprungen' }[c.status];
        lines.push(`| ${c.label} | ${status} | ${String(c.detail).replace(/\|/g, '/')} |`);
    }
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
    await keyboardChecks(browser);
    await formChecks(browser);
    await contentChecks(browser);
    await reflowChecks(browser);
} finally {
    await browser.close();
}

const { totals, failing } = writeReport();
console.log(`Totals (rules violated per page, summed): ${JSON.stringify(totals)}`);
for (const { page, v } of failing) {
    console.log(`::error::${page.label}: ${v.impact} ${v.id} – ${v.help} (${v.nodes.length} element(s), first: ${v.nodes[0]?.target ?? '-'})`);
}
const failedChecks = checks.filter((c) => c.status === 'fail');
console.log(`Keyboard, form and reflow checks: ${checks.filter((c) => c.status === 'ok').length} ok, ${failedChecks.length} failed, ${checks.filter((c) => c.status === 'skipped').length} skipped`);
if (failing.length > 0 || problems.length > 0 || failedChecks.length > 0) {
    process.exit(1);
}
console.log('No violations with impact ' + failOn.join(', ') + '.');
