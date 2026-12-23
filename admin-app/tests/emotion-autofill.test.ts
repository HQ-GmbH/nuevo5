// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Articles in the free areas of a shopping world: rules without Vue, the preview and what the page saves. No browser and
// no template, see shopFormPage.test.ts.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, effectScope, h, nextTick, shallowRef, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError, type Problem } from '../src/api/client';
import type { AutofillPreview, AutofillPreviewInput, Emotion, EmotionAutofill, EmotionComponent } from '../src/api/types/emotions';
import {
  type AutofillEdit, autofillOverlays, autofillState, blockedBy, defaultAutofill, errorKey, fitted, fixedArticles, lastRow, previewRequest, randomSource, rowsOf, sameAutofill,
} from '../src/features/emotion-autofill/autofill';
import module from '../src/features/emotion-autofill/module';
import { useGridAutofill } from '../src/features/emotion-autofill/useGridAutofill';
import { useAutofillPreview } from '../src/features/emotion-autofill/useAutofillPreview';
import { openEmotion } from '../src/features/emotion-designer/document';
import { hide } from '../src/features/emotion-designer/layout';
import { VIEWS } from '../src/features/emotion-designer/types';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import detail from './fixtures/shared/emotion.json';
import core from './fixtures/shared/emotion-components.json';

const EMOTION = detail as unknown as Emotion;
const CORE = new Map((core as unknown as EmotionComponent[]).map((component) => [component.id, component]));
const STATE = openEmotion(EMOTION, CORE, () => null);
const GRID = { cols: 4, mode: 'fluid' };
const SETTINGS: EmotionAutofill = { ...defaultAutofill(GRID), active: true, sources: [{ type: 'stream', streamId: 5 }] };
const SORTINGS = [{ id: 3, name: 'Alt', active: false, random: false }, { id: 1, name: 'Neu', active: true, random: false }, { id: 2, name: 'Zufall', active: true, random: true }];
const ANSWER: AutofillPreview = {
  shopId: 2,
  reference: 'xl', slots: 2, placed: 1, currency: 'EUR', free: { xs: 0, s: 0, m: 0, l: 0, xl: 1 }, sources: [{ state: 'ok' }],
  items: [{ id: 1, number: 'N5-1', name: 'Rucksack', price: 9, thumbnail: 'media/image/r.jpg', viewports: { xs: at(30), s: at(30), m: at(30), l: at(30), xl: at(1) } }],
};
function at(row: number): { startRow: number; startCol: number; endRow: number; endCol: number } {
  return { startRow: row, startCol: 1, endRow: row, endCol: 1 };
}
const problem = (status: number, more: Partial<Problem> = {}): ApiError => new ApiError({ type: 'about:blank', title: 'x', status, ...more } as Problem);

describe('settings', () => {
  it('start with the presets of the server', () => {
    expect(defaultAutofill(GRID)).toMatchObject({ active: false, rows: 8, onlyAvailable: true, loadMore: false, sources: [] });
    expect(Object.fromEntries(VIEWS.map((view) => [view, defaultAutofill(GRID).tiles[view].cols]))).toEqual({ xs: 4, s: 2, m: 2, l: 1, xl: 1 });
    expect(VIEWS.map((view) => defaultAutofill({ cols: 1, mode: 'rows' }).tiles[view])).toEqual(VIEWS.map(() => ({ cols: 1, rows: 1 })));
  });

  it('fit into a grid that has become smaller, which is no change of the user', () => {
    const wide = { ...SETTINGS, tiles: { ...SETTINGS.tiles, xl: { cols: 4, rows: 3 } } };
    expect(fitted(wide, { cols: 2, mode: 'rows' }).tiles.xl).toEqual({ cols: 2, rows: 1 });
    expect(sameAutofill(autofillState(wide, { cols: 2, mode: 'fluid' }), autofillState(wide, { cols: 2, mode: 'fluid' }))).toBe(true);
    expect(wide.tiles.xl.cols).toBe(4);
  });

  it('notice every change, also of the order of the sources, and none that was taken back', () => {
    const two: AutofillEdit = { ...SETTINGS, sources: [{ type: 'stream', streamId: 5 }, { type: 'category', categoryId: null, sortingId: null }] };
    expect(sameAutofill(two, { ...two, rows: '8' })).toBe(true);
    for (const change of [{ rows: 9 }, { rows: '' }, { active: false }, { loadMore: true }, { sources: [...two.sources].reverse() }, { sources: [two.sources[0]!, { type: 'category' as const, categoryId: null, sortingId: 2 }] }]) {
      expect(sameAutofill(two, { ...two, ...change })).toBe(false);
    }
  });

  it('take only whole rows from 1 to 50', () => {
    expect(['1', 50, '8'].map((rows) => rowsOf({ rows }))).toEqual([1, 50, 8]);
    expect(['', null, 0, 51, '2.5', 'x', ' '].map((rows) => rowsOf({ rows }))).toEqual([null, null, null, null, null, null, null]);
  });

  it('find a random order, also the preset one', () => {
    const category = (sortingId: number | null): { sources: EmotionAutofill['sources'] } => ({ sources: [{ type: 'category', categoryId: 1, sortingId }] });
    expect([randomSource(category(2), SORTINGS), randomSource(category(null), SORTINGS), randomSource(category(9), SORTINGS)]).toEqual([true, false, false]);
    expect(randomSource(category(null), [SORTINGS[2]!])).toBe(true);
  });
});

describe('what the preview is asked', () => {
  it('is nothing as long as something is missing', () => {
    const own: AutofillEdit = { ...SETTINGS, sources: [{ type: 'category', categoryId: null, sortingId: null }] };
    expect([
      blockedBy(null, 'fluid', [3]), blockedBy({ ...SETTINGS, active: false }, 'fluid', [3]), blockedBy(SETTINGS, 'masonry', [3]), blockedBy(SETTINGS, 'example-mosaic', [3]),
      blockedBy({ ...SETTINGS, sources: [] }, 'fluid', [3]), blockedBy(own, 'fluid', []), blockedBy({ ...SETTINGS, rows: '' }, 'fluid', [3]), blockedBy(own, 'fluid', [3]),
    ]).toEqual(['off', 'off', 'masonry', 'mode', 'sources', 'category', 'rows', null]);
  });

  it('names the articles of elements that are visible somewhere', () => {
    expect(fixedArticles(STATE, CORE)).toEqual(expect.arrayContaining(['N5-1001', 'N5-1002']));
    const hidden = hide(STATE.layout, 'e104', VIEWS);
    expect(hidden.ok && fixedArticles({ ...STATE, layout: hidden.layout }, CORE)).not.toContain('N5-1001');
  });

  it('leaves out views that are not stored, as the shop has none either', () => {
    const body = previewRequest(STATE, CORE, { devices: [], categoryIds: [3, 3] }, { ...SETTINGS, rows: '6' }, 1);
    expect(body).toMatchObject({ cols: 4, mode: 'fluid', devices: [0], categoryIds: [3], shopId: 1, autofill: { rows: 6, sources: [{ type: 'stream', streamId: 5 }] } });
    expect(Object.keys(body.elements[0]!.viewports).sort()).toEqual([...VIEWS].sort());
    expect(body.elements[STATE.layout.elements.findIndex(({ key }) => key === 'e107')]).toEqual({ position: { startRow: 6, startCol: 1, endRow: 6, endCol: 1 }, viewports: {} });
  });
});

describe('places in the grid', () => {
  it('are left out where an element was put in the meantime', () => {
    const overlays = autofillOverlays(ANSWER, STATE.layout, (name) => `auto ${name}`);
    // on the desktop a banner is in the first row
    expect(overlays.map(({ view }) => view)).toEqual(['xs', 's', 'm', 'l']);
    expect(overlays[0]).toEqual({ view: 'xs', rect: at(30), label: 'auto Rucksack', name: 'Rucksack', previewPath: 'media/image/r.jpg' });
    expect(lastRow(overlays, STATE.layout, 'xs')).toBe(30);
    expect(autofillOverlays(null, STATE.layout, String)).toEqual([]);
  });
});

describe('texts for refused fields', () => {
  it('are the own ones, else the general ones', () => {
    const known = (key: string): boolean => ['autofill.error.sortingId_option', 'form.error.max'].includes(key);
    expect([
      errorKey({ field: 'autofill.sources.0.sortingId', code: 'option' }, known), errorKey({ field: 'autofill.rows', code: 'max' }, known), errorKey({ field: 'autofill', code: 'x' }, known),
    ]).toEqual(['autofill.error.sortingId_option', 'form.error.max', 'form.error.invalid']);
  });
});

describe('preview', () => {
  const REQUEST: AutofillPreviewInput = { cols: 4, mode: 'fluid', devices: [0], categoryIds: [], autofill: SETTINGS, elements: [], articleNumbers: [], shopId: 1 };

  beforeEach(() => {
    setActivePinia(createPinia());
    vi.useFakeTimers();
  });
  afterEach(() => vi.useRealTimers());

  it('waits for a pause and drops an answer that is out of date', async () => {
    const answers: Array<(answer: AutofillPreview) => void> = [];
    const post = vi.fn(() => new Promise((resolve) => { answers.push(resolve as never); }));
    useSessionStore().use({ post } as unknown as AdminApiClient);
    const request = shallowRef<AutofillPreviewInput | null>(REQUEST);
    const scope = effectScope();
    const { preview, loading } = scope.run(() => useAutofillPreview(() => request.value))!;
    await vi.advanceTimersByTimeAsync(699);
    expect(post).not.toHaveBeenCalled();
    await vi.advanceTimersByTimeAsync(1);
    request.value = { ...REQUEST, cols: 3 };
    await vi.advanceTimersByTimeAsync(700);
    // the same again is no new question
    request.value = { ...REQUEST, cols: 3 };
    await vi.advanceTimersByTimeAsync(2000);
    expect(post.mock.calls.map((call) => (call as unknown as [string, AutofillPreviewInput])[1].cols)).toEqual([4, 3]);
    answers[1]!({ ...ANSWER, slots: 3 });
    answers[0]!({ ...ANSWER, slots: 4 });
    await vi.advanceTimersByTimeAsync(0);
    expect([preview.value?.slots, loading.value]).toEqual([3, false]);
    request.value = null;
    await nextTick();
    expect(preview.value).toBeNull();
    scope.stop();
  });

  it('leaves the shop to the server unless one is assigned or chosen', async () => {
    i18n.global.locale.value = 'de';
    const post = vi.fn().mockResolvedValue(ANSWER);
    const shops = [{ id: 1, name: 'A', active: true, default: true }, { id: 2, name: 'B', active: true, default: false }, { id: 3, name: 'C', active: false, default: false }];
    useSessionStore().use({ post, get: vi.fn().mockResolvedValue({ data: shops }) } as unknown as AdminApiClient);
    const emotion = shallowRef<Emotion>({ ...EMOTION, settings: { ...EMOTION.settings, categoryIds: [3], shopIds: [] } });
    const element = (): object => ({ getRootNode: () => null });
    const { createApp } = createRenderer<object, object>({
      createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined, insert: () => undefined, remove: () => undefined,
      parentNode: element, nextSibling: () => null, patchProp: () => undefined,
    });
    let filling!: ReturnType<typeof useGridAutofill>;
    const app = createApp({ setup: () => {
      filling = useGridAutofill({ emotion: () => emotion.value, state: () => STATE, components: () => CORE, autofill: () => SETTINGS });
      return () => null;
    } });
    app.use(i18n).mount(element());
    const asked = async (): Promise<unknown> => {
      await vi.advanceTimersByTimeAsync(800);
      return (post.mock.lastCall as [string, AutofillPreviewInput])[1].shopId;
    };
    expect([await asked(), filling.shopId.value]).toEqual([null, 2]);
    emotion.value = { ...emotion.value, settings: { ...emotion.value.settings, shopIds: [3, 1] } };
    expect([await asked(), filling.shopId.value]).toEqual([1, 1]);
    filling.shopId.value = 2;
    expect(await asked()).toBe(2);
    app.unmount();
  });

  it('says why there is none', async () => {
    const post = vi.fn();
    useSessionStore().use({ post } as unknown as AdminApiClient);
    const scope = effectScope();
    const { state, errors, reload } = scope.run(() => useAutofillPreview(() => REQUEST))!;
    const found: unknown[] = [];
    for (const error of [problem(403), problem(500), problem(422, { errors: [{ field: 'shopId', code: 'option' }] }), problem(422, { errors: [{ field: 'autofill.rows', code: 'max' }] })]) {
      post.mockRejectedValueOnce(error);
      await reload();
      found.push([state.value, errors.value.length]);
    }
    expect(found).toEqual([['forbidden', 0], ['failed', 0], ['shop', 1], ['refused', 1]]);
    scope.stop();
  });
});

describe('page', () => {
  const element = (): object => ({ getRootNode: () => null });
  const { createApp } = createRenderer<object, object>({
    createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined, insert: () => undefined, remove: () => undefined,
    parentNode: element, nextSibling: () => null, patchProp: () => undefined,
  });
  interface Page { edit: AutofillEdit; dirty: boolean; loading: boolean; message: { type: string } | null; submit: (force?: boolean) => Promise<void>; fieldTexts: (field: string) => string[] }

  const save = (emotion: Emotion) => (_path: string, body: { autofill: EmotionAutofill }): Promise<Emotion> => Promise.resolve({ ...emotion, autofill: body.autofill, changed: 'two' });

  async function open(stored: EmotionAutofill | null): Promise<{ page: Page; put: ReturnType<typeof vi.fn>; close: () => void }> {
    const emotion = { ...structuredClone(EMOTION), autofill: stored, changed: 'one' };
    const get = vi.fn((path: string) => Promise.resolve(structuredClone(({ '/emotions/12': emotion, '/emotions/components': { data: core }, '/emotions/form-options': { sortings: SORTINGS } } as Record<string, unknown>)[path] ?? { data: [], missing: [] })));
    const put = vi.fn(save(emotion));
    useSessionStore().use({ get, put, post: vi.fn().mockResolvedValue(ANSWER) } as unknown as AdminApiClient);
    const router = createRouter({ history: createMemoryHistory(), routes: [...module.routes, ...['emotions', 'emotion-designer', 'emotion-settings'].map((name) => ({ path: `/${name}/:id?`, name, component: { render: () => null } }))] });
    await router.push('/emotions/12/autofill');
    const app = createApp({ render: () => h(RouterView) });
    app.config.warnHandler = () => undefined;
    app.config.errorHandler = () => undefined;
    app.provide(ssrContextKey, {});
    app.use(router).use(i18n).mount(element());
    const page = (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: Page }).setupState;
    await vi.waitFor(() => expect(page.loading).toBe(false));

    return { page, put, close: () => app.unmount() };
  }

  // the first load of the page with its components takes longer than a test may
  beforeAll(() => import('../src/features/emotion-autofill/EmotionAutofillPage.vue'), 30_000);
  beforeEach(async () => {
    setActivePinia(createPinia());
    i18n.global.locale.value = 'de';
    await loadModuleMessages('emotion-autofill');
    vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
  });
  afterEach(() => vi.unstubAllGlobals());

  it('has nothing to save after opening, with and without stored settings', async () => {
    for (const stored of [null, SETTINGS, { ...SETTINGS, tiles: { ...SETTINGS.tiles, xl: { cols: 9, rows: 2 } } }]) {
      const { page, close } = await open(stored);
      expect(page.dirty).toBe(false);
      close();
    }
  });

  it('saves the settings alone and complete', async () => {
    const { page, put, close } = await open(SETTINGS);
    page.edit = { ...page.edit, rows: '6' };
    expect(page.dirty).toBe(true);
    await page.submit();
    expect(put).toHaveBeenCalledWith('/emotions/12', { autofill: { ...SETTINGS, rows: 6 }, changed: 'one' });
    expect([page.dirty, page.message?.type]).toEqual([false, 'success']);
    close();
  });

  it('keeps what is typed while it saves', async () => {
    const { page, put, close } = await open(SETTINGS);
    page.edit = { ...page.edit, rows: 6 };
    put.mockImplementationOnce((path: string, body: { autofill: EmotionAutofill }) => {
      page.edit = { ...page.edit, imageOnly: true };
      return save(EMOTION)(path, body);
    });
    await page.submit();
    expect([page.edit.rows, page.edit.imageOnly, page.dirty]).toEqual([6, true, true]);
    close();
  });

  it('does not send what the server would refuse, and names the field', async () => {
    const { page, put, close } = await open(SETTINGS);
    page.edit = { ...page.edit, rows: '' };
    await page.submit();
    expect(page.fieldTexts('rows')).toEqual(['Eine ganze Zahl von 1 bis 50']);
    page.edit = { ...page.edit, rows: 6, loadMore: true, sources: [{ type: 'category', categoryId: 3, sortingId: 2 }] };
    await nextTick();
    await page.submit();
    expect([put.mock.calls.length, page.message?.type]).toEqual([0, 'error']);
    page.edit = { ...page.edit, sources: [{ type: 'stream', streamId: 8 }] };
    await nextTick();
    expect(page.message).toBeNull();
    put.mockRejectedValueOnce(problem(422, { errors: [{ field: 'autofill.loadMore', code: 'invalid' }, { field: 'autofill.sources.0.streamId', code: 'not_found' }] }));
    await page.submit();
    expect([page.fieldTexts('loadMore')[0], page.fieldTexts('sources.0.streamId')[0]]).toEqual([expect.stringContaining('zufälligen Sortierung'), 'Diesen Product Stream gibt es nicht mehr.']);
    page.edit = { ...page.edit, loadMore: false };
    await nextTick();
    expect(page.fieldTexts('loadMore')).toEqual([]);
    close();
  });
});
