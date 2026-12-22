// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, nextTick, ref } from 'vue';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { SitemapCustomUrl, SitemapShop } from '../src/api/types/caches';
import type { FieldGroup } from '../src/api/types/common';
import type { SettingsField } from '../src/api/types/settings';
import { ALL_CACHES, askToClearCaches, clearErrorMessage, clearQuestion, clearRequested, clearResultMessage, SHOP_CACHES } from '../src/clearCaches';
import {
  changedRules, customUrlItems, exceptionInput, exceptionRule, EXCLUSION_TYPES, exclusionItems, foreignHost, FREQUENCIES, incompleteExclusions, KNOWN_PAGES, liveFields, newCustomUrl, newExclusion,
  pageFields, pageGroups, pageKey, PRIORITIES, rowErrors, timeInput, timeRule,
} from '../src/features/caches/caches';
import texts from '../src/features/caches/i18n';
import { useSitemapList } from '../src/features/caches/useSitemapList';
import { i18n } from '../src/i18n';
import shared from '../src/i18n/shared';
import { pressedLetter } from '../src/shortcuts';
import { useSessionStore } from '../src/stores/session';

/** Shows nothing: only the state of setup() is used */
const { createApp } = createRenderer<object, object>({
  createElement: () => ({}),
  createText: () => ({}),
  createComment: () => ({}),
  setText: () => undefined,
  setElementText: () => undefined,
  insert: () => undefined,
  remove: () => undefined,
  parentNode: () => null,
  nextSibling: () => null,
  patchProp: () => undefined,
});

function press(changes: Partial<KeyboardEvent> & { altGraph?: boolean } = {}): Parameters<typeof pressedLetter>[0] {
  const { altGraph = false, ...rest } = changes;
  return { altKey: true, ctrlKey: true, metaKey: false, shiftKey: false, repeat: false, key: 'x', code: 'KeyX', getModifierState: () => altGraph, ...rest };
}

function keys(value: unknown, prefix = ''): string[] {
  return typeof value === 'object' && value !== null ? Object.entries(value).flatMap(([key, child]) => keys(child, `${prefix}.${key}`)) : [prefix];
}

describe('clearing caches from any page', () => {
  it('reacts to Ctrl+Alt+letter only', () => {
    expect(pressedLetter(press())).toBe('x');
    expect(pressedLetter(press({ key: '≈' }))).toBe('x');
    expect(pressedLetter(press({ altGraph: true }))).toBeNull();
    expect(pressedLetter(press({ altKey: false }))).toBeNull();
    expect(pressedLetter(press({ repeat: true }))).toBeNull();
    // Dvorak: the key at the place of X types a Q
    expect(pressedLetter(press({ key: 'q' }))).toBe('q');
  });

  it('asks once and passes the answer on', async () => {
    expect(clearRequested.value).toBe(false);
    const first = askToClearCaches();
    const second = askToClearCaches(['theme']);
    expect(second).toBe(first);
    expect(clearRequested.value).toBe(true);
    expect(clearQuestion.value?.caches).toEqual(SHOP_CACHES);
    clearQuestion.value?.answer(true);
    await expect(first).resolves.toBe(true);
    expect(clearQuestion.value).toBeNull();

    const third = askToClearCaches(['theme']);
    expect(clearQuestion.value?.caches).toEqual(['theme']);
    clearQuestion.value?.answer(false);
    await expect(third).resolves.toBe(false);
  });

  it('explains the result', () => {
    expect(clearResultMessage({ cleared: ['config'], failed: [] })).toMatchObject({ type: 'success', text: 'clearCaches.done' });
    expect(clearResultMessage({ cleared: ['config'], failed: ['http'] })).toEqual({ type: 'warning', text: 'clearCaches.partly', failed: ['http'] });
    expect(clearResultMessage({ cleared: [], failed: ['http'] }).type).toBe('error');
    const problem = (status: number): ApiError => new ApiError({ type: 'about:blank', title: '', status });
    expect(clearErrorMessage(problem(409)).text).toBe('clearCaches.busy');
    expect(clearErrorMessage(problem(403)).text).toBe('clearCaches.forbidden');
    expect(clearErrorMessage(problem(0)).text).toBe('clearCaches.offline');
    expect(clearErrorMessage(new Error('x')).text).toBe('clearCaches.failed');
  });

  it('has a name and an explanation for every cache', () => {
    expect(Object.keys(shared.de.clearCaches.name)).toEqual([...ALL_CACHES]);
    expect(Object.keys(texts.de.caches.clear.info)).toEqual([...ALL_CACHES]);
  });
});

describe('texts', () => {
  it('has the same keys in German and English', () => {
    expect(keys(texts.en)).toEqual(keys(texts.de));
  });

  it('names every page, kind and frequency', () => {
    expect(Object.keys(texts.de.caches.page).sort()).toEqual(KNOWN_PAGES.map((page) => page.replace('/', '_')).sort());
    expect(Object.keys(texts.de.caches.sitemap.type)).toEqual([...EXCLUSION_TYPES, 'other']);
    expect(Object.keys(texts.de.caches.sitemap.frequency)).toEqual([...FREQUENCIES]);
  });
});

describe('performance settings', () => {
  const group = (name: string): FieldGroup => ({ name, label: name, help: null, collapsed: false });
  const field = (name: string, groupName: string): SettingsField => ({ name, label: name, group: groupName }) as SettingsField;

  it('splits the settings between the two pages', () => {
    const groups = [group('seo'), group('sitemap')];
    const fields = [field('routercache', 'seo'), field('sitemapRefreshTime', 'sitemap')];
    expect(pageGroups(groups, 'performance').map((entry) => entry.name)).toEqual(['seo']);
    expect(pageGroups(groups, 'sitemap').map((entry) => entry.name)).toEqual(['sitemap']);
    expect(pageFields(fields, 'sitemap').map((entry) => entry.name)).toEqual(['sitemapRefreshTime']);
  });

  it('warns about calculations during page views', () => {
    const fields = [field('seoRefreshStrategy', 'seo'), field('searchRefreshStrategy', 'search'), field('cachesearch', 'search')];
    expect(liveFields(fields, { seoRefreshStrategy: 3, searchRefreshStrategy: 2, cachesearch: 3 })).toEqual(['seoRefreshStrategy']);
  });

  it('shows cache times in the largest whole unit and keeps invalid ones', () => {
    expect(timeInput({ page: 'a/b', seconds: 14400 })).toEqual({ page: 'a/b', amount: '4', unit: 3600 });
    expect(timeInput({ page: 'a/b', seconds: 90 })).toEqual({ page: 'a/b', amount: '90', unit: 1 });
    expect(timeInput({ page: 'a/b', seconds: 0 })).toEqual({ page: 'a/b', amount: '0', unit: 1 });
    expect(timeInput({ page: 'a/b', seconds: null }).amount).toBe('');
    for (const seconds of [0, 1, 59, 60, 61, 3600, 5400, 14400]) {
      expect(timeRule(timeInput({ page: 'a/b', seconds })).seconds).toBe(seconds);
    }
    expect(timeRule({ page: ' a/b ', amount: '1,5', unit: 60 })).toEqual({ page: 'a/b', seconds: null });
  });

  it('sends only the changed list of rules', () => {
    const before = { cacheTimes: [{ page: 'frontend/index', seconds: null }], cacheExceptions: [{ page: 'frontend/detail', tags: ['price', 'x'] }] };
    const times = before.cacheTimes.map(timeInput);
    const exceptions = before.cacheExceptions.map(exceptionInput);
    expect(changedRules(before, times, exceptions)).toEqual({});
    expect(changedRules(before, times, [])).toEqual({ cacheExceptions: [] });
    expect(changedRules(before, [{ page: 'frontend/index', amount: '2', unit: 60 }], exceptions)).toEqual({ cacheTimes: [{ page: 'frontend/index', seconds: 120 }] });
    expect(exceptionRule({ page: 'a/b', tags: 'price,  checkout ,' }).tags).toEqual(['price', 'checkout']);
  });

  it('finds the names of pages and the errors of rows', () => {
    expect(pageKey('widgets/lastarticles')).toBe('caches.page.widgets_lastArticles');
    expect(pageKey('frontend/myplugin')).toBeNull();
    const errors = [{ field: 'cacheTimes.2.page', code: 'invalid' }, { field: 'cacheTimes.3', code: 'type' }, { field: 'cacheTimes', code: 'too_many' }, { field: 'cacheExceptions.0.tags', code: 'invalid' }];
    expect(rowErrors(errors, 'cacheTimes')).toEqual({ '2.page': 'invalid', '3.': 'type', '': 'too_many' });
  });
});

describe('sitemap', () => {
  const shops: SitemapShop[] = [
    { shopId: 1, name: 'A', url: 'https://shop.example/sitemap_index.xml', files: 1, generatedAt: null },
    { shopId: 2, name: 'B', url: 'https://other.example/en/sitemap_index.xml', files: 0, generatedAt: null },
  ];

  it('recognises addresses of another domain', () => {
    expect(foreignHost('https://SHOP.example/x', 1, shops)).toBe(false);
    expect(foreignHost('https://other.example/x', 1, shops)).toBe(true);
    expect(foreignHost('https://other.example/x', null, shops)).toBe(false);
    expect(foreignHost('https://elsewhere.example', null, shops)).toBe(true);
    expect(foreignHost('https://', null, shops)).toBe(false);
    expect(foreignHost('https://elsewhere.example', null, [])).toBe(false);
  });

  it('sends the own entries without those of plugins', () => {
    expect(customUrlItems([{ ...newCustomUrl(), url: ' https://shop.example/a ' }, { ...newCustomUrl(), locked: true }])).toEqual([{ url: 'https://shop.example/a', priority: 0.5, changeFrequency: 'weekly', lastModified: null, shopId: null }]);
    expect(exclusionItems([{ ...newExclusion(), all: true, recordIds: [5] }])).toEqual([{ type: 'article', all: true, recordIds: [], shopId: null }]);
    expect(PRIORITIES).toContain(0.3);
  });

  it('does not send an exclusion without a choice', () => {
    expect(incompleteExclusions([{ ...newExclusion(), locked: true }, { ...newExclusion(), all: true }, newExclusion(), { ...newExclusion(), recordIds: [1] }])).toEqual([1]);
  });
});

describe('list of the sitemap', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
  });

  it('keeps the entries of plugins out of the form and notices changes', async () => {
    const plugin: SitemapCustomUrl = { ...newCustomUrl(), url: 'https://shop.example/plugin', locked: true };
    const own: SitemapCustomUrl = { ...newCustomUrl(), url: 'https://shop.example/own' };
    const put = vi.fn().mockResolvedValue({ changed: 'h:2', items: [plugin, own] });
    useSessionStore().use({ get: vi.fn().mockResolvedValue({ changed: 'h:1', items: [plugin, own] }), put } as unknown as AdminApiClient);
    const dirty = ref(false);
    let list: ReturnType<typeof useSitemapList<SitemapCustomUrl>> | undefined;
    const app = createApp({
      setup() {
        list = useSitemapList<SitemapCustomUrl>({ path: '/sitemap/custom-urls', create: newCustomUrl, body: customUrlItems, dirty, root: ref(null) });
        return () => null;
      },
    });
    app.use(i18n).mount({});
    if (!list) {
      throw new Error('no list');
    }
    await list.load();
    await nextTick();
    expect(list.rows.value.map((row) => row.url)).toEqual([own.url]);
    expect(list.locked.value).toHaveLength(1);
    expect(dirty.value).toBe(false);
    list.add();
    await nextTick();
    expect(dirty.value).toBe(true);
    list.remove(1);
    await nextTick();
    expect(dirty.value).toBe(false);
    await list.save();
    expect(put).toHaveBeenCalledWith('/sitemap/custom-urls', expect.objectContaining({ changed: 'h:1', items: customUrlItems([own]) }));
    app.unmount();
  });
});
