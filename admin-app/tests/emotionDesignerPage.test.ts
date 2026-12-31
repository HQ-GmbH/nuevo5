// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// State of the designer with a mocked API: actions, questions, undo and what is saved. No browser and no template.
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h } from 'vue';
import { type AdminApiClient, ApiError, type Problem } from '../src/api/client';
import type { EmotionPresetDraft } from '../src/api/types/emotion-transfer';
import type { Emotion, EmotionComponent } from '../src/api/types/emotions';
import type { Answer, Question } from '../src/features/emotion-designer/questions';
import { fieldsOf } from '../src/features/emotion-designer/document';
import { elementOf } from '../src/features/emotion-designer/layout';
import { type Designer, useDesigner } from '../src/features/emotion-designer/useDesigner';
import { otherChangeTitle } from '../src/features/emotions/otherChange';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import detail from './fixtures/shared/emotion.json';
import core from './fixtures/shared/emotion-components.json';

const element = (): object => ({});
const { createApp } = createRenderer<object, object>({
  createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined, insert: () => undefined, remove: () => undefined,
  parentNode: element, nextSibling: () => null, patchProp: () => undefined,
});
const CORE = core as unknown as EmotionComponent[];
const banner = CORE.find(({ id }) => id === 3)!;
const problem = (status: number, more: Partial<Problem> = {}): ApiError => new ApiError({ type: 'about:blank', title: 'x', status, ...more } as Problem);

interface Page {
  designer: Designer;
  get: ReturnType<typeof vi.fn>;
  put: ReturnType<typeof vi.fn>;
  post: ReturnType<typeof vi.fn>;
  questions: Question[];
  spoken: string[];
  answers: Answer[];
  /** Runs while a question is open */
  wait: (() => Promise<void>) | null;
}

async function open(change: (emotion: Emotion) => void = () => undefined): Promise<Page> {
  const emotion = structuredClone(detail) as unknown as Emotion;
  change(emotion);
  let created = 900;
  const get = vi.fn((path: string): Promise<unknown> => Promise.resolve(path === '/emotions/components' ? { data: CORE } : structuredClone(emotion)));
  const put = vi.fn((_path: string, body: { elements: Array<{ id: number | null; key?: string }>; settings?: object }) => Promise.resolve({
    ...structuredClone(emotion), changed: 'saved', settings: { ...emotion.settings, ...body.settings },
    created: Object.fromEntries(body.elements.filter(({ id }) => id === null).map(({ key }) => [key, ++created])),
  }));
  const post = vi.fn().mockResolvedValue({ ...structuredClone(emotion), id: 77 });
  useSessionStore().use({ get, put, post } as unknown as AdminApiClient);
  const page = { get, put, post, questions: [], spoken: [], answers: [], wait: null } as unknown as Page;
  const app = createApp({
    setup() {
      page.designer = useDesigner({
        id: () => 12,
        ask: async (question) => {
          page.questions.push(question);
          await page.wait?.();
          return page.answers.shift() ?? 'cancel';
        },
        label: (key) => key,
        announce: (text) => page.spoken.push(text),
      });
      return () => h('div');
    },
  });
  app.use(i18n).mount(element());
  await page.designer.load();

  return page;
}

const body = (put: Page['put'], call = 0) => put.mock.calls[call]?.[1] as { changed: string; force?: true; settings?: Record<string, unknown>; elements: Array<Record<string, unknown>> };

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('emotion-designer');
});

describe('designer', () => {
  it('opens on the desktop alone and has nothing to save', async () => {
    const { designer, put } = await open();
    expect([designer.view.value, designer.views.value, designer.dirty.value]).toEqual(['xl', ['xl'], false]);
    expect(await designer.save()).toBe(true);
    expect(body(put).changed).toBe(detail.changed);
    expect(body(put).settings).toBeUndefined();
    expect(body(put).elements.every((entry) => (entry.values as unknown[]).length === 0 && entry.viewports === undefined)).toBe(true);
  });

  it('previews the draft without saving it', async () => {
    const answer = { previewId: 40, expiresAt: '2026-12-23T10:00:00+01:00', shops: [], devices: [] };
    const { designer, put, post } = await open();
    const key = await designer.addElement(banner);
    // incomplete: named here already, nothing is sent
    expect(await designer.preview()).toBeNull();
    expect([designer.previewRefused.value, designer.problems.value.length, post.mock.calls.length]).toEqual([true, 1, 0]);

    designer.setValues(key!, [[fieldsOf(banner).find(({ name }) => name === 'file')!, 'media/image/new.jpg']]);
    post.mockResolvedValueOnce(answer);
    expect(await designer.preview()).toBe(answer);
    const [path, sent] = post.mock.calls[0] as [string, { elements: object[] }];
    expect(path).toBe('/emotions/12/preview');
    expect(sent).not.toHaveProperty('changed');
    expect(sent).not.toHaveProperty('force');
    expect(sent.elements.at(-1)).toMatchObject({ id: null, key });
    expect([designer.dirty.value, designer.previewing.value, designer.problems.value, put.mock.calls.length]).toEqual([true, false, [], 0]);

    post.mockRejectedValueOnce(problem(422, { errors: [{ field: `elements.${sent.elements.length - 1}.values.file`, code: 'media' }] }));
    expect(await designer.preview()).toBeNull();
    expect(designer.problems.value).toMatchObject([{ key, field: 'file', code: 'media' }]);
    expect(await designer.save()).toBe(true);
    expect([designer.previewRefused.value, designer.message.value?.type]).toEqual([false, 'success']);
  });

  it('starts an empty world with connected views', async () => {
    const { designer } = await open((emotion) => { emotion.elements = []; });
    expect(designer.views.value).toHaveLength(5);
    await designer.addElement(banner);
    expect(Object.values(elementOf(designer.layout.value, 'n1').views).every(({ visible }) => visible)).toBe(true);
  });

  it('adds, undoes, redoes and keeps the steps after saving', async () => {
    const { designer, put } = await open();
    const key = await designer.addElement(banner);
    designer.setValues(key!, [[fieldsOf(banner).find(({ name }) => name === 'file')!, 'media/image/new.jpg']]);
    designer.undoStepBack();
    designer.undoStepBack();
    expect(designer.dirty.value).toBe(false);
    designer.redoStepAgain();
    designer.redoStepAgain();
    expect(await designer.save()).toBe(true);
    expect(body(put).elements.at(-1)).toMatchObject({ id: null, key });
    expect([designer.dirty.value, designer.state.value.elements[key!]?.id]).toEqual([false, 901]);
    designer.undoStepBack();
    expect(designer.state.value.elements[key!]?.id).toBe(901);
    expect(designer.dirty.value).toBe(true);
  });

  it('inserts a preset into an empty world only, as one step', async () => {
    const position = { startRow: 1, startCol: 1, endRow: 1, endCol: 4 };
    const field = fieldsOf(banner).find(({ name }) => name === 'file')!;
    const preset = {
      settings: { mode: 'fluid', cols: 6, rows: 9 }, autofill: null, warnings: [], media: { 'media/a.jpg': { id: 1 } },
      elements: [{ id: null, key: 'e0', componentId: 3, xType: banner.xType, cssClass: 'x', position, viewports: {}, values: [{ fieldId: field.id, name: 'file', value: 'media/a.jpg' }] }],
    } as unknown as EmotionPresetDraft;
    const { designer, put } = await open((emotion) => { emotion.elements = []; });
    expect(designer.unsavedChange()).toBeNull();
    expect(designer.insertPreset(preset)).toBe(true);
    expect([designer.layout.value.cols, designer.layout.value.elements.map(({ key }) => key)]).toEqual([6, ['n1']]);
    expect(designer.state.value.elements.n1).toMatchObject({ id: null, cssClass: 'x', values: { [field.id]: 'media/a.jpg' } });
    expect(designer.emotion.value?.media).toHaveProperty(['media/a.jpg']);
    expect(designer.unsavedChange()?.elements).toMatchObject([{ id: null, key: 'n1', componentId: 3 }]);
    expect(put).not.toHaveBeenCalled();
    expect(designer.insertPreset(preset)).toBe(false);
    designer.undoStepBack();
    expect([designer.layout.value.elements, designer.dirty.value]).toEqual([[], false]);
  });

  it('asks about a taken place and offers the first free one', async () => {
    const page = await open();
    const before = page.designer.layout.value;
    expect(await page.designer.moveElement('e102', { row: 1, col: 1 })).toBe(false);
    expect(page.questions[0]?.text).toContain('e101');
    expect(page.designer.layout.value).toBe(before);
    page.answers.push('confirm');
    expect(await page.designer.moveElement('e102', { row: 1, col: 1 })).toBe(true);
    expect(page.designer.conflictsHere.value.filter(({ key }) => key === 'e102')).toEqual([]);
    expect(page.spoken.at(-1)).toMatch(/^e102: Zeile/);
  });

  it('names the effects before views are connected', async () => {
    const page = await open();
    const { designer } = page;
    await designer.connect('xs', true);
    expect(page.questions[0]?.text).toMatch(/Element/);
    expect(designer.views.value).toEqual(['xl']);
    page.answers.push('confirm');
    await designer.connect('xs', true);
    expect(designer.views.value).toEqual(['xl', 'xs']);
    // undone, the views differ again
    designer.undoStepBack();
    expect(designer.views.value).toEqual(['xl']);
  });

  it('warns before an element comes back that was already deleted', async () => {
    const page = await open();
    const { designer, put } = page;
    page.answers.push('confirm');
    await designer.removeElements(['e102']);
    await designer.save();
    designer.undoStepBack();
    expect(await designer.save()).toBe(false);
    expect(page.questions.at(-1)?.items).toEqual(['e102']);
    page.answers.push('confirm');
    expect(await designer.save()).toBe(true);
    const back = body(put, 1).elements.find(({ key }) => key === 'e102');
    expect(back).toMatchObject({ id: null, componentId: 2 });
    expect((back?.values as unknown[]).length).toBeGreaterThan(0);
  });

  it('can hide instead of remove', async () => {
    const page = await open();
    page.answers.push('extra');
    await page.designer.removeElements(['e101']);
    expect(elementOf(page.designer.layout.value, 'e101').views).toMatchObject({ xl: { visible: false }, xs: { visible: true } });
  });

  it('does not send what is incomplete', async () => {
    const { designer, put } = await open();
    const key = await designer.addElement(banner);
    expect(await designer.save()).toBe(false);
    expect(put).not.toHaveBeenCalled();
    expect(designer.problems.value).toEqual([{ key, field: 'file', code: 'required' }]);
  });

  it('assigns errors of the server to the element', async () => {
    const { designer, put } = await open();
    put.mockRejectedValueOnce(problem(422, { errors: [{ field: 'elements.1.values.text', code: 'length' }] }));
    expect(await designer.save()).toBe(false);
    expect(designer.problems.value).toEqual([{ key: 'e102', field: 'text', code: 'length' }]);
  });

  it('overwrites with the whole state, or keeps the own version as an inactive copy', async () => {
    const { designer, get, put, post } = await open();
    put.mockRejectedValueOnce(problem(409, { code: 'changed' }));
    designer.changeCells({ cellSpacing: 20 });
    get.mockResolvedValueOnce({ ...detail, modifiedAt: '2026-12-30T10:00:00+01:00', modifiedBy: { name: 'Ada', self: false } });
    expect(await designer.save()).toBe(false);
    expect([designer.conflict.value, designer.otherChange.value]).toEqual([true, { time: '2026-12-30T10:00:00+01:00', by: { name: 'Ada', self: false } }]);
    expect(await designer.saveAsCopy()).toBe(77);
    expect(post.mock.calls[0]?.[1]).toMatchObject({ emptyOldLinks: true, settings: { active: false, cellSpacing: 20 } });
    expect(await designer.save(true)).toBe(true);
    expect(body(put, 1)).toMatchObject({ force: true, settings: { cellSpacing: 20, cols: 4 } });
    expect(designer.conflict.value).toBe(false);
  });

  it('names who changed it, if that is known', async () => {
    const { designer, get, put } = await open();
    const title = (): string => otherChangeTitle(designer.otherChange.value, (key, values) => i18n.global.t(key, values ?? {}), 'de');
    const at = '2026-12-30T10:00:00+01:00';
    const cases: Array<[unknown, RegExp]> = [
      [{ ...detail, modifiedAt: at, modifiedBy: { name: 'Ada', self: false } }, /^Ada hat .*30\.12\.2026/],
      [{ ...detail, modifiedAt: at, modifiedBy: { name: 'Ich', self: true } }, /^Du hast .*30\.12\.2026/],
      [{ ...detail, modifiedAt: at, modifiedBy: null }, /^Jemand anderes .*30\.12\.2026/],
      // an older server
      [{ ...detail, modifiedAt: at }, /^Jemand anderes .*30\.12\.2026/],
      // the last saving is the one that is open here
      [{ ...detail, modifiedBy: { name: 'Ada', self: false } }, /^Jemand anderes hat diese Einkaufswelt geändert\.$/],
    ];
    for (const [answer, expected] of cases) {
      put.mockRejectedValueOnce(problem(409, { code: 'changed' }));
      get.mockResolvedValueOnce(answer);
      await designer.save();
      expect(title()).toMatch(expected);
    }
    put.mockRejectedValueOnce(problem(409, { code: 'changed' }));
    get.mockRejectedValueOnce(problem(500));
    await designer.save();
    expect(designer.otherChange.value).toBeNull();
  });

  it('names the elements of a copy whose old links were emptied', async () => {
    const { designer, post } = await open();
    post.mockResolvedValueOnce({ ...detail, id: 77, created: { e101: 501 }, warnings: [{ code: 'link_removed', elementIds: [501], links: ['angebote', 'javascript:alert(1)'] }] });
    expect(await designer.saveAsCopy()).toBe(77);
    await designer.load();
    expect(designer.notice.value).toMatchObject({ type: 'warning', text: expect.stringContaining('„e101: angebote, javascript:alert(1)“') });
  });

  it('offers a copy without what the server refuses in a new shopping world', async () => {
    const page = await open();
    page.post.mockRejectedValueOnce(problem(422, { errors: [{ field: 'elements.2.values.file', code: 'required' }, { field: 'attributes.attr1', code: 'readOnly' }] }));
    expect(await page.designer.saveAsCopy()).toBeNull();
    expect(page.questions[0]?.items).toHaveLength(2);
    page.post.mockRejectedValueOnce(problem(422, { errors: [{ field: 'elements.2.values.file', code: 'required' }] }));
    page.answers.push('confirm');
    expect(await page.designer.saveAsCopy()).toBe(77);
    expect(page.post.mock.calls.map((call) => (call[1] as { elements: unknown[] }).elements.length)).toEqual([7, 7, 6]);
    expect(page.designer.layout.value.elements).toHaveLength(7);
  });

  it('leaves out settings the server refuses in a copy, but only once', async () => {
    const page = await open();
    const gone = problem(422, { errors: [{ field: 'settings.replacementIds', code: 'not_found' }, { field: 'settings.mode', code: 'option' }] });
    page.post.mockRejectedValueOnce(gone);
    page.answers.push('confirm');
    expect(await page.designer.saveAsCopy()).toBe(77);
    const sent = page.post.mock.calls.map((call) => Object.keys((call[1] as { settings: object }).settings));
    expect(sent[0]).toEqual(expect.arrayContaining(['replacementIds', 'mode', 'name']));
    expect(sent[1]).toEqual(sent[0]?.filter((name) => name !== 'replacementIds' && name !== 'mode'));
    page.post.mockReset().mockRejectedValue(gone);
    page.answers.push('confirm', 'confirm');
    expect(await page.designer.saveAsCopy()).toBeNull();
    expect(page.post).toHaveBeenCalledTimes(2);
    expect(page.designer.notice.value?.type).toBe('error');
  });

  it('keeps the IDs of saving when a question was open meanwhile', async () => {
    const page = await open();
    const { designer, put } = page;
    const key = (await designer.addElement(banner))!;
    designer.setValues(key, [[fieldsOf(banner).find(({ name }) => name === 'file')!, 'media/image/new.jpg']]);
    const whileSaving = async (change: () => Promise<unknown>): Promise<void> => {
      let answer: () => void = () => undefined;
      const reply = put.getMockImplementation() as (...call: unknown[]) => unknown;
      put.mockImplementationOnce((...call: unknown[]) => new Promise((resolve) => { answer = () => resolve(reply(...call)); }));
      const saving = designer.save();
      page.wait = async () => { answer(); await saving; };
      page.answers.push('confirm');
      await change();
      page.wait = null;
    };
    await whileSaving(() => designer.changeColumns(2));
    expect(designer.state.value.elements[key]?.id).toBe(901);
    expect(elementOf(designer.layout.value, key).base).toEqual(elementOf(designer.saved.value.layout, key).base);
    const other = (await designer.addElement(banner))!;
    designer.setValues(other, [[fieldsOf(banner).find(({ name }) => name === 'file')!, 'media/image/other.jpg']]);
    await whileSaving(() => designer.duplicateElements(['e102'], { row: 1, col: 1 }));
    expect([key, other].map((entry) => designer.state.value.elements[entry]?.id)).toEqual([901, 902]);
  });

  it('ignores the answer to saving after the shopping world was loaded anew', async () => {
    const { designer, put } = await open();
    let answer: (value: unknown) => void = () => undefined;
    put.mockImplementationOnce(() => new Promise((resolve) => { answer = resolve; }));
    designer.changeCells({ cellSpacing: 20 });
    const saving = designer.save();
    await designer.load();
    answer({ ...structuredClone(detail), changed: 'late', created: {} });
    await saving;
    expect([designer.emotion.value?.changed, designer.saved.value.cellSpacing, designer.dirty.value]).toEqual([detail.changed, detail.settings.cellSpacing, false]);
  });

  it('says why the number of rows stays', async () => {
    const { designer } = await open();
    const { rows } = designer.layout.value;
    designer.addRow(rows + 1);
    designer.setView('xs');
    const placed = designer.layout.value.elements.find(({ views }) => views.xs.visible)!;
    await designer.placeElement(placed.key, { ...elementOf(designer.layout.value, placed.key).views.xs, startRow: rows + 1, endRow: rows + 1 });
    designer.setView('xl');
    expect(await designer.removeRowAt(rows + 1)).toBe(true);
    expect(designer.layout.value.rows).toBe(rows + 1);
    expect(designer.notice.value?.text).toContain(i18n.global.t('designer.view.xs'));
  });

  it('says in words what the server hints at', async () => {
    const { designer, put } = await open();
    put.mockResolvedValueOnce({ ...detail, created: {}, warnings: [{ code: 'value_missing', elementIds: [103], fields: ['file'] }, { code: 'value_missing', elementIds: [104], fields: ['article'] }, { code: 'from_later' }] });
    expect(await designer.save()).toBe(true);
    expect(designer.message.value?.text).toBe([i18n.global.t('save.saved'), i18n.global.t('emotionHints.warning.value_missing_named', { names: '„e103“, „e104“' }), i18n.global.t('emotionHints.warning.other')].join(' '));
  });

  it('names the elements and shopping worlds of a hint', async () => {
    const { designer, put } = await open();
    const id = detail.elements[0]!.id;
    put.mockResolvedValueOnce({ ...detail, created: {}, warnings: [{ code: 'outside_grid', elementIds: [id] }, { code: 'same_category_device', emotions: [{ id: 5, name: 'Herbst' }] }] });
    await designer.save();
    expect(designer.message.value?.text).toContain(`liegen: „e${id}“.`);
    expect(designer.message.value?.text).toContain('„Herbst“');
  });

  it('leaves an empty list of streams to its own message and keeps the input when it is removed', async () => {
    const { designer, put } = await open();
    put.mockResolvedValueOnce({ ...detail, changed: 'two', created: {}, warnings: [{ code: 'stream_list_empty' }] });
    await designer.save();
    expect(designer.message.value).toEqual({ type: 'success', text: i18n.global.t('save.saved') });
    expect(put).toHaveBeenCalledTimes(1);
    designer.changeCells({ cellSpacing: 33 });
    designer.streamsRemoved({ ...(detail as unknown as Emotion), changed: 'three', warnings: [] });
    expect([designer.dirty.value, designer.state.value.cellSpacing, designer.emotion.value?.warnings]).toEqual([true, 33, []]);
    await designer.save();
    expect(body(put, 1).changed).toBe('three');
    expect(body(put, 1).settings).toEqual({ cellSpacing: 33 });
  });

  it('has a text for every hint and shows those of a copy when it opens', async () => {
    const codes = ['no_shop', 'parent_inactive', 'replacement_without_streams', 'stream_list_empty', 'stream_missing', 'same_category_device', 'outside_grid', 'value_missing', 'link_removed'];
    const { designer, post } = await open();
    post.mockResolvedValueOnce({ ...detail, id: 77, created: {}, warnings: codes.map((code) => ({ code })) });
    expect(await designer.saveAsCopy()).toBe(77);
    await designer.load();
    expect(designer.notice.value).toEqual({ type: 'warning', text: ['designer.conflict.copied', ...codes.filter((code) => code !== 'stream_list_empty').map((code) => `emotionHints.warning.${code}`)].map((key) => i18n.global.t(key)).join(' ') });
    await designer.load();
    expect(designer.notice.value).toBeNull();
    // without hints it is still said that this is the copy
    expect(await designer.saveAsCopy()).toBe(77);
    await designer.load();
    expect(designer.notice.value).toEqual({ type: 'success', text: i18n.global.t('designer.conflict.copied') });
  });

  it('takes the settings of free areas into a copy, or leaves them out if refused', async () => {
    const autofill = { active: true, rows: 4, tiles: {}, sources: [{ type: 'stream', streamId: 3 }], onlyAvailable: false, imageOnly: false, noBorder: false, loadMore: false };
    const page = await open((emotion) => { emotion.autofill = autofill as never; });
    page.post.mockRejectedValueOnce(problem(422, { errors: [{ field: 'autofill.sources.0.streamId', code: 'unknown' }] }));
    page.answers.push('confirm');
    expect(await page.designer.saveAsCopy()).toBe(77);
    expect(page.questions[0]?.items).toEqual([i18n.global.t('designer.conflict.autofill')]);
    expect(page.post.mock.calls.map((call) => (call[1] as { autofill?: unknown }).autofill)).toEqual([autofill, undefined]);
    // Saving leaves them alone
    await page.designer.save();
    expect(body(page.put)).not.toHaveProperty('autofill');
  });

  it('saves elements that someone else removed as new ones, if wanted', async () => {
    const page = await open();
    page.put.mockRejectedValueOnce(problem(422, { errors: [{ field: 'elements.0.id', code: 'unknown' }] }));
    page.answers.push('confirm');
    expect(await page.designer.save(true)).toBe(true);
    expect(page.questions).toHaveLength(1);
    expect(body(page.put, 1)).toMatchObject({ force: true });
    expect(body(page.put, 1).elements.find(({ key }) => key === 'e101')).toMatchObject({ id: null });
  });

  it('shows the grid of an unknown mode only, but its contents can change', async () => {
    const page = await open((emotion) => { emotion.settings.mode = 'example-mosaic'; });
    const { designer } = page;
    expect([designer.canArrange.value, designer.canEdit.value]).toEqual([false, true]);
    expect(await designer.addElement(banner)).toBeNull();
    designer.setCssClass('e101', 'other');
    expect(designer.dirty.value).toBe(true);
    // never without a yes, also if no element changes
    expect(await designer.changeMode('fluid')).toBe(false);
    expect(designer.layout.value.mode).toBe('example-mosaic');
    page.answers.push('confirm');
    expect(await designer.changeMode('fluid')).toBe(true);
    expect([designer.canArrange.value, designer.state.value.cellHeight]).toEqual([true, 185]);
  });

  it('names the elements that lose their place with fewer columns, for all views', async () => {
    const page = await open();
    expect(await page.designer.changeColumns(2)).toBe(false);
    expect(page.questions[0]?.items?.length).toBeGreaterThan(0);
    expect(page.designer.layout.value.cols).toBe(4);
    page.answers.push('confirm');
    expect(await page.designer.changeColumns(2)).toBe(true);
    await page.designer.save();
    expect(body(page.put).settings).toMatchObject({ cols: 2 });
  });

  it('puts a class back as it was stored', async () => {
    const { designer } = await open();
    designer.setCssClass('e101', 'other');
    designer.setCssClass('e101', 'example-class');
    expect(designer.dirty.value).toBe(false);
    designer.setCssClass('e102', 'x');
    designer.setCssClass('e102', '');
    expect(designer.dirty.value).toBe(false);
  });

  it('says why nothing could be loaded', async () => {
    const { designer } = await open();
    useSessionStore().use({ get: vi.fn().mockRejectedValue(problem(404)) } as unknown as AdminApiClient);
    await designer.load();
    expect([designer.loadError.value, designer.loading.value]).toEqual(['designer.load.notFound', false]);
  });
});
