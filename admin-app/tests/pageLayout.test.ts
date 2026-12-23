// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Places that depend on the size of the window: explanations of fields and tables that are too wide. Fields that only show
// their value.
import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { hintPlace } from '../src/hintPlace';
import { markReadonly } from '../src/readonlyControls';
import { areaName, scrollEdge } from '../src/scrollAreas';

describe('explanation of a field', () => {
  const view = { width: 400, height: 600 };
  const text = { width: 300, height: 80 };

  it('opens below the symbol and stays inside the window', () => {
    expect(hintPlace({ left: 20, top: 100, bottom: 130 }, text, view)).toEqual({ left: 20, top: 130 });
    expect(hintPlace({ left: 360, top: 100, bottom: 130 }, text, view)).toEqual({ left: 92, top: 130 });
    expect(hintPlace({ left: 0, top: 100, bottom: 130 }, { width: 500, height: 80 }, view).left).toBe(8);
  });

  it('opens above the symbol at the lower end, if there is room', () => {
    expect(hintPlace({ left: 20, top: 540, bottom: 570 }, text, view).top).toBe(460);
    expect(hintPlace({ left: 20, top: 40, bottom: 70 }, { width: 300, height: 560 }, view).top).toBe(70);
  });
});

describe('switch that only shows its value', () => {
  it('says so to screen readers and writes nothing without a change', () => {
    const attributes = new Map<string, string>();
    let [readonly, writes] = [true, 0];
    const control = {
      closest: () => ({ classList: { contains: () => readonly } }),
      getAttribute: (name: string) => attributes.get(name) ?? null,
      setAttribute: (name: string, value: string) => { writes += 1; attributes.set(name, value); },
      removeAttribute: (name: string) => { writes += 1; attributes.delete(name); },
    } as unknown as Element;
    markReadonly(control);
    markReadonly(control);
    expect([attributes.get('aria-readonly'), writes]).toEqual(['true', 1]);
    readonly = false;
    markReadonly(control);
    markReadonly(control);
    expect([attributes.has('aria-readonly'), writes]).toEqual([false, 2]);
  });
});

describe('table that is too wide', () => {
  it('knows on which side there is more', () => {
    const edge = (scrollLeft: number, scrollWidth = 500): string | null => scrollEdge({ clientWidth: 300, scrollLeft, scrollWidth });
    expect([edge(0), edge(50), edge(200), edge(199.4), edge(0, 300), edge(0, 301)]).toEqual(['start', 'middle', 'end', 'end', null, null]);
  });

  it('has the name of its card without the buttons beside it', () => {
    const heading = (own: string, button: string): unknown => ({
      textContent: own + button,
      cloneNode: () => {
        const copy = { textContent: own + button, querySelectorAll: () => [{ remove: () => { copy.textContent = own; } }] };
        return copy;
      },
    });
    const area = (title: unknown): Element => ({ querySelector: () => null, closest: () => ({ querySelector: () => title }) }) as unknown as Element;
    expect(areaName(area(heading(' Adressen ', 'Adresse hinzufügen')))).toBe('Adressen');
    expect(areaName(area(heading('', 'Nur im Block')))).toBe('Nur im Block');
  });
});

const source = (file: string): string => readFileSync(new URL(`../src/${file}`, import.meta.url), 'utf8');

describe('pages', () => {
  it('keep saving in view on phones', () => {
    const views = ['caches/SitemapExclusions', 'caches/SitemapUrls', 'datev/DatevSettingsView', 'forms/FormNewView', 'mail-log/MailLogSettingsForm', 'not-found-pages/NotFoundSettings', 'settings/SettingsFormView',
      'shops/ShopDetailView', 'stock-notifications/NotificationSettings', 'taxes-customer-groups/TaxDetailView', 'users-roles/RoleView'];
    expect(views.filter((view) => !/class="save-row[ "][\s\S]{0,700}type="submit"/.test(source(`features/${view}.vue`)))).toEqual([]);
  });

  it('leave the archive of a sent newsletter usable although its form is read only', () => {
    const field = /<v-switch v-model="edit\.published"[^>]*>/.exec(source('features/newsletters/NewsletterView.vue'))?.[0];
    expect(field).toContain(':readonly="!canWrite || released"');
    expect(field).toContain(':disabled="!canWrite || released"');
  });

  it('measure the explanation of a field at its full size, also with reduced motion', () => {
    expect(source('components/InfoHint.vue')).toContain('transition-property: none');
  });
});
