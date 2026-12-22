// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts of the shared components: same keys in both languages, no clash with the shell and the modules, and every
// component finds the texts it uses (sharedComponent() loads them on pages that do not list them).
import { describe, expect, it } from 'vitest';
import { i18n, loadExportMessages, loadSharedMessages } from '../src/i18n';
import de from '../src/i18n/de';
import filterBuilder from '../src/i18n/filterBuilder';
import shared from '../src/i18n/shared';
import { MODULES } from '../src/modules';

function flatten(value: unknown, prefix = ''): Map<string, unknown> {
  if (typeof value !== 'object' || value === null) {
    return new Map([[prefix, value]]);
  }
  return new Map(Object.entries(value).flatMap(([key, child]) => [...flatten(child, prefix === '' ? key : `${prefix}.${key}`)]));
}
const sources = import.meta.glob<string>(['../src/components/*.vue', '../src/composables/*.ts'], { eager: true, query: '?raw', import: 'default' });

describe('texts of the shared components', () => {
  it('has the same keys in German and English', () => {
    expect([...flatten(shared.en).keys()].sort()).toEqual([...flatten(shared.de).keys()].sort());
  });

  it('does not replace texts of the shell or of a module', async () => {
    const own = flatten(shared.de);
    const others = [de, ...(await Promise.all(MODULES.flatMap((module) => (module.messages ?? []).map((load) => load())))).map((file) => file.default.de), ...MODULES.map((module) => module.navTexts?.de ?? {})];
    for (const texts of others) {
      for (const [key, text] of flatten(texts)) {
        expect(own.get(key) ?? text, key).toBe(text);
      }
    }
  });

  // only literals in quotes or backticks that are passed to t(): props and variables may have the same name as a section
  it('gives every component the texts it uses', () => {
    const known = new Set([...flatten(de).keys(), ...flatten(shared.de).keys(), ...flatten(filterBuilder.de).keys()]);
    const missing: string[] = [];
    for (const [file, source] of Object.entries(sources)) {
      for (const [, key] of source.matchAll(/(?:\bt\(|[?:] )['"`]([a-zA-Z]+\.[a-zA-Z][a-zA-Z0-9_.]*)['"`]/g)) {
        if (new RegExp(`^(${Object.keys({ ...shared.de, ...de }).join('|')})\\.`).test(key ?? '') && !known.has(key ?? '')) {
          missing.push(`${file}: ${key}`);
        }
      }
    }
    expect(missing).toEqual([]);
  });

  it('loads the texts of the export button without the module', async () => {
    await loadExportMessages();
    const used = [...(sources['../src/components/ListExportButton.vue'] ?? '').matchAll(/\bt\('([a-zA-Z.]+)'/g)].map(([, key]) => key ?? '');
    expect(used.length).toBeGreaterThan(5);
    for (const key of used) {
      expect(i18n.global.te(key, 'de'), key).toBe(true);
      expect(i18n.global.te(key, 'en'), key).toBe(true);
    }
  });

  it('finds names with hyphens and digits', async () => {
    await loadSharedMessages();
    i18n.global.locale.value = 'de';
    expect(i18n.global.t('entity.type.customer-group')).toBe('Kundengruppe');
    expect(i18n.global.t('dateRange.preset.7d')).toBe('Letzte 7 Tage');
    expect(i18n.global.te('usage.type.payment-method')).toBe(true);
    expect(i18n.global.t('entity.forbidden', 3)).toBe('Gewählt: 3 Einträge. Dir fehlt das Recht, sie anzuzeigen.');
  });
});
