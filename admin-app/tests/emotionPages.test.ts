// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// List, settings and templates of the shopping worlds: what they send. No browser and no template, see shopFormPage.test.ts.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, createRenderer, h, nextTick, reactive, ref, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, type Router, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError, type Problem } from '../src/api/client';
import type { ListColumnSchema } from '../src/api/types/common';
import type { Emotion, EmotionListItem, EmotionTemplate, SavedEmotion } from '../src/api/types/emotions';
import type { ConfirmQuestion } from '../src/composables/confirm';
import { type ListFilter, readListUrl } from '../src/lists';
import type { SettingsEdit } from '../src/features/emotions/emotions';
import EmotionCopyDialog from '../src/features/emotions/EmotionCopyDialog.vue';
import EmotionCreateDialog from '../src/features/emotions/EmotionCreateDialog.vue';
import UsePresetDialog from '../src/features/emotion-transfer/UsePresetDialog.vue';
import module from '../src/features/emotions/module';
import StreamListEmpty from '../src/features/emotions/StreamListEmpty.vue';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import detail from './fixtures/shared/emotion.json';

const questions: ConfirmQuestion[] = [];
let confirmed = true;
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => (question: ConfirmQuestion) => {
  questions.push(question);
  return Promise.resolve(confirmed);
} }));

const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined, insert: () => undefined, remove: () => undefined,
  parentNode: element, nextSibling: () => null, patchProp: () => undefined,
});

type Call = ReturnType<typeof vi.fn>;
interface Api { get: Call; put: Call; post: Call; patch: Call }
const EMOTION = { ...structuredClone(detail), changed: 'one', attributes: {} } as unknown as Emotion;
const ROW: EmotionListItem = {
  id: 7, name: 'Start', landingPage: false, parentId: null, parentName: null, childCount: 0, active: false, position: 1, statusChanged: 's1', state: 'inactive', validFrom: null, validTo: null,
  devices: [0], categories: [], categoryCount: 0, shops: [], streams: false, modifiedAt: null, mode: 'fluid', editable: true, templateId: 1, template: 'Standard', listingVisibility: 'only_start',
};
const OPTIONS = { modes: ['fluid'], listingVisibilities: ['only_start'], devices: [], templates: [{ id: 1, name: 'Standard' }] };
const TEMPLATES: EmotionTemplate[] = [
  { id: 1, name: 'Standard', file: 'index.tpl', protected: true, usageCount: 3, missingIn: [], changed: 'a' },
  { id: 2, name: 'Alt', file: 'alt.tpl', protected: false, usageCount: 0, missingIn: [], changed: 'b' },
];
const problem = (status: number, more: Partial<Problem> = {}): ApiError => new ApiError({ type: 'about:blank', title: 'x', status, ...more } as Problem);

function useApi(answers: Partial<Record<string, unknown>> = {}): Api {
  const get = vi.fn((path: string) => {
    const [address = ''] = path.split('?');
    const known: Record<string, unknown> = { '/emotions/form-options': OPTIONS, '/emotion-templates': { data: TEMPLATES }, '/emotions': { data: [ROW], meta: {} }, '/usages/emotion': { data: [], missing: [] }, ...answers };

    return Promise.resolve(structuredClone(known[address] ?? (/^\/emotions\/\d+$/.test(address) ? EMOTION : { data: [], fields: [], unsupported: [] })));
  });
  const api = { get, put: vi.fn(), post: vi.fn(), patch: vi.fn() };
  useSessionStore().use(api as unknown as AdminApiClient);

  return api;
}

function start(root: Component, router: Router): () => void {
  const app = createApp(root);
  app.config.warnHandler = () => undefined;
  app.config.errorHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());

  return () => app.unmount();
}
const makeRouter = (): Router => createRouter({ history: createMemoryHistory(), routes: [...module.routes, { path: '/emotions/:id(\\d+)/designer', name: 'emotion-designer', component: { render: () => null } }] });

async function open<T>(path: string): Promise<{ state: T; router: Router; close: () => void }> {
  const router = makeRouter();
  await router.push(path);
  const close = start({ render: () => h(RouterView) }, router);
  const state = (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: T }).setupState;

  return { state, router, close };
}

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('emotions');
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
  questions.length = 0;
  confirmed = true;
});
afterEach(() => vi.unstubAllGlobals());

interface ListState {
  messages: Array<{ type: string; text: string; link?: unknown }>;
  selected: unknown[];
  creating: boolean;
  typed: Record<number, string>;
  change: (item: EmotionListItem, fields: object) => Promise<void>;
  savePosition: (item: EmotionListItem) => Promise<void>;
  filters: ListFilter[];
  deleteSelected: () => Promise<void>;
}

describe('list of shopping worlds', () => {
  it('switches a row with the state it was read with and names the hints', async () => {
    const { patch } = useApi();
    const { state, close } = await open<ListState>('/emotions');
    patch.mockResolvedValueOnce({ ...ROW, active: true, statusChanged: 's2', warnings: [{ code: 'same_category_device', emotions: [{ id: 9, name: 'Herbst' }] }] });
    await state.change(ROW, { active: true });
    expect(patch).toHaveBeenCalledWith('/emotions/7/status', { active: true, changed: 's1' });
    expect(state.messages[0]).toMatchObject({ type: 'warning', hints: [expect.stringContaining('Herbst')] });
    close();
  });

  it('explains a landing page without a shop and a change by someone else', async () => {
    const { patch } = useApi();
    const { state, close } = await open<ListState>('/emotions');
    patch.mockRejectedValueOnce(problem(422, { errors: [{ field: 'shopIds', code: 'required' }] }));
    await state.change(ROW, { active: true });
    expect(state.messages[0]).toMatchObject({ type: 'error', link: { route: 'emotion-settings', id: 7 } });
    patch.mockRejectedValueOnce(problem(409, { code: 'changed' }));
    await state.change(ROW, { active: true });
    expect(state.messages[0]?.text).toContain('Jemand anderes');
    close();
  });

  it('sends a position only if it is a new whole number', async () => {
    const { patch } = useApi();
    patch.mockResolvedValue({ ...ROW, position: 3, warnings: [] });
    const { state, close } = await open<ListState>('/emotions');
    for (const text of ['', '1', '0', '2.5', '-1']) {
      state.typed[7] = text;
      await state.savePosition(ROW);
    }
    expect(patch).not.toHaveBeenCalled();
    state.typed[7] = '3';
    await state.savePosition(ROW);
    expect(patch).toHaveBeenCalledWith('/emotions/7/status', { position: 3, changed: 's1' });
    expect(state.typed[7]).toBeUndefined();
    close();
  });

  it('asks before deleting several and says what stays', async () => {
    const child = { ...ROW, id: 8, name: 'Handy', landingPage: true, parentId: 5 };
    const master = { ...ROW, id: 5, name: 'Neujahr', landingPage: true, childCount: 2 };
    const { post } = useApi({ '/emotions': { data: [ROW, child, master], meta: {} }, '/usages/emotion': { data: [{ id: 5, forceable: false, suggestion: null, usages: [{ type: 'emotion', count: 2, effect: 'blocks', examples: [] }] }], missing: [] } });
    post.mockImplementation((_path: string, { ids }: { ids: number[] }) => Promise.resolve({ results: ids.map((id) => ({ id, status: 'deleted' })) }));
    const { state, close } = await open<ListState>('/emotions');
    state.selected = [7, 8, 5];
    confirmed = false;
    await state.deleteSelected();
    expect(questions[0]?.text).toContain('„Neujahr“ bleibt, weil sie noch Unterseiten hat.');
    expect(questions[0]?.confirmLabel).toBe('2 löschen');
    expect(post).not.toHaveBeenCalled();
    confirmed = true;
    await state.deleteSelected();
    expect(post.mock.calls).toEqual([['/emotions/batch-delete', { ids: [8], force: false }], ['/emotions/batch-delete', { ids: [7], force: false }]]);
    expect([state.messages[0]?.text, state.selected]).toEqual(['2 Einkaufswelten sind gelöscht.', []]);
    close();
  });

  it('knows the filter by template before anything is loaded, for the links of the templates', async () => {
    useApi();
    const { state, close } = await open<ListState>('/emotions?f.templateId=2');
    const columns = [{ name: 'templateId', type: 'integer', sortable: false, slowSort: false, filters: ['eq'], searchable: false }] as ListColumnSchema[];
    expect(readListUrl({ 'f.templateId': '2' }, '', { itemsPerPage: 25, sortBy: [] }, state.filters, columns).filters).toEqual({ templateId: 2 });
    close();
  });

  it('opens the dialog to create one by its address', async () => {
    useApi();
    const { state, router, close } = await open<ListState>('/emotions/new');
    expect(state.creating).toBe(true);
    state.creating = false;
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('emotions'));
    close();
  });
});

describe('new shopping world', () => {
  it('says at its address that the right to create one is missing', async () => {
    useApi();
    vi.spyOn(useSessionStore(), 'can').mockImplementation((_resource, privilege) => privilege !== 'create');
    const { state, close } = await open<ListState>('/emotions/new');
    expect([state.creating, state.messages[0]?.text]).toEqual([false, 'Dir fehlt das Recht, Einkaufswelten anzulegen.']);
    close();
  });

  it('is handed over with its preset, but not before everything needed is there', async () => {
    const { post } = useApi();
    const emitted = vi.fn();
    let dialog!: { name: string; categoryIds: number[]; withPreset: boolean; preset: object | null; missing: object; submit: () => Promise<void> };
    const close = start({ render: () => h(EmotionCreateDialog, { open: true, onPreset: emitted, ref: (instance) => { dialog = (instance as { $: { setupState: typeof dialog } } | null)?.$.setupState ?? dialog; } }) }, makeRouter());
    dialog.withPreset = true;
    await nextTick();
    await dialog.submit();
    expect(Object.keys(dialog.missing)).toEqual(['name', 'categoryIds', 'preset']);
    Object.assign(dialog, { name: ' Neu ', categoryIds: [5], preset: { id: 3 } });
    await nextTick();
    expect(dialog.missing).toEqual({});
    await dialog.submit();
    expect(emitted).toHaveBeenCalledExactlyOnceWith({ id: 3 }, { name: 'Neu', landingPage: false, categoryIds: [5], shopIds: [] });
    expect(post).not.toHaveBeenCalled();
    close();
  });

  /** The dialog as the list opens it, with everything filled in */
  async function usePreset(router: Router): Promise<{ created: () => { open: boolean } | null; close: () => void }> {
    const shown = ref(false);
    let state!: { created: { open: boolean } | null };
    const close = start({ render: () => h(UsePresetDialog, {
      open: shown.value, preset: { id: 3, label: 'Vorlage' } as never, start: { name: 'Neu', landingPage: false, categoryIds: [5], shopIds: [] },
      ref: (instance) => { state = (instance as { $: { setupState: typeof state } } | null)?.$.setupState ?? state; },
    }) }, router);
    shown.value = true;
    await nextTick();

    return { created: () => state.created, close };
  }

  it('from a preset is created at once and opened', async () => {
    const { post } = useApi({ '/emotion-presets/3/draft': { settings: { cols: 4 }, autofill: null, elements: [], media: {}, warnings: [] } });
    post.mockImplementation((path: string) => Promise.resolve(path === '/emotions' ? { id: 31, warnings: [] } : { done: 0, total: 0, finished: true }));
    const router = makeRouter();
    const { close } = await usePreset(router);
    await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe('/emotions/31/designer'));
    expect(post.mock.calls.map(([path]) => path)).toEqual(['/emotion-presets/3/assets', '/emotions']);
    expect(post.mock.lastCall?.[1]).toMatchObject({ settings: { name: 'Neu', categoryIds: [5], active: false } });
    close();
  });

  it.each([[true, '/emotions/32/designer?preset=3'], [false, '/']])('from an incomplete preset is completed in the designer, or the dialog says that the right is missing (%s)', async (mayChange, address) => {
    const { post } = useApi({ '/emotion-presets/3/draft': { settings: { cols: 4 }, autofill: null, elements: [{ key: 'e0' }], media: {}, warnings: [] } });
    vi.spyOn(useSessionStore(), 'can').mockImplementation((_resource, privilege) => mayChange || privilege !== 'update');
    post.mockResolvedValueOnce({ done: 0, total: 0, finished: true }).mockRejectedValueOnce(problem(422, { errors: [{ field: 'elements.0.values.link', code: 'required' }] })).mockResolvedValueOnce({ id: 32, warnings: [] });
    const router = makeRouter();
    const { created, close } = await usePreset(router);
    await vi.waitFor(() => expect([created()?.open ?? false, router.currentRoute.value.fullPath]).toEqual([!mayChange, address]));
    close();
  });
});

interface SettingsPage {
  data: Emotion | null;
  edit: SettingsEdit;
  dirty: boolean;
  loading: boolean;
  message: { type: string; text: string } | null;
  conflict: boolean;
  submit: (force?: boolean) => Promise<void>;
  takeOver: (answer: Emotion) => void;
  deactivate: () => Promise<void>;
  chooseVisibility: (value: string) => void;
  preview: () => Promise<unknown>;
  loadError: string | null;
  subtitle: string;
}

async function openSettings(): Promise<{ state: SettingsPage; router: Router; close: () => void }> {
  const page = await open<SettingsPage>('/emotions/12/settings');
  await vi.waitFor(() => expect(page.state.loading).toBe(false));

  return page;
}

describe('settings of a shopping world', () => {
  it('sends only what changed, never the elements', async () => {
    const { put } = useApi();
    const { state, close } = await openSettings();
    expect(state.dirty).toBe(false);
    state.edit.name = 'Frühling';
    put.mockResolvedValueOnce({ ...EMOTION, settings: { ...EMOTION.settings, name: 'Frühling' }, changed: 'two', warnings: [] });
    await state.submit();
    expect(put).toHaveBeenCalledWith('/emotions/12', { settings: { name: 'Frühling' }, changed: 'one' });
    expect([state.dirty, state.data?.changed, state.message?.type]).toEqual([false, 'two', 'success']);
    close();
  });

  it('keeps what is typed while it saves', async () => {
    const { put } = useApi();
    const { state, close } = await openSettings();
    state.edit.name = 'Frühling';
    put.mockImplementationOnce(() => {
      state.edit.seoTitle = 'danach';
      return Promise.resolve({ ...EMOTION, settings: { ...EMOTION.settings, name: 'Frühling' }, changed: 'two' });
    });
    await state.submit();
    expect([state.edit.name, state.edit.seoTitle, state.dirty]).toEqual(['Frühling', 'danach', true]);
    close();
  });

  it('drops the answer of a page that was left meanwhile', async () => {
    const other = { ...structuredClone(EMOTION), id: 13, changed: 'other' };
    const { put } = useApi({ '/emotions/13': other });
    const { state, router, close } = await openSettings();
    state.edit.name = 'Frühling';
    let answer: (emotion: Emotion) => void = () => undefined;
    put.mockImplementationOnce(() => new Promise((resolve) => { answer = resolve; }));
    const saving = state.submit();
    await router.push('/emotions/13/settings');
    await vi.waitFor(() => expect(state.data?.id).toBe(13));
    answer({ ...EMOTION, changed: 'two' });
    await saving;
    expect([state.data?.id, state.data?.changed, state.message, state.dirty]).toEqual([13, 'other', null, false]);
    close();
  });

  it('shows a preview of what is typed, without saving it', async () => {
    const { put, post } = useApi();
    const { state, close } = await openSettings();
    state.edit.name = 'Frühling';
    post.mockResolvedValueOnce({ previewId: 40 });
    expect(await state.preview()).toEqual({ previewId: 40 });
    expect(post).toHaveBeenCalledWith('/emotions/12/preview', { settings: { name: 'Frühling' } });
    expect([put.mock.calls.length, state.dirty, state.message]).toEqual([0, true, null]);
    post.mockRejectedValueOnce(problem(422, { errors: [{ field: 'settings.name', code: 'required' }] }));
    expect([await state.preview(), state.message?.text]).toEqual([null, i18n.global.t('emotionPreview.refused')]);
    state.edit.validFrom = { date: '', time: '10:00' };
    expect([await state.preview(), post.mock.calls.length]).toEqual([null, 2]);
    close();
  });

  it('says that the right to see it is missing, not to save it', async () => {
    const { get } = useApi();
    get.mockRejectedValue(problem(403));
    const { state, close } = await openSettings();
    expect(state.loadError).toBe('Dir fehlt das Recht, Einkaufswelten anzusehen.');
    close();
  });

  it('does not send a time without its day', async () => {
    const { put } = useApi();
    const { state, close } = await openSettings();
    state.edit.validFrom = { date: '', time: '10:00' };
    await state.submit();
    expect(put).not.toHaveBeenCalled();
    expect(state.message?.type).toBe('error');
    close();
  });

  it('deactivates on its own and keeps other input', async () => {
    const { put } = useApi();
    const { state, close } = await openSettings();
    state.edit.name = 'Getippt';
    put.mockResolvedValueOnce({ ...EMOTION, settings: { ...EMOTION.settings, active: false }, changed: 'two' });
    await state.deactivate();
    expect(put).toHaveBeenCalledWith('/emotions/12', { changed: 'one', settings: { active: false } });
    expect([state.edit.active, state.edit.name, state.dirty, state.data?.changed]).toEqual([false, 'Getippt', true, 'two']);
    close();
  });

  it('shows the articles where the shop would show nothing else', async () => {
    useApi();
    const { state, close } = await openSettings();
    state.edit.showListing = false;
    state.chooseVisibility('only_listing');
    expect(state.edit.showListing).toBe(true);
    close();
  });
});

describe('empty list of customer streams', () => {
  const NOBODY = { ...EMOTION, warnings: [{ code: 'stream_list_empty' }] };

  async function mount(emotion: Emotion): Promise<{ state: { shown: boolean; open: () => Promise<void>; error: string | null }; saved: SavedEmotion[]; close: () => void }> {
    const saved: SavedEmotion[] = [];
    let child: { $: { setupState: never } } | null = null;
    const props = reactive({ emotion });
    const close = start({ render: () => h(StreamListEmpty, { ...props, ref: (instance) => { child = instance as never; }, onSaved: (answer: SavedEmotion) => saved.push(answer) }) }, makeRouter());
    await nextTick();

    return { state: (child as unknown as { $: { setupState: never } }).$.setupState, saved, close };
  }

  it('is never removed without a click and a confirmation', async () => {
    const { put } = useApi();
    const { state, saved, close } = await mount(NOBODY);
    expect(state.shown).toBe(true);
    confirmed = false;
    await state.open();
    expect([put.mock.calls.length, questions.length]).toEqual([0, 1]);
    confirmed = true;
    put.mockResolvedValueOnce({ ...EMOTION, changed: 'two', warnings: [] });
    await state.open();
    // null, because an empty list is what is stored already
    expect(put).toHaveBeenCalledWith('/emotions/12', { changed: 'one', settings: { customerStreamIds: null } });
    expect(saved[0]?.changed).toBe('two');
    close();
  });

  it('is not offered elsewhere and reports a change by someone else', async () => {
    const { put } = useApi();
    const other = await mount({ ...EMOTION, warnings: [{ code: 'stream_missing' }] });
    expect(other.state.shown).toBe(false);
    other.close();
    const { state, saved, close } = await mount(NOBODY);
    put.mockRejectedValueOnce(problem(409, { code: 'changed' }));
    await state.open();
    expect([state.error, saved]).toEqual([i18n.global.t('emotionHints.everybody.conflict'), []]);
    close();
  });
});

describe('copy dialog', () => {
  it('goes on after a copy that failed', async () => {
    const { post } = useApi();
    let child: unknown = null;
    const answers: unknown[][] = [];
    const items = [{ id: 1, name: 'A', landingPage: false }, { id: 2, name: 'B', landingPage: false }];
    const close = start({ render: () => h(EmotionCopyDialog, { open: true, items, ref: (instance) => { child = instance; }, onCopied: (...args: unknown[]) => answers.push(args) }) }, makeRouter());
    await nextTick();
    const state = (child as { $: { setupState: { devices: string; submit: () => Promise<void> } } }).$.setupState;
    state.devices = 'phone';
    post.mockRejectedValueOnce(problem(500)).mockResolvedValueOnce({ ...EMOTION, id: 99 });
    await state.submit();
    expect(post.mock.calls).toEqual([['/emotions/1/duplicate', { name: 'A (Kopie)', devices: [3, 4] }], ['/emotions/2/duplicate', { name: 'B (Kopie)', devices: [3, 4] }]]);
    expect(answers).toEqual([[[expect.objectContaining({ id: 99 })], expect.stringContaining('„A“')]]);
    close();
  });
});

describe('templates', () => {
  it('deletes the chosen ones and names those that stay', async () => {
    const { post } = useApi();
    const { state, close } = await open<{ templates: EmotionTemplate[]; selected: number[]; messages: Array<{ text: string }>; removeSelected: () => Promise<void>; deletable: (template: EmotionTemplate) => boolean }>('/emotions/templates');
    await vi.waitFor(() => expect(state.templates).toHaveLength(2));
    expect(state.deletable(TEMPLATES[0]!)).toBe(false);
    state.selected = [2, 1];
    post.mockResolvedValueOnce({ results: [{ id: 2, status: 'deleted' }, { id: 1, status: 'protected' }] });
    await state.removeSelected();
    expect(post).toHaveBeenCalledWith('/emotion-templates/batch-delete', { ids: [2, 1] });
    expect(state.messages.map(({ text }) => text)).toEqual(['1 Template ist gelöscht.', expect.stringContaining('„Standard“')]);
    close();
  });
});
