// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// State of the designer page: loading, views, actions with their questions, undo and saving. What a change does is
// decided by the pure functions (layout.ts, history.ts, document.ts); grid, table and dialogs only call this.
import { computed, type ComputedRef, ref, type Ref, type ShallowRef, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { EmotionPresetDraft } from '../../api/types/emotion-transfer';
import type { Emotion, EmotionChange, EmotionComponent, EmotionPreview, SavedEmotion } from '../../api/types/emotions';
import { problemKey, type SaveMessage, useSave } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { previewProblemKey } from '../emotion-preview/usePagePreview';
import { hintTexts } from '../emotions/hints';
import { loadOtherChange, type OtherChange } from '../emotions/otherChange';
import {
  addProblem, copyBody, dataOf, type DesignerField, elementProblems, type ElementProblem, fieldsOf, findProblems, isCssClass, type LeftOut, newElement, openEmotion, type PreparedChange, prepareChange, presetState, savedChanges, withValue,
} from './document';
import { afterSaving, currentState, type DesignerState, type ElementData, type History, mapStates, record, redo, redoText, startHistory, type StepText, undo, undoText } from './history';
import {
  add, addRows, baseFromDesktop, cellHeightOf, conflicts, copyView, duplicate, elementOf, firstFreeSpot, hide, move, place, readingOrder, remove, removeRow, resize, sameLayout, setColumns, setMode, show, sizeOf,
} from './layout';
import type { AskQuestion } from './questions';
import { emotionRegistry, type EmotionRegistry } from './registry';
import { type Alias, type Effect, type ElementValue, type Layout, type Rect, type Refusal, type Result, VIEWS } from './types';

export interface DesignerOptions {
  id: () => number;
  ask: AskQuestion;
  /** Text of an element for messages, e.g. "Banner: Winter" */
  label: (key: string) => string;
  /** Read aloud, not shown */
  announce: (text: string) => void;
  registry?: EmotionRegistry;
}

export interface Designer {
  emotion: ShallowRef<Emotion | null>;
  components: ShallowRef<ReadonlyMap<number, EmotionComponent>>;
  loading: Ref<boolean>;
  /** Key of the text */
  loadError: Ref<string | null>;
  load: () => Promise<void>;
  state: ComputedRef<DesignerState>;
  layout: ComputedRef<Layout>;
  saved: ShallowRef<DesignerState>;
  dirty: ComputedRef<boolean>;
  canEdit: ComputedRef<boolean>;
  canCreate: ComputedRef<boolean>;
  /** Places can be changed: right and a mode the designer knows */
  canArrange: ComputedRef<boolean>;
  view: Ref<Alias>;
  /** Views a change applies to, the shown one is always part of it */
  views: ComputedRef<Alias[]>;
  selected: Ref<string | null>;
  problems: Ref<ElementProblem[]>;
  conflictsHere: ComputedRef<ReturnType<typeof conflicts>>;
  /** Refused action or a hint */
  notice: Ref<SaveMessage | null>;
  undoStep: ComputedRef<StepText | null>;
  redoStep: ComputedRef<StepText | null>;
  saving: Ref<boolean>;
  conflict: Ref<boolean>;
  /** Who made the other change and when; null: unknown */
  otherChange: Ref<OtherChange | null>;
  message: Ref<SaveMessage | null>;
  undoStepBack: () => void;
  redoStepAgain: () => void;
  setView: (view: Alias) => void;
  connect: (view: Alias, on: boolean) => Promise<void>;
  separateAll: () => Promise<void>;
  componentOf: (key: string) => EmotionComponent | null;
  fields: (key: string) => DesignerField[];
  addable: (component: EmotionComponent) => 'plugin' | 'field' | null;
  addElement: (component: EmotionComponent, rect?: Rect) => Promise<string | null>;
  moveElement: (key: string, to: { row: number; col: number }) => Promise<boolean>;
  resizeElement: (key: string, size: { rows: number; cols: number }) => Promise<boolean>;
  placeElement: (key: string, rect: Rect) => Promise<boolean>;
  placeFree: (key: string, size?: { rows: number; cols: number }) => boolean;
  duplicateElements: (keys: readonly string[], target?: { row: number; col: number }) => Promise<string | null>;
  hideElements: (keys: readonly string[]) => void;
  showElement: (key: string) => void;
  removeElements: (keys: readonly string[]) => Promise<boolean>;
  addRow: (at: number) => void;
  removeRowAt: (at: number) => Promise<boolean>;
  changeColumns: (cols: number) => Promise<boolean>;
  changeMode: (mode: string) => Promise<boolean>;
  changeCells: (change: { cellSpacing?: number; cellHeight?: number }) => void;
  adaptReadingOrder: () => void;
  /** One step for all the given fields */
  setValues: (key: string, changes: ReadonlyArray<readonly [field: DesignerField, value: ElementValue]>) => void;
  setCssClass: (key: string, value: string) => void;
  /** Content of an element as it was, e.g. when its form was opened */
  restoreElement: (key: string, content: Pick<ElementData, 'values' | 'cssClass'>) => void;
  checkElement: (key: string) => ElementProblem[];
  /** A translation of an element was saved, which happens at once and is no step */
  setTranslated: (elementId: number, shopId: number, translated: boolean) => void;
  /** Layout and elements of a preset in a shopping world that is still empty; one step, nothing is saved */
  insertPreset: (draft: EmotionPresetDraft) => boolean;
  /** Current state for a preset; null: the saved one */
  unsavedChange: () => EmotionChange | null;
  save: (force?: boolean) => Promise<boolean>;
  /** Address of a preview with the unsaved changes; null: refused, see $problems and $message */
  preview: () => Promise<EmotionPreview | null>;
  previewing: Ref<boolean>;
  /** $problems and $message are about a preview, not about saving */
  previewRefused: Ref<boolean>;
  saveAsCopy: () => Promise<number | null>;
  /** The empty list of customer streams was removed on its own */
  streamsRemoved: (answer: SavedEmotion) => void;
  /** "Moved: ..." for the effects of an action, in the current language */
  describe: (effects: readonly Effect[]) => string;
  names: (keys: readonly string[]) => string;
  viewNames: (views: readonly Alias[]) => string;
}

/** Before anything is loaded */
export const EMPTY_STATE: DesignerState = { layout: { mode: 'fluid', rules: { sections: null, maxElementRows: null, resizeRow: true }, cols: 1, rows: 1, elements: [] }, cellSpacing: 0, cellHeight: 0, elements: {} };

/** Settings a copy can do without if the server refuses them; it is inactive, so nothing appears in the wrong place */
const COPY_WITHOUT = ['categoryIds', 'shopIds', 'customerStreamIds', 'replacementIds', 'parentId', 'templateId', 'mode', 'listingVisibility'] as const;

export function useDesigner(options: DesignerOptions): Designer {
  const { t, locale } = useI18n();
  const session = useSessionStore();
  const registry = options.registry ?? emotionRegistry;
  const { ask, announce } = options;

  const emotion = shallowRef<Emotion | null>(null);
  const components = shallowRef<ReadonlyMap<number, EmotionComponent>>(new Map());
  const loading = ref(true);
  const loadError = ref<string | null>(null);
  const history = shallowRef<History<DesignerState>>(startHistory(EMPTY_STATE));
  const saved = shallowRef<DesignerState>(EMPTY_STATE);
  const view = ref<Alias>('xl');
  const connected = ref<Alias[]>(['xl']);
  const selected = ref<string | null>(null);
  const problems = ref<ElementProblem[]>([]);
  const notice = ref<SaveMessage | null>(null);
  const otherChange = shallowRef<OtherChange | null>(null);
  const previewing = ref(false);
  const previewRefused = ref(false);
  let counter = 0;
  let prepared: PreparedChange | null = null;
  let request = 0;
  /** Message for the shopping world that is opened next */
  let nextNotice: SaveMessage | null = null;

  const state = computed(() => currentState(history.value));
  const layout = computed(() => state.value.layout);
  const views = computed(() => [...VIEWS].reverse().filter((entry) => connected.value.includes(entry)));
  const canEdit = computed(() => session.can('emotion', 'update'));
  const canCreate = computed(() => session.can('emotion', 'create'));
  const canArrange = computed(() => canEdit.value && registry.rules(layout.value.mode) !== null);
  const storedRows = computed(() => emotion.value?.settings.rows ?? 0);
  const dirty = computed(() => state.value !== saved.value && prepareChange(saved.value, state.value, storedRows.value, components.value).changed);
  const conflictsHere = computed(() => conflicts(layout.value).filter((entry) => entry.view === view.value));

  const names = (keys: readonly string[]): string => new Intl.ListFormat(locale.value, { type: 'conjunction' }).format(keys.map(options.label));
  const viewNames = (list: readonly Alias[]): string => new Intl.ListFormat(locale.value, { type: 'conjunction' }).format(list.map((entry) => t(`designer.view.${entry}`)));

  // Loading

  async function load(): Promise<void> {
    const current = ++request;
    loading.value = true;
    loadError.value = null;
    // The answer to a request that is still running belongs to the former state
    prepared = null;
    if (emotion.value?.id !== options.id()) {
      emotion.value = null;
      saved.value = EMPTY_STATE;
      history.value = startHistory(EMPTY_STATE);
    }
    try {
      const api = session.api();
      const [detail, list] = await Promise.all([api.get<Emotion>(`/emotions/${options.id()}`), api.get<{ data: EmotionComponent[] }>('/emotions/components')]);
      if (current !== request) {
        return;
      }
      components.value = new Map(list.data.map((component) => [component.id, component]));
      emotion.value = detail;
      const opened = openEmotion(detail, components.value, registry.rules);
      saved.value = opened;
      history.value = startHistory(opened);
      selected.value = null;
      problems.value = [];
      notice.value = nextNotice;
      nextNotice = null;
      clear();
      view.value = 'xl';
      // An empty world has nothing that differs; else only the shown view changes, as in the classic module
      connected.value = opened.layout.elements.length === 0 ? [...VIEWS] : ['xl'];
    } catch (error) {
      if (current !== request) {
        return;
      }
      if (!(error instanceof ApiError)) {
        throw error;
      }
      loadError.value = error.status === 404 ? 'designer.load.notFound' : error.status === 403 ? 'designer.load.forbidden' : 'designer.load.failed';
    } finally {
      if (current === request) {
        loading.value = false;
      }
    }
  }

  // Steps

  /** "Saved" is no longer true after the next change. */
  function clearSaved(): void {
    if (message.value !== null && message.value.type !== 'error') {
      message.value = null;
    }
  }

  function commit(next: Partial<DesignerState>, text: StepText, field: string | null = null): void {
    history.value = record(history.value, { ...state.value, ...next }, text, Date.now(), field);
    notice.value = null;
    clearSaved();
  }

  function steps(change: typeof undo, text: StepText | null, key: string): void {
    if (text === null) {
      return;
    }
    history.value = change(history.value);
    clearSaved();
    if (selected.value !== null && !(selected.value in state.value.elements && layout.value.elements.some((element) => element.key === selected.value))) {
      selected.value = null;
    }
    // Connected views have to look the same, otherwise the next change would treat different places as one
    connected.value = connected.value.filter((entry) => entry === view.value || sameLayout(layout.value, view.value, entry));
    problems.value = problems.value.filter((problem) => problem.key === null || layout.value.elements.some((element) => element.key === problem.key));
    announce(t(key, { step: t(text.key, text.values ?? {}) }));
  }

  // Refusals

  function refused(refusal: Refusal): void {
    const text = t(`designer.problem.${refusal.problem}`, { views: viewNames(refusal.views) });
    notice.value = { type: 'warning', text };
  }

  /** The place is taken: says by what and offers the first free one. */
  async function apply(key: string, result: Result, text: StepText, free: (() => boolean) | null): Promise<boolean> {
    if (result.ok) {
      commit({ layout: result.layout }, text);
      announcePlace(key);
      return true;
    }
    if (result.problem !== 'overlap' || free === null) {
      refused(result);
      return false;
    }
    const answer = await ask({
      title: t('designer.taken.title'),
      text: t('designer.taken.text', { names: names(result.with), views: viewNames(result.views) }),
      confirmLabel: t('designer.taken.free'),
    });

    return answer === 'confirm' && free();
  }

  function announcePlace(key: string): void {
    const place = elementOf(layout.value, key).views[view.value];
    const { rows, cols } = sizeOf(place);
    announce([
      t('designer.announce.placed', { name: options.label(key), place: t('designer.place', { row: place.startRow, col: place.startCol, height: t('designer.rowsHigh', rows), width: t('designer.colsWide', cols) }) }),
      views.value.length > 1 ? t('designer.announce.views', views.value.length) : '',
    ].join(' ').trim());
  }

  const stepOf = (action: string, key: string): StepText => ({ key: `designer.step.${action}`, values: { name: componentOf(key)?.name ?? t('designer.unknownKind') } });

  // Elements

  function componentOf(key: string): EmotionComponent | null {
    const element = state.value.elements[key];
    return element === undefined ? null : components.value.get(element.componentId) ?? null;
  }

  function fields(key: string): DesignerField[] {
    const component = componentOf(key);
    return component === null ? [] : fieldsOf(component);
  }

  const addable = (component: EmotionComponent): 'plugin' | 'field' | null => addProblem(component, registry.type(component.xType)?.form !== undefined);

  function nextKey(): string {
    counter += 1;
    return `n${counter}`;
  }

  async function addElement(component: EmotionComponent, rect?: Rect): Promise<string | null> {
    if (!canArrange.value || addable(component) !== null) {
      return null;
    }
    const key = nextKey();
    const text: StepText = { key: 'designer.step.added', values: { name: component.name } };
    const at = (where?: Rect): Result => add(layout.value, { key, limits: component.limits }, views.value, where);
    const put = (result: Result): boolean => {
      if (!result.ok) {
        refused(result);
        return false;
      }
      commit({ layout: result.layout, elements: { ...state.value.elements, [key]: newElement(component) } }, text);
      selected.value = key;
      announcePlace(key);
      return true;
    };
    const result = at(rect);
    if (result.ok || result.problem !== 'overlap') {
      return put(result) ? key : null;
    }
    const answer = await ask({
      title: t('designer.taken.title'),
      text: t('designer.taken.text', { names: names(result.with), views: viewNames(result.views) }),
      confirmLabel: t('designer.taken.free'),
    });

    return answer === 'confirm' && put(at()) ? key : null;
  }

  function insertPreset(draft: EmotionPresetDraft): boolean {
    if (!canArrange.value || emotion.value === null || layout.value.elements.length > 0) {
      return false;
    }
    commit(presetState(draft, state.value, components.value, registry.rules, nextKey), { key: 'designer.step.preset' });
    emotion.value = { ...emotion.value, media: { ...emotion.value.media, ...draft.media } };
    connected.value = connected.value.filter((entry) => entry === view.value || sameLayout(layout.value, view.value, entry));
    announce(t('designer.step.preset'));

    return true;
  }

  const unsavedChange = (): EmotionChange | null => (dirty.value ? prepareChange(saved.value, state.value, storedRows.value, components.value).body : null);

  /** First place that is free in all views the change applies to. */
  function placeFree(key: string, size = sizeOf(elementOf(layout.value, key).views[view.value])): boolean {
    const others = hide(layout.value, key, views.value);
    const spot = others.ok ? firstFreeSpot(others.layout, views.value, size) : null;
    const result: Result = spot === null ? { ok: false, problem: 'full', views: [...views.value], with: [] } : place(layout.value, key, views.value, spot);
    if (!result.ok) {
      refused(result);
      return false;
    }
    commit({ layout: result.layout }, stepOf('moved', key));
    announcePlace(key);
    return true;
  }

  const moveElement = (key: string, to: { row: number; col: number }): Promise<boolean> => apply(key, move(layout.value, key, views.value, to), stepOf('moved', key), () => placeFree(key));
  const resizeElement = (key: string, size: { rows: number; cols: number }): Promise<boolean> => apply(key, resize(layout.value, key, views.value, size), stepOf('resized', key), () => placeFree(key, size));
  const placeElement = (key: string, rect: Rect): Promise<boolean> => apply(key, place(layout.value, key, views.value, rect), stepOf('moved', key), () => placeFree(key, sizeOf(rect)));

  async function duplicateElements(keys: readonly string[], target?: { row: number; col: number }): Promise<string | null> {
    let next = layout.value;
    const elements: Record<string, ElementData> = { ...state.value.elements };
    let last: string | null = null;
    for (const key of keys) {
      const copy = nextKey();
      const source = dataOf(state.value, key);
      const result = duplicate(next, key, copy, target && { views: views.value, ...target });
      if (!result.ok && result.problem === 'overlap' && target) {
        const answer = await ask({
          title: t('designer.taken.title'),
          text: t('designer.taken.copy', { names: names(result.with), views: viewNames(result.views) }),
          confirmLabel: t('designer.taken.free'),
        });
        // From the start: saving may have given out IDs while the question was open
        return answer === 'confirm' ? duplicateElements(keys) : null;
      }
      if (!result.ok) {
        refused(result);
        return null;
      }
      next = result.layout;
      const { restored: _restored, ...content } = source;
      elements[copy] = { ...content, id: null, copyOf: source.id ?? source.copyOf };
      last = copy;
    }
    if (last !== null) {
      commit({ layout: next, elements }, keys.length === 1 ? stepOf('copied', keys[0] ?? '') : { key: 'designer.step.copiedMany', values: { n: keys.length } });
      selected.value = last;
      const place = elementOf(next, last).views[view.value];
      announce(place.visible ? t('designer.announce.copied', { name: names(keys), row: place.startRow, col: place.startCol }) : t('designer.announce.copiedHidden', { name: names(keys) }));
    }

    return last;
  }

  /** One step for all elements; without an effect none. */
  function each(keys: readonly string[], change: (current: Layout, key: string) => Result): Result {
    return keys.reduce<Result>((result, key) => {
      if (!result.ok) {
        return result;
      }
      const next = change(result.layout, key);
      return next.ok ? { ...next, effects: [...result.effects, ...next.effects] } : next;
    }, { ok: true, layout: layout.value, effects: [] });
  }

  function hideElements(keys: readonly string[]): void {
    const result = each(keys, (current, key) => hide(current, key, views.value));
    const [first] = keys;
    if (result.ok && result.effects.length > 0 && first !== undefined) {
      const text = t('designer.announce.hidden', { name: names(keys), views: viewNames(views.value) });
      commit({ layout: result.layout }, keys.length === 1 ? stepOf('hidden', first) : { key: 'designer.step.hiddenMany', values: { n: keys.length } });
      announce(text);
    }
  }

  function showElement(key: string): void {
    const result = show(layout.value, key, views.value);
    if (result.ok) {
      commit({ layout: result.layout }, stepOf('shown', key));
      announcePlace(key);
    } else {
      refused(result);
    }
  }

  async function removeElements(keys: readonly string[]): Promise<boolean> {
    const [first] = keys;
    if (!canArrange.value || first === undefined) {
      return false;
    }
    const visible = keys.some((key) => elementOf(layout.value, key).views[view.value].visible);
    const answer = await ask({
      title: t('designer.remove.title', keys.length),
      text: keys.length === 1 ? t('designer.remove.text', { name: options.label(first) }) : t('designer.remove.textMany'),
      items: keys.length === 1 ? undefined : keys.map(options.label),
      confirmLabel: t('designer.remove.confirm'),
      extraLabel: visible ? t('designer.remove.hide', views.value.length) : undefined,
      danger: true,
    });
    if (answer === 'extra') {
      hideElements(keys);
      return true;
    }
    const result = each(keys, remove);
    if (answer !== 'confirm' || !result.ok) {
      return false;
    }
    const text = t('designer.announce.removed', { name: names(keys) });
    const step = keys.length === 1 ? stepOf('removed', first) : { key: 'designer.step.removedMany', values: { n: keys.length } };
    // The content goes with the element; undoing brings back the whole state
    commit({ layout: result.layout, elements: Object.fromEntries(Object.entries(state.value.elements).filter(([key]) => !keys.includes(key))) }, step);
    if (selected.value !== null && keys.includes(selected.value)) {
      selected.value = null;
    }
    problems.value = problems.value.filter((problem) => problem.key === null || !keys.includes(problem.key));
    announce(text);

    return true;
  }

  // Rows, columns and mode

  function describe(effects: readonly Effect[]): string {
    const count = (type: Effect['type']): number => new Set(effects.filter((effect) => effect.type === type).map((effect) => effect.key)).size;
    const parts = (['moved', 'shortened', 'hidden'] as const).filter((type) => count(type) > 0).map((type) => t(`designer.effect.${type}`, count(type)));
    const kept = effects.filter((effect) => effect.type === 'rowsKept').map((effect) => effect.view);

    return [parts.length > 0 ? `${new Intl.ListFormat(locale.value, { type: 'conjunction' }).format(parts)}.` : '', kept.length > 0 ? t('designer.effect.rowsKept', { views: viewNames(kept) }) : ''].filter(Boolean).join(' ');
  }

  /** Names of the elements that get hidden or smaller, each once. */
  function affected(effects: readonly Effect[]): string[] {
    return [...new Set(effects.filter((effect) => effect.type === 'hidden' || effect.type === 'shortened').map((effect) => effect.key ?? ''))].map(options.label);
  }

  /**
   * Asks if elements get hidden or smaller, or always with $always, then records the step. The change is calculated anew
   * after the question: saving may have given out IDs and base positions while it was open.
   */
  async function applyAll(change: () => Result, question: { title: string; confirmLabel: string; text?: string }, text: StepText, more: Partial<DesignerState> = {}, always = false): Promise<boolean> {
    let result = change();
    if (!result.ok) {
      refused(result);
      return false;
    }
    const items = affected(result.effects);
    if (items.length > 0 || always) {
      if (await ask({ ...question, text: [question.text, describe(result.effects)].filter(Boolean).join(' '), items }) !== 'confirm') {
        return false;
      }
      result = change();
      if (!result.ok) {
        refused(result);
        return false;
      }
    }
    commit({ layout: result.layout, ...more }, text);
    const kept = result.effects.filter((effect) => effect.type === 'rowsKept');
    if (kept.length > 0) {
      // The number of rows does not change: without a word it looks as if nothing had happened
      notice.value = { type: 'warning', text: describe(kept) };
    }
    announce([t(text.key, text.values ?? {}), describe(result.effects)].join('. '));

    return true;
  }

  function addRow(at: number): void {
    const count = layout.value.rules.sections ?? 1;
    const result = addRows(layout.value, count === 1 ? at : Math.floor((at - 1) / count) * count + 1, count, views.value);
    if (result.ok) {
      commit({ layout: result.layout }, { key: 'designer.step.rowAdded' });
      announce([t('designer.step.rowAdded'), describe(result.effects)].join('. '));
    } else {
      refused(result);
    }
  }

  const removeRowAt = (at: number): Promise<boolean> => applyAll(
    () => removeRow(layout.value, at, views.value),
    { title: t('designer.row.removeTitle', { row: at }), text: t('designer.row.removeText', { views: viewNames(views.value) }), confirmLabel: t('designer.row.remove') },
    { key: 'designer.step.rowRemoved' },
  );

  function changeColumns(cols: number): Promise<boolean> {
    if (cols === layout.value.cols) {
      return Promise.resolve(true);
    }
    return applyAll(() => setColumns(layout.value, cols), { title: t('designer.columns.title', { cols }), text: t('designer.columns.text'), confirmLabel: t('designer.apply') }, { key: 'designer.step.columns', values: { cols } });
  }

  function changeMode(mode: string): Promise<boolean> {
    if (mode === layout.value.mode) {
      return Promise.resolve(true);
    }
    // There is no way back to a mode the designer does not know, except by undoing
    const unknown = registry.rules(layout.value.mode) === null;
    return applyAll(
      () => setMode(layout.value, mode, registry.rules(mode) ?? undefined),
      { title: t('designer.mode.title'), text: t(unknown ? 'designer.mode.unknown' : 'designer.columns.text'), confirmLabel: t('designer.apply') },
      { key: 'designer.step.mode' },
      { cellHeight: cellHeightOf(mode) ?? state.value.cellHeight },
      unknown,
    );
  }

  function changeCells(change: { cellSpacing?: number; cellHeight?: number }): void {
    const next = { ...state.value, ...change };
    if (next.cellSpacing !== state.value.cellSpacing || next.cellHeight !== state.value.cellHeight) {
      commit(change, { key: change.cellHeight === undefined ? 'designer.step.spacing' : 'designer.step.height' }, `grid.${Object.keys(change)[0] ?? ''}`);
    }
  }

  function adaptReadingOrder(): void {
    const before = readingOrder(layout.value);
    const next = baseFromDesktop(layout.value);
    if (readingOrder(next).join() !== before.join() || next.elements.some((element, index) => element !== layout.value.elements[index])) {
      commit({ layout: next }, { key: 'designer.step.order' });
    }
    announce(t('designer.order.done'));
  }

  // Views

  function setView(next: Alias): void {
    view.value = next;
    if (!connected.value.includes(next)) {
      connected.value = [next];
    }
  }

  async function connect(other: Alias, on: boolean): Promise<void> {
    if (other === view.value) {
      return;
    }
    if (!on) {
      connected.value = connected.value.filter((entry) => entry !== other);
      return;
    }
    if (!sameLayout(layout.value, view.value, other)) {
      let result = copyView(layout.value, view.value, [other]);
      if (!result.ok) {
        refused(result);
        return;
      }
      const answer = await ask({
        title: t('designer.connect.title', { view: t(`designer.view.${other}`) }),
        text: t('designer.connect.text', { view: t(`designer.view.${view.value}`), effects: describe(result.effects) }),
        items: affected(result.effects),
        confirmLabel: t('designer.connect.confirm'),
        cancelLabel: t('designer.connect.cancel'),
      });
      result = copyView(layout.value, view.value, [other]);
      if (answer !== 'confirm' || !result.ok) {
        return;
      }
      commit({ layout: result.layout }, { key: 'designer.step.connected', values: { view: t(`designer.view.${other}`) } });
    }
    connected.value = [...connected.value, other];
    announce(t('designer.announce.connected', { views: viewNames(views.value) }));
  }

  async function separateAll(): Promise<void> {
    if (await ask({ title: t('designer.separate.title'), text: t('designer.separate.text'), confirmLabel: t('designer.separate.confirm') }) === 'confirm') {
      connected.value = [view.value];
    }
  }

  // Content

  function setElement(key: string, element: ElementData, field: string | null): void {
    if (element === state.value.elements[key]) {
      return;
    }
    commit({ elements: { ...state.value.elements, [key]: element } }, stepOf('edited', key), field === null ? null : `${key}.${field}`);
    problems.value = problems.value.filter((problem) => problem.key !== key || problem.field !== field);
  }

  function savedElement(key: string): ElementData | null {
    return dataOf(state.value, key).id === null ? null : saved.value.elements[key] ?? null;
  }

  function setValues(key: string, changes: ReadonlyArray<readonly [DesignerField, ElementValue]>): void {
    const before = savedElement(key)?.values ?? null;
    setElement(key, changes.reduce((element, [field, value]) => withValue(field, element, before, value), dataOf(state.value, key)), changes.length === 1 ? changes[0]?.[0].name ?? null : null);
  }

  function setCssClass(key: string, value: string): void {
    const element = dataOf(state.value, key);
    // null and an empty text look the same: keep what is stored
    const before = savedElement(key)?.cssClass ?? null;
    const cssClass = value === (before ?? '') ? before : value === '' ? null : value;
    if (cssClass !== element.cssClass) {
      setElement(key, { ...element, cssClass }, 'cssClass');
      if (value.length > 0 && !isCssClass(value)) {
        problems.value = [...problems.value, { key, field: 'cssClass', code: 'format' }];
      }
    }
  }

  function restoreElement(key: string, { values, cssClass }: Pick<ElementData, 'values' | 'cssClass'>): void {
    const element = dataOf(state.value, key);
    if (element.values !== values || element.cssClass !== cssClass) {
      setElement(key, { ...element, values, cssClass }, null);
      problems.value = problems.value.filter((problem) => problem.key !== key);
    }
  }

  function setTranslated(elementId: number, shopId: number, translated: boolean): void {
    const current = emotion.value;
    if (current === null) {
      return;
    }
    emotion.value = { ...current, elements: current.elements.map((element) => (element.id !== elementId ? element : {
      ...element, translatedShopIds: [...element.translatedShopIds.filter((id) => id !== shopId), ...(translated ? [shopId] : [])],
    })) };
  }

  function findAll(): ElementProblem[] {
    return findProblems(saved.value, state.value, components.value, registry.validate);
  }

  function checkElement(key: string): ElementProblem[] {
    const own = findAll().filter((problem) => problem.key === key);
    problems.value = [...problems.value.filter((problem) => problem.key !== key), ...own];

    return own;
  }

  // Saving

  const { saving, conflict, errors, message, save: send, clear } = useSave<EmotionChange, SavedEmotion>({
    path: () => `/emotions/${options.id()}`,
    changed: () => emotion.value?.changed ?? null,
    done: (answer) => {
      if (prepared === null) {
        return;
      }
      // Input during the request stays: the answer only adds the IDs
      const changes = savedChanges(saved.value, prepared, answer.created ?? {});
      saved.value = afterSaving(prepared.sent, changes);
      history.value = mapStates(history.value, (entry) => afterSaving(entry, changes));
      emotion.value = answer;
    },
    problemKey: (problem) => (problem.status === 422 && problem.errors?.some((error) => error.field.startsWith('elements')) ? 'designer.save.incomplete' : null),
  });

  /** Name of a saved element by its ID */
  function savedLabel(id: number): string | null {
    const [key] = Object.entries(state.value.elements).find(([, element]) => element.id === id) ?? [];

    return key === undefined ? null : options.label(key);
  }

  /** Message with the hints of the server; null: there are none. StreamListEmpty.vue shows the one about nobody itself. */
  function withWarnings(done: string, { warnings = [] }: SavedEmotion, elementName?: (id: number) => string | null): SaveMessage | null {
    const hints = hintTexts(warnings.filter(({ code }) => code !== 'stream_list_empty'), t, elementName);

    return hints.length === 0 ? null : { type: 'warning', text: [done, ...hints].join(' ') };
  }

  /** Saved in the meantime by StreamListEmpty.vue: only what belongs to the stored state, the input stays */
  function streamsRemoved({ changed, modifiedAt, warnings, settings }: SavedEmotion): void {
    if (emotion.value !== null) {
      emotion.value = { ...emotion.value, changed, modifiedAt, warnings, settings: { ...emotion.value.settings, customerStreamIds: settings.customerStreamIds } };
    }
  }

  const save = (force = false): Promise<boolean> => persist(force, false);

  /** $confirmed: the user knows already that elements lose their translations. */
  async function persist(force: boolean, confirmed: boolean): Promise<boolean> {
    if (saving.value || !canEdit.value || emotion.value === null) {
      return false;
    }
    clear();
    previewRefused.value = false;
    notice.value = null;
    problems.value = findAll();
    if (problems.value.length > 0) {
      message.value = { type: 'error', text: t('designer.save.incomplete') };
      return false;
    }
    const restored = layout.value.elements.filter(({ key }) => state.value.elements[key]?.restored === true).map(({ key }) => key);
    if (restored.length > 0 && !confirmed) {
      const answer = await ask({ title: t('designer.restored.title', restored.length), text: t('designer.restored.text'), items: restored.map(options.label), confirmLabel: t('designer.save.save') });
      if (answer !== 'confirm') {
        return false;
      }
    }
    prepared = prepareChange(saved.value, state.value, storedRows.value, components.value, force);
    const { keys } = prepared;
    if (await send(prepared.body, force)) {
      message.value = withWarnings(t('save.saved'), emotion.value as SavedEmotion, savedLabel) ?? message.value;
      return true;
    }
    problems.value = elementProblems(errors.value, keys);
    if (conflict.value) {
      otherChange.value = await loadOtherChange(session.api(), emotion.value);
    }
    return offerNewElements(force);
  }

  /** Someone else removed elements that are still here: they can be saved as new ones. */
  async function offerNewElements(force: boolean): Promise<boolean> {
    const gone = problems.value.filter((problem) => problem.key !== null && problem.field === null && problem.code === 'unknown').flatMap((problem) => (problem.key === null ? [] : [problem.key]));
    const ids = gone.flatMap((key) => state.value.elements[key]?.id ?? []);
    if (ids.length === 0) {
      return false;
    }
    const answer = await ask({ title: t('designer.gone.title', ids.length), text: t('designer.gone.text'), items: gone.map(options.label), confirmLabel: t('designer.gone.confirm') });
    if (answer !== 'confirm') {
      return false;
    }
    const changes = { created: {}, deleted: ids, placesSent: false };
    saved.value = afterSaving(saved.value, changes);
    history.value = mapStates(history.value, (entry) => afterSaving(entry, changes));

    return persist(force, true);
  }

  /**
   * In a new shopping world everything counts as new: the server also refuses what may stay in the old one, e.g. gaps,
   * elements on top of each other or of an inactive plugin. The copy then works without it, if wanted. Old links that are
   * no longer allowed are emptied by the server and named afterwards.
   */
  async function sendCopy(without: LeftOut): Promise<number | null> {
    const source = emotion.value;
    if (source === null) {
      return null;
    }
    const copy = copyBody(source, state.value, t('designer.conflict.copyName', { name: source.settings.name }), components.value, without);
    try {
      const created = await session.api().post<SavedEmotion>('/emotions', { ...copy, emptyOldLinks: true });
      const keys = new Map(Object.entries(created.created ?? {}).map(([key, id]) => [id, key]));
      const labelOf = (id: number): string | null => {
        const key = keys.get(id);
        return key === undefined ? null : options.label(key);
      };
      nextNotice = withWarnings(t('designer.conflict.copied'), created, labelOf) ?? { type: 'success', text: t('designer.conflict.copied') };
      return created.id;
    } catch (error) {
      const refused = error instanceof ApiError && error.problem.status === 422 ? error.problem.errors ?? [] : [];
      const elements = [...new Set(elementProblems(refused, copy.elements.map(({ key }) => key ?? '')).flatMap(({ key }) => key ?? []))];
      const attributes = [...new Set(refused.flatMap(({ field }) => (field.startsWith('attributes.') ? field.slice('attributes.'.length) : [])))];
      // e.g. a deleted record, which only the old shopping world may keep. What was left out already does not help again
      const settings = COPY_WITHOUT.filter((name) => !without.settings.includes(name) && refused.some(({ field }) => field === ['settings', name].join('.')));
      const autofill = !without.autofill && refused.some(({ field }) => field === 'autofill' || field.startsWith('autofill.'));
      if (elements.length + attributes.length + settings.length === 0 && !autofill) {
        throw error;
      }
      const answer = await ask({
        title: t('designer.conflict.partTitle'),
        text: t('designer.conflict.partText'),
        items: [...elements.map(options.label), ...attributes.map((name) => t('designer.conflict.attribute', { name })), ...settings.map((name) => t(`designer.conflict.setting.${name}`)), ...(autofill ? [t('designer.conflict.autofill')] : [])],
        confirmLabel: t('designer.conflict.partConfirm'),
      });
      return answer === 'confirm' ? sendCopy({ elements: [...without.elements, ...elements], attributes: [...without.attributes, ...attributes], settings: [...without.settings, ...settings], autofill: without.autofill || autofill }) : null;
    }
  }

  async function saveAsCopy(): Promise<number | null> {
    if (emotion.value === null || saving.value || !canCreate.value) {
      return null;
    }
    saving.value = true;
    try {
      return await sendCopy({ elements: [], attributes: [], settings: [], autofill: false });
    } catch (error) {
      if (!(error instanceof ApiError)) {
        throw error;
      }
      notice.value = { type: 'error', text: t('designer.conflict.copyFailed', { reason: t(problemKey(error.problem)) }) };
      return null;
    } finally {
      saving.value = false;
    }
  }

  /** The draft is checked as when saving, but nothing is saved; an open conflict stays, only saving can solve it. */
  async function preview(): Promise<EmotionPreview | null> {
    if (previewing.value || saving.value || !canEdit.value || emotion.value === null) {
      return null;
    }
    const refuse = (found: ElementProblem[], text: string): null => {
      problems.value = found;
      previewRefused.value = true;
      message.value = { type: 'error', text };
      return null;
    };
    message.value = null;
    problems.value = findAll();
    if (problems.value.length > 0) {
      return refuse(problems.value, t('emotionPreview.refused'));
    }
    const { body, keys } = prepareChange(saved.value, state.value, storedRows.value, components.value);
    previewing.value = true;
    try {
      return await session.api().post<EmotionPreview>(`/emotions/${options.id()}/preview`, body);
    } catch (error) {
      if (!(error instanceof ApiError)) {
        throw error;
      }
      const { problem } = error;
      return refuse(problem.status === 422 ? elementProblems(problem.errors ?? [], keys) : [], t(previewProblemKey(problem)));
    } finally {
      previewing.value = false;
    }
  }

  return {
    emotion, components, loading, loadError, load, state, layout, saved, dirty, canEdit, canCreate, canArrange, view, views, selected, problems, conflictsHere, notice,
    undoStep: computed(() => undoText(history.value)),
    redoStep: computed(() => redoText(history.value)),
    saving, conflict, otherChange, message,
    undoStepBack: () => steps(undo, undoText(history.value), 'designer.announce.undone'),
    redoStepAgain: () => steps(redo, redoText(history.value), 'designer.announce.redone'),
    setView, connect, separateAll, componentOf, fields, addable, addElement, moveElement, resizeElement, placeElement, placeFree, duplicateElements, hideElements, showElement, removeElements, addRow, removeRowAt,
    changeColumns, changeMode, changeCells, adaptReadingOrder, setValues, setCssClass, restoreElement, checkElement, setTranslated, insertPreset, unsavedChange, save, preview, previewing, previewRefused, saveAsCopy, streamsRemoved, describe, names, viewNames,
  };
}
