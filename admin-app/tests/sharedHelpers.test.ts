// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Helpers of the shared components: labels of records, files, ranges, translations, code and preview.
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { Medium, Shop, TranslationData } from '../src/api/types/common';
import { indent, insertText, newLine, offsetOfLine, outdent, positionOf, type TextEdit, variableGroups } from '../src/code';
import { entitySearchPath, EntityResolver } from '../src/composables/useEntityLabels';
import { filterShops, shopTitle, shopTitleOf, useShops } from '../src/composables/useShops';
import { matchingPreset, presetRange, rangeProblem } from '../src/dates';
import { addValues, isExternalAddress, mediaPath, mediumValue, previewSrc, resolveMedia } from '../src/media';
import { hasExternalContent, previewDocument } from '../src/preview';
import { useSessionStore } from '../src/stores/session';
import { inheritedValue, translationChanges, translationEdit } from '../src/translations';
import entities from './fixtures/shared/entity-resolve.json';
import mediaList from './fixtures/shared/media-list.json';
import resolved from './fixtures/shared/media-resolve.json';
import shops from './fixtures/shared/shops.json';
import translation from './fixtures/shared/translations-shop.json';

describe('labels of records', () => {
  it('collects the requests of a page', async () => {
    const get = vi.fn().mockResolvedValue(entities);
    const resolver = new EntityResolver(() => ({ get }), () => Promise.resolve());
    const [first, second] = await Promise.all([resolver.resolve('article', 'id', [17]), resolver.resolve('article', 'id', [17, 4711])]);
    expect(get).toHaveBeenCalledTimes(1);
    expect(get).toHaveBeenCalledWith('/entities/article?ids%5B%5D=17&ids%5B%5D=4711');
    expect(first.items.get(17)!.label).toBe('Strandtuch Ibiza');
    expect(second.items.has(4711)).toBe(false);
    await resolver.resolve('article', 'number', ['SW1']);
    expect(get).toHaveBeenLastCalledWith('/entities/article?ids%5B%5D=SW1&key=number');
  });

  it('asks for at most 100 at once', async () => {
    const get = vi.fn().mockResolvedValue({ data: [], missing: [] });
    await new EntityResolver(() => ({ get }), () => Promise.resolve()).resolve('article', 'id', Array.from({ length: 230 }, (_item, index) => index));
    expect(get).toHaveBeenCalledTimes(3);
  });

  it('reports a missing right and passes on other errors', async () => {
    const failing = (status: number): EntityResolver => new EntityResolver(() => ({ get: () => Promise.reject(new ApiError({ type: '', title: 'x', status })) }), () => Promise.resolve());
    expect((await failing(403).resolve('customer', 'id', [1])).forbidden).toBe(true);
    await expect(failing(500).resolve('customer', 'id', [1])).rejects.toThrow();
  });

  it('builds the path of the search', () => {
    expect(entitySearchPath('article', { text: ' tuch ', key: 'number', filter: { active: true } })).toBe('/entities/article?limit=25&q=tuch&key=number&filter%5Bactive%5D%5Beq%5D=true');
  });
});

describe('files', () => {
  const medium = mediaList.data[0] as Medium;

  it('filters by album and kind', () => {
    const query = new URLSearchParams(mediaPath({ page: 2, limit: 24, search: 'tuch', albumId: -1, accept: 'image' }).split('?')[1]);
    expect(Object.fromEntries(query)).toEqual({ limit: '24', page: '2', q: 'tuch', 'filter[albumId][eq]': '-1', 'filter[type][eq]': 'IMAGE' });
    expect(mediaPath({ page: 1, limit: 24, search: '', albumId: null, accept: 'any' })).toBe('/media?limit=24&page=1');
  });

  it('resolves stored paths in parts of 20 and never asks for unusable values', async () => {
    const get = vi.fn().mockResolvedValue(resolved);
    const found = await resolveMedia({ get }, ['media/image/strandtuch.jpg', 'media/image/alt.jpg', 'x'.repeat(501), ''], 'path');
    expect([...found.keys()]).toEqual(['media/image/strandtuch.jpg']);
    expect(get).toHaveBeenCalledTimes(1);
    await resolveMedia({ get }, Array.from({ length: 45 }, (_item, index) => `media/${index}`), 'path');
    expect(get).toHaveBeenCalledTimes(4);
  });

  it('knows value and preview of a file', () => {
    expect([mediumValue(medium, 'id'), mediumValue(medium, 'path')]).toEqual([512, 'media/image/strandtuch.jpg']);
    expect(previewSrc('/shop', medium)).toBe('/shop/media/image/ef/01/strandtuch_140x140.jpg');
    expect(previewSrc('', { type: 'PDF', path: 'media/pdf/a.pdf', previewPath: null })).toBeNull();
  });

  it('accepts only web addresses', () => {
    expect(['https://example.com/a.png', 'http://example.com/a'].every(isExternalAddress)).toBe(true);
    expect(['javascript:alert(1)', '//example.com/a', 'data:image/png;base64,x', 'https://a b', 'https://', 'media/image/a.png'].some(isExternalAddress)).toBe(false);
  });

  it('adds each value once up to the limit and never drops present ones', () => {
    expect(addValues([1, 2], [2, 3, 4], 3)).toEqual([1, 2, 3]);
    expect(addValues([1, 2, 3], [4], 2)).toEqual([1, 2, 3]);
  });
});

describe('ranges of days', () => {
  const today = new Date(2026, 2, 31);

  it('knows the presets', () => {
    expect(presetRange('7d', today)).toEqual({ from: '2026-03-25', to: '2026-03-31' });
    expect(presetRange('lastMonth', today)).toEqual({ from: '2026-02-01', to: '2026-02-28' });
    expect(presetRange('lastYear', today)).toEqual({ from: '2025-01-01', to: '2025-12-31' });
    expect(matchingPreset({ from: '2026-03-01', to: '2026-03-31' }, ['7d', 'month'], today)).toBe('month');
    expect(matchingPreset({ from: '2026-03-02', to: null }, ['month'], today)).toBeNull();
  });

  it('finds wrong ranges', () => {
    expect(rangeProblem({ from: '2026-02-01', to: '2026-01-01' })).toBe('order');
    expect(rangeProblem({ from: null, to: '2026-04-01' }, '2026-03-31')).toBe('max');
    expect(rangeProblem({ from: '2026-01-01', to: null })).toBeNull();
  });
});

describe('translations', () => {
  const data = translation as TranslationData;

  it('sends only changed fields, emptied ones as null', () => {
    const edit = translationEdit(data);
    expect(translationChanges(data, edit)).toBeNull();
    edit.values.metaTitle = '';
    expect(translationChanges(data, edit)).toBeNull();
    edit.values.description = '';
    edit.attributes.attr1 = 'Note';
    expect(translationChanges(data, edit)).toEqual({ values: { description: null }, attributes: { attr1: 'Note' } });
  });

  it('keeps false and 0 as translations', () => {
    const flags: TranslationData = { ...data, values: { active: { original: true, fallback: null, value: null } }, attributes: {} };
    expect(translationChanges(flags, { values: { active: false }, attributes: {} })).toEqual({ values: { active: false } });
    expect(inheritedValue({ original: 'a', fallback: 'b', value: null })).toBe('b');
  });
});

describe('shops', () => {
  it('filters and names them', () => {
    const list = shops.data as Shop[];
    expect(filterShops(list, { mainOnly: true }).map((shop) => shop.id)).toEqual([1]);
    expect(filterShops(list, { excludeDefault: true }).map((shop) => shopTitle(shop, list))).toEqual(['– Hauptshop Englisch']);
  });

  it('says the language once and tells shops of the same name apart', () => {
    const shop = (id: number, name: string, localeName: string): Shop => ({ ...(shops.data as Shop[])[0]!, id, name, localeName, mainId: null });
    const titles = (...list: Shop[]): string[] => list.map((item) => shopTitle(item, list));
    expect(titles(shop(1, 'Deutsch', 'Deutsch (Deutschland)'), shop(2, 'Strandladen', 'Englisch (Vereinigtes Königreich)'))).toEqual(['Deutsch', 'Strandladen (Englisch, Vereinigtes Königreich)']);
    expect(titles(shop(1, 'Deutsch', 'Deutsch (Deutschland)'), shop(2, 'Deutsch', 'Deutsch (Österreich)'))).toEqual(['Deutsch (Deutschland)', 'Deutsch (Österreich)']);
    expect(titles(shop(1, 'Deutsch', 'Deutsch (Deutschland)'), shop(2, 'Deutsch', 'Deutsch (Deutschland)'))).toEqual(['Deutsch (Deutschland), #1', 'Deutsch (Deutschland), #2']);
  });
});

describe('a shop known by its number', () => {
  it('has the title of the shared list, before that its own name', async () => {
    setActivePinia(createPinia());
    useSessionStore().use({ get: () => Promise.resolve(shops) } as unknown as AdminApiClient);
    const english = { id: (shops.data as Shop[]).find((shop) => !shop.default)!.id, name: 'English' };
    expect(shopTitleOf(english)).toBe('English');
    await useShops().reload();
    expect(shopTitleOf(english)).toBe('– Hauptshop Englisch');
    expect(shopTitleOf(english, true)).toBe('Hauptshop Englisch');
    expect(shopTitleOf({ id: 999, name: 'Anderer' })).toBe('Anderer');
  });
});

describe('code', () => {
  const run = (text: string, edit: TextEdit | null): string => (edit === null ? text : text.slice(0, edit.start) + edit.text + text.slice(edit.end));

  it('indents a place or the selected lines', () => {
    expect(run('ab', indent('ab', 1, 1))).toBe('a  b');
    expect(run('a\nb\n\nc', indent('a\nb\n\nc', 0, 6))).toBe('  a\n  b\n\n  c');
    expect(run('a\nb\nc', indent('a\nb\nc', 0, 4))).toBe('  a\n  b\nc');
  });

  it('takes the indentation back', () => {
    expect(run('  a\n\tb\nc', outdent('  a\n\tb\nc', 0, 8))).toBe('a\nb\nc');
    expect(outdent('a', 1, 1)).toBeNull();
    expect(outdent('  ab', 3, 3)).toMatchObject({ selectionStart: 1, selectionEnd: 1 });
  });

  it('keeps the indentation in a new line and finds lines', () => {
    expect(run('  a', newLine('  a', 3, 3))).toBe('  a\n  ');
    expect(insertText(1, 2, 'xyz')).toMatchObject({ selectionStart: 4, selectionEnd: 4 });
    expect(positionOf('ab\ncd', 4)).toEqual({ line: 2, column: 2 });
    expect([offsetOfLine('ab\ncd', 2), offsetOfLine('ab\ncd', 9), offsetOfLine('ab', 0)]).toEqual([3, 3, 0]);
  });

  it('groups the variables that match', () => {
    const variables = [{ value: '{$a}', label: 'Name', group: 'Kunde' }, { value: '{$b}', label: 'Nummer', group: 'Bestellung' }];
    expect(variableGroups(variables, 'num')).toEqual([{ group: 'Bestellung', items: [variables[1]] }]);
    expect(variableGroups(variables, '').length).toBe(2);
  });
});

describe('preview', () => {
  it('gives styles the nonce and scripts none', () => {
    const html = previewDocument('<html><head><style type="text/css">a{}</style></head><body><script>x</script></body></html>', 'abc+/=');
    expect(html).toBe('<html><head><base target="_blank"><style nonce="abc+/=" type="text/css">a{}</style></head><body><script>x</script></body></html>');
    expect(previewDocument('<p>x</p>', '"><script>')).toBe('<!doctype html><base target="_blank"><p>x</p>');
  });

  it('knows content of other hosts, but not links', () => {
    const own = 'https://shop.example.com';
    expect(hasExternalContent('<img src="https://cdn.example.org/a.png">', own)).toBe(true);
    expect(hasExternalContent('<td style="background:url(//cdn.example.org/a.png)">', own)).toBe(true);
    expect(hasExternalContent('<img src="https://shop.example.com/a.png"><a href="https://example.org">x</a><img src="/b.png">', own)).toBe(false);
  });
});
