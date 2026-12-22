// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Text snippets: areas, hints, changes to send, errors at the right field, and saving on the page of the list.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError, type Problem } from '../src/api/client';
import type { SnippetText } from '../src/api/types/snippets';
import texts from '../src/features/snippets/i18n';
import module from '../src/features/snippets/module';
import { areaKey, areaTree, changedValues, entryOfRow, exportPath, NAMED_AREAS, namedArea, placeholders, type TextEntry, textHints, valueErrors } from '../src/features/snippets/snippets';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const ask = vi.hoisted(() => vi.fn<() => Promise<boolean>>());
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => ask }));

const BASE = { shopId: 1, localeId: 1 };
const ENGLISH = { shopId: 1, localeId: 2 };
const row: SnippetText = {
  id: 7, namespace: 'frontend/checkout/cart', name: 'CartTitle', text: 'Warenkorb', own: null, inherited: 'Warenkorb', empty: false, translated: false, customized: false,
  source: BASE, updated: null, changed: 'h:none',
};

function entry(values: Partial<TextEntry>): TextEntry {
  return { ...entryOfRow(row, ENGLISH, 'Titel', BASE), ...values };
}

describe('text snippets', () => {
  it('builds the tree of areas, shop first and backend last', () => {
    const tree = areaTree([
      { namespace: 'backend/article/view', count: 3 }, { namespace: 'frontend', count: 1 }, { namespace: 'Frontend/checkout', count: 2 },
      { namespace: 'frontend/checkout/cart', count: 4 }, { namespace: 'my_plugin/main', count: 5 }, { namespace: '', count: 1 },
    ], (_namespace, part) => part);
    const first = tree.get('') ?? [];
    expect(first.map((node) => [node.name, node.count, node.childCount])).toEqual([['frontend', 7, 1], ['my_plugin', 5, 1], ['backend', 3, 1]]);
    expect(tree.get('frontend/checkout')?.map((node) => [node.namespace, node.count])).toEqual([['frontend/checkout/cart', 4]]);
    const ids = [...tree.values()].flat().map((node) => node.id);
    expect(new Set(ids).size).toBe(ids.length);
  });

  it('knows a name for every named area', () => {
    expect(namedArea('frontend/checkout/cart_item')).toBe('frontend/checkout');
    expect(namedArea('frontend/something/else')).toBe('frontend');
    expect(namedArea('my_plugin/main')).toBeNull();
    expect(NAMED_AREAS.map(areaKey).sort()).toEqual(Object.keys(texts.de.snippets.area).sort());
  });

  it('warns about missing placeholders and characters that break the classic backend', () => {
    expect(placeholders('{$sName|escape}: %s von [0] {if $a}x{/if}')).toEqual(['{$sName|escape}', '%s', '[0]']);
    expect(placeholders('100 % sicher')).toEqual([]);
    expect(textHints('frontend/a', 'Hallo', 'Hallo {$name}')).toEqual([{ code: 'placeholders', names: '{$name}' }]);
    expect(textHints('frontend/a', "It's\nfine", 'x')).toEqual([]);
    expect(textHints('backend/a', "It's\nfine", 'x').map((hint) => hint.code)).toEqual(['quote', 'lineBreak']);
    expect(textHints('backend/a', String.raw`It\'s`, 'x')).toEqual([]);
    expect(textHints('backend/a', '', '{$name}')).toEqual([]);
  });

  it('sends only changed texts; an empty field goes back to the default text', () => {
    const entries = [entry({ own: 'Cart' }), entry({ own: 'Cart', changed: 'h:1' }), entry({ own: null }), entry({ ...BASE, own: 'Warenkorb', base: true })];
    const values = changedValues(entries, ['Cart', '', 'Basket', '']);
    expect(values.map(({ index, value }) => [index, value.text])).toEqual([[1, null], [2, 'Basket'], [3, '']]);
    expect(values[0]?.value).toEqual({ namespace: row.namespace, name: row.name, ...ENGLISH, text: null, changed: 'h:1' });
  });

  it('finds the field of an error', () => {
    const errors = valueErrors({
      type: '', title: '', status: 422, code: 'template_error', errors: [{ field: 'items.1.text', code: 'template' }, { field: 'items.3.text', code: 'length' }],
      templateErrors: [{ field: 'items.1.text', code: 'syntax', line: 2, message: 'Unclosed' }],
    } as Problem);
    expect([...errors]).toEqual([[1, { code: 'template', line: 2, message: 'Unclosed' }], [3, { code: 'length', line: null, message: null }]]);
  });

  it('builds the address of the export', () => {
    expect(exportPath({ format: 'csv', sets: ['1-1', '2-2'], namespace: 'frontend/a', customized: true })).toBe('/snippets/export?format=csv&sets%5B%5D=1-1&sets%5B%5D=2-2&namespace=frontend%2Fa&customized=1');
    expect(exportPath({ format: 'xlsx', sets: [], namespace: null, customized: false })).toBe('/snippets/export?format=xlsx');
  });

  it('replaces the classic module', () => {
    expect(module.classicPages).toEqual([{ controller: 'Snippet', action: 'Index', route: 'snippets' }]);
  });
});

const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element,
  createText: element,
  createComment: element,
  setText: () => undefined,
  setElementText: () => undefined,
  insert: () => undefined,
  remove: () => undefined,
  parentNode: element,
  nextSibling: () => null,
  patchProp: () => undefined,
});

interface PageState {
  set: { shopId: number } | null;
  text: string;
  editing: number | null;
  message: string | null;
  conflict: boolean;
  messages: Array<{ type: string }>;
  edit: (item: SnippetText) => Promise<void>;
  choose: (change: () => void) => Promise<void>;
  cancelEdit: () => void;
  saveEdit: (force?: boolean) => Promise<void>;
  fieldErrors: (index: number) => string[];
}

describe('editing in the list', () => {
  // the first import of the page takes long on a busy machine and does not count for the test
  beforeAll(async () => {
    await import('../src/features/snippets/SnippetsView.vue');
  }, 60000);
  beforeEach(async () => {
    setActivePinia(createPinia());
    i18n.global.locale.value = 'de';
    await loadModuleMessages('snippets');
    vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
  });
  afterEach(() => vi.unstubAllGlobals());

  it('saves only a changed text, shows mistakes at the field and asks before overwriting', async () => {
    const put = vi.fn();
    const get = vi.fn().mockResolvedValue({ sets: [{ ...ENGLISH, shop: 'Demo', locale: 'en_GB', language: 'Englisch', shopLanguage: true }], base: BASE, maxText: 1000 });
    useSessionStore().use({ get, put } as unknown as AdminApiClient);
    const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
    await router.push('/snippets');
    const app = createApp({ render: () => h(RouterView) });
    app.config.warnHandler = () => undefined;
    app.provide(ssrContextKey, {});
    app.use(router).use(i18n).mount(element());
    const state = (): PageState => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: PageState }).setupState;
    await vi.waitFor(() => expect(state().set?.shopId).toBe(1));

    // the text of another language left as it is does not become a translation
    await state().edit(row);
    expect(state().text).toBe('Warenkorb');
    await state().saveEdit();
    expect(put).not.toHaveBeenCalled();
    expect(state().editing).toBeNull();

    await state().edit(row);
    state().text = 'Cart {$x';
    put.mockRejectedValueOnce(new ApiError({
      type: '', title: '', status: 422, code: 'template_error', errors: [{ field: 'items.0.text', code: 'template' }],
      templateErrors: [{ field: 'items.0.text', code: 'syntax', line: 1, message: 'Unclosed' }],
    } as Problem));
    await state().saveEdit();
    expect(state().fieldErrors(0)).toHaveLength(2);
    expect(state().editing).toBe(7);

    state().text = 'Cart';
    put.mockRejectedValueOnce(new ApiError({ type: '', title: '', status: 409, code: 'changed' } as Problem));
    await state().saveEdit();
    expect(state().conflict).toBe(true);

    put.mockResolvedValueOnce({ saved: 1, removed: 0, unchanged: 0, cachesCleared: false });
    await state().saveEdit(true);
    expect(put).toHaveBeenLastCalledWith('/snippets/values', { items: [{ namespace: row.namespace, name: row.name, ...ENGLISH, text: 'Cart', changed: 'h:none' }], force: true });
    expect(state().editing).toBeNull();
    expect(state().messages[0]?.type).toBe('warning');

    // another area asks before typed text is lost
    await state().edit(row);
    state().text = 'Typed';
    const change = vi.fn();
    ask.mockResolvedValueOnce(false);
    await state().choose(change);
    expect([change.mock.calls.length, state().editing, state().text]).toEqual([0, 7, 'Typed']);
    ask.mockResolvedValueOnce(true);
    await state().choose(change);
    expect(ask).toHaveBeenCalledTimes(2);
    expect([change.mock.calls.length, state().editing]).toEqual([1, null]);

    // the keyboard goes on at the text after the field is closed
    const focus = vi.fn();
    const getElementById = vi.fn(() => ({ focus }));
    vi.stubGlobal('document', { getElementById });
    await state().edit(row);
    state().cancelEdit();
    await vi.waitFor(() => expect(focus).toHaveBeenCalledTimes(1));
    expect(getElementById).toHaveBeenCalledWith('snippet-text-button-7');
    app.unmount();
  }, 20000);
});
