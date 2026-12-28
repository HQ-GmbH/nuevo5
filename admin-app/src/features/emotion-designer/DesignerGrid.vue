<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Grid of the designer. For the keyboard it is a list box with one tab stop; handles and numbers are for the mouse only,
// as keys, buttons and the dialog "position and size" do the same. Keys: keyboard.ts, checks: layout.ts.
import { mdiArrowAll, mdiCheck, mdiClose } from '@mdi/js';
import { computed, nextTick, onBeforeUnmount, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import MediaPreview from '../../components/MediaPreview.vue';
import type { EmotionComponent } from '../../api/types/emotions';
import ElementSummary from './ElementSummary.vue';
import { focusAfterRemoval, keyAction, neighbour, stepTarget, visibleOrder } from './keyboard';
import { elementOf, place, sizeOf } from './layout';
import type { GridOverlay } from './overlays';
import type { Rect, Refusal } from './types';
import type { Designer } from './useDesigner';
import type { ElementText } from './useElementTexts';

const props = defineProps<{
  designer: Designer;
  texts: ReadonlyMap<string, ElementText>;
  warnings: (key: string) => string[];
  label: (key: string) => string;
  overlays?: readonly GridOverlay[];
  /** Height of a row in pixels */
  rowHeight?: number;
}>();
const emit = defineEmits<{
  /** Open the form; with the focus in its first field */
  edit: [key: string];
  announce: [text: string];
  save: [];
  /** Nothing is left to focus here */
  focusLibrary: [];
  /** Click beside the elements */
  clear: [];
}>();
const { t } = useI18n();
const { layout, view, views, selected, canArrange, canEdit } = props.designer;

/** Space between the cells in pixels, also in the styles below */
const GAP = 8;
/** Pixels the mouse has to move before a click becomes dragging */
const THRESHOLD = 5;

const frame = ref<HTMLElement | null>(null);
const order = computed(() => visibleOrder(layout.value, view.value));
const active = ref<string | null>(null);
/** The one element the tab key reaches */
const tabStop = computed(() => [active.value, selected.value].find((key) => key !== null && order.value.includes(key)) ?? order.value[0] ?? null);
const shownOverlays = computed(() => (props.overlays ?? []).filter((overlay) => overlay.view === view.value));
/** Overlays may need more rows than the grid has; they are not part of the layout */
const overlayRows = computed(() => Math.max(0, ...shownOverlays.value.map(({ rect }) => rect.endRow)));

const area = (rect: Rect): Record<string, string> => ({ gridRow: `${rect.startRow + 1} / ${rect.endRow + 2}`, gridColumn: `${rect.startCol + 1} / ${rect.endCol + 2}` });
/** Old worlds have elements beyond the last column; the browser would add columns for them */
const clipped = (rect: Rect): Rect => {
  const startCol = Math.min(Math.max(rect.startCol, 1), layout.value.cols);
  return { ...rect, startCol, endCol: Math.max(startCol, Math.min(rect.endCol, layout.value.cols)) };
};

function placeText(rect: Rect): string {
  const { rows, cols } = sizeOf(rect);
  return t('designer.place', { row: rect.startRow, col: rect.startCol, height: t('designer.rowsHigh', rows), width: t('designer.colsWide', cols) });
}

function optionLabel(key: string): string {
  // begins with what is visible in the tile, in the same order, for those who control the page by voice
  return [props.label(key), ...(selected.value === key ? [t('designer.grid.selected')] : []), ...props.warnings(key), placeText(elementOf(layout.value, key).views[view.value])].join('. ');
}

function problemText(refusal: Refusal): string {
  return refusal.problem === 'overlap' ? t('designer.grid.taken', { names: props.designer.names(refusal.with) }) : t(`designer.problem.${refusal.problem}`, { views: props.designer.viewNames(refusal.views) });
}

/** Element or target that is being moved: by keyboard (picked up) or by mouse */
interface Target {
  mode: 'keyboard' | 'move' | 'resize' | 'new';
  key: string | null;
  component: EmotionComponent | null;
  rect: Rect;
  /** null: the place is possible */
  refusal: Refusal | null;
}
const target = shallowRef<Target | null>(null);
const moving = computed(() => target.value?.mode === 'keyboard');
const targetProblem = computed(() => (target.value?.refusal ? problemText(target.value.refusal) : ''));
const targetName = computed(() => (target.value === null ? '' : target.value.key !== null ? props.label(target.value.key) : target.value.component?.name ?? ''));

function refusalFor(key: string | null, rect: Rect): Refusal | null {
  // a new element is checked like one that is hidden so far: only the taken cells count here
  if (key !== null) {
    const result = place(layout.value, key, views.value, rect);
    return result.ok ? null : result;
  }
  const taken = layout.value.elements.filter((element) => views.value.some((name) => {
    const other = element.views[name];
    return other.visible && other.startRow <= rect.endRow && rect.startRow <= other.endRow && other.startCol <= rect.endCol && rect.startCol <= other.endCol;
  }));
  return taken.length === 0 ? null : { ok: false, problem: 'overlap', views: [...views.value], with: taken.map((element) => element.key) };
}

// Keyboard

async function focusElement(key: string): Promise<void> {
  active.value = key;
  await nextTick();
  frame.value?.querySelector<HTMLElement>(`[data-key="${key}"]`)?.focus();
}

function announceTarget(): void {
  if (target.value !== null) {
    emit('announce', `${placeText(target.value.rect)}. ${targetProblem.value || t('designer.grid.free')}`);
  }
}

async function onKey(event: KeyboardEvent): Promise<void> {
  const key = tabStop.value;
  const action = keyAction(event, { focus: moving.value ? 'moving' : 'grid', readonly: false });
  if (action === null || key === null) {
    return;
  }
  event.preventDefault();
  event.stopPropagation();
  if (event.repeat && ['remove', 'duplicate', 'pickUp', 'drop', 'save'].includes(action.type)) {
    return;
  }
  switch (action.type) {
    case 'focus': {
      const next = neighbour(layout.value, view.value, key, action.direction);
      return next === null ? undefined : focusElement(next);
    }
    case 'first':
    case 'last': {
      const next = action.type === 'first' ? order.value[0] : order.value.at(-1);
      return next === undefined ? undefined : focusElement(next);
    }
    case 'edit':
      emit('edit', key);
      return;
    case 'save':
      emit('save');
      return;
    case 'undo':
    case 'redo':
      return canEdit.value ? stepAndFocus(action.type, key) : undefined;
    default:
  }
  if (!canArrange.value) {
    return;
  }
  switch (action.type) {
    case 'pickUp': {
      const { startRow, startCol, endRow, endCol } = elementOf(layout.value, key).views[view.value];
      selected.value = key;
      target.value = { mode: 'keyboard', key, component: null, rect: { startRow, startCol, endRow, endCol }, refusal: null };
      emit('announce', t('designer.grid.pickedUp', { name: props.label(key), place: placeText(target.value.rect) }));
      return;
    }
    case 'shift':
    case 'resize':
      if (target.value !== null) {
        const rect = stepTarget(layout.value, key, target.value.rect, action.type, action.direction);
        target.value = { ...target.value, rect, refusal: refusalFor(key, rect) };
        announceTarget();
        await nextTick();
        frame.value?.querySelector('.designer-grid__target')?.scrollIntoView({ block: 'nearest' });
      }
      return;
    case 'drop':
      if (target.value?.refusal) {
        emit('announce', t('designer.grid.cannotDrop', { reason: targetProblem.value }));
      } else if (target.value !== null) {
        const { rect } = target.value;
        target.value = null;
        await props.designer.placeElement(key, rect);
        // its option moves to another place of the list, which takes the focus away
        if (order.value.includes(key)) {
          await focusElement(key);
        }
      }
      return;
    case 'cancel':
      cancelMoving();
      return;
    case 'duplicate': {
      const copy = await props.designer.duplicateElements([key]);
      return copy !== null && order.value.includes(copy) ? focusElement(copy) : undefined;
    }
    case 'remove':
      return removeAndFocus(key);
    default:
  }
}

async function stepAndFocus(type: 'undo' | 'redo', key: string): Promise<void> {
  const before = order.value;
  if (type === 'undo') {
    props.designer.undoStepBack();
  } else {
    props.designer.redoStepAgain();
  }
  await refocus(before, key);
}

/** The focused element may be gone; without this the focus would start again at the top of the page. */
async function refocus(before: readonly string[], key: string): Promise<void> {
  const next = order.value.includes(key) ? key : focusAfterRemoval(before, key);
  if (next !== null && order.value.includes(next)) {
    await focusElement(next);
  } else if (order.value[0] !== undefined) {
    await focusElement(order.value[0]);
  } else {
    emit('focusLibrary');
  }
}

async function removeAndFocus(key: string): Promise<void> {
  const before = order.value;
  if (await props.designer.removeElements([key])) {
    await refocus(before, key);
  }
}

function cancelMoving(): void {
  if (moving.value) {
    target.value = null;
    emit('announce', t('designer.grid.cancelled'));
  }
}

function onFocusOut(event: FocusEvent): void {
  if (!(event.relatedTarget instanceof Node && frame.value?.contains(event.relatedTarget))) {
    cancelMoving();
  }
}

// Mouse and touch

function onFrameClick(event: MouseEvent): void {
  if (event.target instanceof Element && event.target.closest('[data-key]') === null) {
    emit('clear');
  }
}

interface Cells { left: number; top: number; width: number; height: number }

/** Place and size of the first cell on the screen; all cells are equal. */
function cells(): Cells | null {
  const box = frame.value?.querySelector('.designer-grid__row')?.getBoundingClientRect();
  return box === undefined ? null : { left: box.left, top: box.top, width: (box.width - GAP * (layout.value.cols - 1)) / layout.value.cols, height: box.height };
}

function cellAt(event: PointerEvent, { left, top, width, height }: Cells): { row: number; col: number } {
  return { row: Math.floor((event.clientY - top) / (height + GAP)) + 1, col: Math.floor((event.clientX - left) / (width + GAP)) + 1 };
}

const between = (value: number, low: number, high: number): number => Math.max(low, Math.min(value, high));
let stopTracking: (() => void) | null = null;

/** Follows the pointer until it is released; $done gets null when Escape or the system ends it. */
function track(event: PointerEvent, moved: (event: PointerEvent) => void, done: (event: PointerEvent | null) => void): void {
  const element = event.currentTarget as HTMLElement;
  let dragging = false;
  const move = (next: PointerEvent): void => {
    if (next.pointerId !== event.pointerId) {
      return;
    }
    if (!dragging && Math.hypot(next.clientX - event.clientX, next.clientY - event.clientY) < THRESHOLD) {
      return;
    }
    if (!dragging) {
      dragging = true;
      element.setPointerCapture(event.pointerId);
    }
    const edge = next.clientY < 90 ? -16 : next.clientY > window.innerHeight - 50 ? 16 : 0;
    if (edge !== 0) {
      window.scrollBy(0, edge);
    }
    moved(next);
  };
  const end = (last: PointerEvent | null): void => {
    stopTracking?.();
    if (dragging) {
      // the browser reports a click after dragging, which would select or add once more
      const swallow = (click: MouseEvent): void => { click.stopPropagation(); click.preventDefault(); };
      window.addEventListener('click', swallow, { capture: true, once: true });
      setTimeout(() => window.removeEventListener('click', swallow, { capture: true }));
      done(last);
    }
  };
  const up = (last: PointerEvent): void => { if (last.pointerId === event.pointerId) { end(last); } };
  const cancel = (): void => end(null);
  const key = (press: KeyboardEvent): void => {
    if (dragging && press.key === 'Escape') {
      press.preventDefault();
      press.stopPropagation();
      end(null);
    }
  };
  stopTracking?.();
  // on the window: a fast mouse has left the element before it is captured
  window.addEventListener('pointermove', move);
  window.addEventListener('pointerup', up);
  window.addEventListener('pointercancel', cancel);
  window.addEventListener('keydown', key, { capture: true });
  stopTracking = () => {
    window.removeEventListener('pointermove', move);
    window.removeEventListener('pointerup', up);
    window.removeEventListener('pointercancel', cancel);
    window.removeEventListener('keydown', key, { capture: true });
    if (element.hasPointerCapture(event.pointerId)) {
      element.releasePointerCapture(event.pointerId);
    }
    stopTracking = null;
  };
}
/** From pressing the button until it is released */
const dragging = (): boolean => stopTracking !== null;
onBeforeUnmount(() => stopTracking?.());

function show(next: Omit<Target, 'refusal'>): void {
  const { rect } = next;
  const now = target.value?.rect;
  // only a new cell draws again
  if (now === undefined || now.startRow !== rect.startRow || now.startCol !== rect.startCol || now.endRow !== rect.endRow || now.endCol !== rect.endCol) {
    target.value = { ...next, refusal: refusalFor(next.key, rect) };
  }
}

function startMove(event: PointerEvent, key: string, handle = false): void {
  const grid = cells();
  // with a finger only the handle moves, so the page can be scrolled everywhere else
  if (event.button !== 0 || !canArrange.value || moving.value || grid === null || (event.pointerType === 'touch' && !handle)) {
    return;
  }
  const from = elementOf(layout.value, key).views[view.value];
  const size = sizeOf(from);
  const grabbed = cellAt(event, grid);
  track(event, (next) => {
    const now = cells();
    if (now === null) {
      return;
    }
    const at = cellAt(next, now);
    const startRow = between(from.startRow + at.row - grabbed.row, 1, layout.value.rows + 1);
    const startCol = between(from.startCol + at.col - grabbed.col, 1, Math.max(1, layout.value.cols - size.cols + 1));
    show({ mode: 'move', key, component: null, rect: { startRow, startCol, endRow: startRow + size.rows - 1, endCol: startCol + size.cols - 1 } });
  }, (last) => {
    const to = target.value?.rect;
    target.value = null;
    if (last === null || to === undefined) {
      return;
    }
    if (last.ctrlKey || last.metaKey) {
      void props.designer.duplicateElements([key], { row: to.startRow, col: to.startCol });
    } else if (to.startRow !== from.startRow || to.startCol !== from.startCol) {
      selected.value = key;
      void props.designer.moveElement(key, { row: to.startRow, col: to.startCol });
    }
  });
}

function startResize(event: PointerEvent, key: string, rowsToo: boolean, colsToo: boolean): void {
  if (event.button !== 0 || !canArrange.value || moving.value) {
    return;
  }
  const from = elementOf(layout.value, key).views[view.value];
  const { minRows, minCols, maxRows, maxCols } = elementOf(layout.value, key).limits;
  track(event, (next) => {
    const now = cells();
    if (now === null) {
      return;
    }
    const at = cellAt(next, now);
    const rows = rowsToo ? between(at.row - from.startRow + 1, Math.max(minRows, 1), Math.min(maxRows ?? Infinity, layout.value.rows - from.startRow + 2)) : sizeOf(from).rows;
    const cols = colsToo ? between(at.col - from.startCol + 1, Math.max(minCols, 1), Math.min(maxCols ?? Infinity, layout.value.cols - from.startCol + 1)) : sizeOf(from).cols;
    show({ mode: 'resize', key, component: null, rect: { startRow: from.startRow, startCol: from.startCol, endRow: from.startRow + rows - 1, endCol: from.startCol + cols - 1 } });
  }, (last) => {
    const to = target.value?.rect;
    target.value = null;
    if (last !== null && to !== undefined && (to.endRow !== from.endRow || to.endCol !== from.endCol)) {
      void props.designer.resizeElement(key, sizeOf(to));
    }
  });
}

/** Dragging out of the library; a click there adds at the first free place. */
function startNew(event: PointerEvent, component: EmotionComponent): void {
  if (event.button !== 0 || !canArrange.value || event.pointerType === 'touch') {
    return;
  }
  const rows = Math.max(component.limits.minRows, 1);
  const cols = Math.min(Math.max(component.limits.minCols, 1), layout.value.cols);
  track(event, (next) => {
    const now = cells();
    const box = frame.value?.getBoundingClientRect();
    if (now === null || box === undefined || next.clientX < box.left || next.clientX > box.right || next.clientY < box.top || next.clientY > box.bottom) {
      target.value = null;
      return;
    }
    const at = cellAt(next, now);
    const startRow = between(at.row, 1, layout.value.rows + 1);
    const startCol = between(at.col, 1, layout.value.cols - cols + 1);
    show({ mode: 'new', key: null, component, rect: { startRow, startCol, endRow: startRow + rows - 1, endCol: startCol + cols - 1 } });
  }, (last) => {
    const to = target.value?.rect;
    target.value = null;
    if (last !== null && to !== undefined) {
      void props.designer.addElement(component, to);
    }
  });
}

function select(key: string): void {
  active.value = key;
  selected.value = key;
}

defineExpose({ focusElement, startNew, removeAndFocus, dragging });
</script>

<template>
  <div>
    <div v-if="target && target.mode === 'keyboard'" class="designer-grid__status mb-3">
      <strong>{{ t('designer.grid.isPickedUp', { name: targetName }) }}</strong>
      <span>{{ placeText(target.rect) }}. {{ targetProblem || t('designer.grid.free') }}</span>
    </div>
    <div class="designer-grid__scroll">
      <div
        ref="frame"
        class="designer-grid"
        :class="{ 'designer-grid--busy': target !== null }"
        :role="order.length > 0 ? 'listbox' : undefined"
        :aria-label="order.length > 0 ? t('designer.grid.label', { view: t(`designer.view.${view}`) }) : undefined"
        :aria-describedby="order.length > 0 ? 'designer-grid-hint' : undefined"
        :style="{ gridTemplateColumns: `28px repeat(${layout.cols}, minmax(56px, 1fr))`, gridTemplateRows: `20px repeat(${Math.max(layout.rows, target?.rect.endRow ?? 0, overlayRows)}, ${rowHeight ?? 88}px)` }"
        @keydown="onKey"
        @focusout="onFocusOut"
        @click="onFrameClick"
      >
        <span v-for="col in layout.cols" :key="`c${col}`" class="designer-grid__number" :style="{ gridRow: 1, gridColumn: col + 1 }" aria-hidden="true">{{ col }}</span>
        <template v-for="row in layout.rows" :key="`r${row}`">
          <span class="designer-grid__number" :style="{ gridRow: row + 1, gridColumn: 1 }" aria-hidden="true">{{ row }}</span>
          <span class="designer-grid__row" :style="{ gridRow: row + 1, gridColumn: `2 / ${layout.cols + 2}` }" aria-hidden="true" />
        </template>
        <span v-for="row in Math.max(0, overlayRows - layout.rows)" :key="`x${row}`" class="designer-grid__number" :style="{ gridRow: layout.rows + row + 1, gridColumn: 1 }" aria-hidden="true">{{ layout.rows + row }}</span>
        <div
          v-for="key in order"
          :key="key"
          role="option"
          class="designer-grid__element"
          :class="{ 'designer-grid__element--selected': selected === key, 'designer-grid__element--moved': target?.key === key, 'designer-grid__element--fixed': !canArrange }"
          :data-key="key"
          :tabindex="key === tabStop ? 0 : -1"
          :aria-selected="selected === key"
          :aria-label="optionLabel(key)"
          :style="area(clipped(elementOf(layout, key).views[view]))"
          @click="select(key)"
          @dblclick="emit('edit', key)"
          @focus="active = key"
          @pointerdown="startMove($event, key)"
        >
          <ElementSummary v-if="texts.get(key)" :element="texts.get(key)!" :warnings="warnings(key)" :selected="selected === key" :selected-text="t('designer.grid.selected')" />
          <template v-if="selected === key && canArrange && !moving">
            <span class="designer-grid__handle designer-grid__handle--move" aria-hidden="true" @pointerdown.stop="startMove($event, key, true)"><v-icon :icon="mdiArrowAll" size="18" /></span>
            <span class="designer-grid__handle designer-grid__handle--right" aria-hidden="true" @pointerdown.stop="startResize($event, key, false, true)" />
            <template v-if="layout.rules.resizeRow">
              <span class="designer-grid__handle designer-grid__handle--bottom" aria-hidden="true" @pointerdown.stop="startResize($event, key, true, false)" />
              <span class="designer-grid__handle designer-grid__handle--corner" aria-hidden="true" @pointerdown.stop="startResize($event, key, true, true)" />
            </template>
          </template>
        </div>
        <div v-for="(overlay, index) in shownOverlays" :key="`o${index}`" class="designer-grid__overlay" :style="area(clipped(overlay.rect))" aria-hidden="true">
          <span class="designer-grid__article">
            <MediaPreview :medium="{ type: 'IMAGE', path: null, previewPath: overlay.previewPath }" :size="40" />
            <span class="designer-grid__label">{{ overlay.label }}</span>
            <span class="designer-grid__name">{{ overlay.name ?? overlay.label }}</span>
          </span>
        </div>
        <div v-if="target" class="designer-grid__target" :class="{ 'designer-grid__target--refused': target.refusal !== null }" :style="area(clipped(target.rect))" aria-hidden="true">
          <strong>{{ targetName }}</strong>
          <span><v-icon :icon="target.refusal === null ? mdiCheck : mdiClose" size="18" /> {{ targetProblem || t('designer.grid.newPlace', { row: target.rect.startRow, col: target.rect.startCol }) }}</span>
        </div>
      </div>
    </div>
    <p v-if="order.length > 0" id="designer-grid-hint" class="text-body-2 text-medium-emphasis mt-2">{{ canArrange ? t('designer.grid.hint') : t('designer.grid.hintReadonly') }}</p>
    <!-- for the areas that are filled automatically, together with "overlays" -->
    <slot name="autofill" />
  </div>
</template>

<style scoped>
.designer-grid__scroll {
  overflow-x: auto;
  /* room for the focus ring and the handles */
  padding: 4px;
}
.designer-grid {
  display: grid;
  gap: 8px;
  padding: 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.designer-grid__number {
  align-self: center;
  justify-self: center;
  font-size: 0.75rem;
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}
.designer-grid__row {
  border-radius: 4px;
  background: rgba(var(--v-theme-on-surface), 0.04);
}
.designer-grid__element {
  position: relative;
  min-width: 0;
  padding: 8px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.55);
  border-radius: 4px;
  background: rgb(var(--v-theme-surface));
  cursor: grab;
  user-select: none;
}
.designer-grid__element > .summary {
  container-type: inline-size;
  max-height: 100%;
  overflow: hidden;
}
/* beside a picture, the text would be left with one letter per line */
@container (max-width: 120px) {
  .designer-grid__element :deep(.summary > :not(.summary__text)) {
    display: none;
  }
  .designer-grid__element :deep(.summary__text) {
    font-size: 0.75rem;
    line-height: 1.25;
  }
  .designer-grid__element :deep(.summary__line) {
    white-space: normal;
  }
  .designer-grid__element :deep(.summary__warning) {
    display: block;
    line-height: 1.25 !important;
    overflow-wrap: anywhere;
  }
}
.designer-grid__element--fixed {
  cursor: pointer;
}
.designer-grid--busy {
  cursor: grabbing;
}
.designer-grid__element--selected {
  border: 3px solid rgb(var(--v-theme-primary));
  padding: 6px;
}
.designer-grid__element--moved {
  border-style: dashed;
  opacity: 0.6;
}
.designer-grid__element:focus-visible {
  outline: 3px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
}
.designer-grid__handle {
  position: absolute;
  z-index: 1;
  width: 14px;
  height: 14px;
  border: 2px solid rgb(var(--v-theme-surface));
  border-radius: 4px;
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
  touch-action: none;
}
/* the area to grab is larger than what is drawn */
.designer-grid__handle::before {
  content: '';
  position: absolute;
  inset: -6px;
}
.designer-grid__handle--right {
  top: calc(50% - 7px);
  inset-inline-end: -9px;
  cursor: ew-resize;
}
.designer-grid__handle--bottom {
  bottom: -9px;
  inset-inline-start: calc(50% - 7px);
  cursor: ns-resize;
}
.designer-grid__handle--corner {
  bottom: -9px;
  inset-inline-end: -9px;
  cursor: nwse-resize;
}
.designer-grid__handle--move {
  display: none;
}
@media (pointer: coarse) {
  .designer-grid__handle::before {
    inset: -16px;
  }
  .designer-grid__handle--move {
    top: 4px;
    inset-inline-end: 4px;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
  }
  .designer-grid__handle--move::before {
    inset: -6px;
  }
}
.designer-grid__target,
.designer-grid__overlay {
  z-index: 2;
  display: flex;
  flex-direction: column;
  min-width: 0;
  padding: 8px 12px;
  overflow: hidden;
  border: 2px dashed rgb(var(--v-theme-primary));
  border-radius: 4px;
  pointer-events: none;
}
.designer-grid__target {
  background: rgba(var(--v-theme-surface), 0.92);
  color: rgb(var(--v-theme-primary));
}
.designer-grid__target--refused {
  border-color: rgb(var(--v-theme-error));
  color: rgb(var(--v-theme-error));
}
.designer-grid__overlay {
  z-index: 0;
  padding: 4px 6px;
  font-size: 0.8125rem;
  line-height: 1.2;
  container-type: inline-size;
}
.designer-grid__article {
  display: flex;
  align-items: flex-start;
  gap: 8px;
}
.designer-grid__label,
.designer-grid__name {
  min-width: 0;
  hyphens: auto;
  overflow-wrap: break-word;
}
.designer-grid__name {
  display: none;
}
/* the picture above the name: beside it there would be room for a few letters only */
@container (max-width: 170px) {
  .designer-grid__article {
    flex-direction: column;
    gap: 2px;
  }
  .designer-grid__article :deep(.media-preview) {
    max-width: 24px;
    max-height: 24px;
  }
  .designer-grid__label {
    display: none;
  }
  .designer-grid__name {
    display: block;
    max-width: 100%;
  }
}
.designer-grid__status {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  padding: 12px 16px;
  border: 1px solid rgb(var(--v-theme-primary));
  border-radius: 4px;
}
</style>
