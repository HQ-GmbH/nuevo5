<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts" generic="T extends object">
// List in an order set by the user: buttons for up, down, start and end, and dragging as a shortcut for the mouse. The
// focus stays on the button, and the new position is announced. Texts: i18n/shared.ts.
import { mdiArrowCollapseDown, mdiArrowCollapseUp, mdiChevronDown, mdiChevronUp, mdiDrag } from '@mdi/js';
import { nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { dropPosition, moveItem } from '../sorting';

const props = defineProps<{
  /** Property with the unique key of an entry */
  itemKey: string;
  /** Name of an entry for the labels of its buttons */
  itemLabel: (item: T) => string;
  /** Name of the list for screen readers */
  label?: string;
  disabled?: boolean;
}>();
const items = defineModel<T[]>('items', { required: true });
/** Keys in the new order, to be saved in one request */
const emit = defineEmits<{ reorder: [keys: Array<number | string>] }>();
defineSlots<{ item(props: { item: T; index: number }): unknown; actions(props: { item: T; index: number }): unknown }>();
const { t } = useI18n();

const list = ref<HTMLElement | null>(null);
const announcement = ref('');
const dragged = ref<number | null>(null);
const over = ref<{ index: number; after: boolean } | null>(null);

function keyOf(item: T): number | string {
  return (item as Record<string, unknown>)[props.itemKey] as number | string;
}

type Step = 'first' | 'up' | 'down' | 'last';
const STEPS: ReadonlyArray<{ step: Step; icon: string }> = [
  { step: 'first', icon: mdiArrowCollapseUp },
  { step: 'up', icon: mdiChevronUp },
  { step: 'down', icon: mdiChevronDown },
  { step: 'last', icon: mdiArrowCollapseDown },
];

function target(index: number, step: Step): number {
  return { first: 0, up: index - 1, down: index + 1, last: items.value.length - 1 }[step];
}

function canMove(index: number, step: Step): boolean {
  return step === 'first' || step === 'up' ? index > 0 : index < items.value.length - 1;
}

function move(from: number, to: number): boolean {
  const item = items.value[from];
  if (props.disabled || item === undefined || from === to || to < 0 || to >= items.value.length) {
    return false;
  }
  const next = moveItem(items.value, from, to);
  items.value = next;
  announcement.value = t('sortable.moved', { name: props.itemLabel(item), position: to + 1, total: next.length });
  emit('reorder', next.map(keyOf));

  return true;
}

async function press(index: number, step: Step): Promise<void> {
  const to = target(index, step);
  if (!canMove(index, step) || !move(index, to)) {
    return;
  }
  // moving the row in the page takes the focus away from its button
  await nextTick();
  const row = list.value?.children[to];
  row?.querySelector<HTMLElement>(`[data-step="${step}"]`)?.focus();
}

function dragStart(event: DragEvent, index: number): void {
  dragged.value = index;
  // Firefox starts dragging only with data
  event.dataTransfer?.setData('text/plain', props.itemLabel(items.value[index]!));
}

function dragOver(event: DragEvent, index: number): void {
  if (dragged.value === null) {
    return;
  }
  event.preventDefault();
  const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
  over.value = { index, after: event.clientY > box.top + box.height / 2 };
}

function drop(): void {
  if (dragged.value !== null && over.value !== null) {
    move(dragged.value, dropPosition(dragged.value, over.value.index, over.value.after));
  }
  dragEnd();
}

function dragEnd(): void {
  dragged.value = null;
  over.value = null;
}
</script>

<template>
  <ol ref="list" class="sortable" :aria-label="label">
    <li
      v-for="(item, index) in items"
      :key="keyOf(item)"
      class="sortable__row"
      :class="{
        'sortable__row--dragged': dragged === index,
        'sortable__row--before': over?.index === index && !over.after,
        'sortable__row--after': over?.index === index && over.after,
      }"
      @dragover="dragOver($event, index)"
      @drop.prevent="drop"
    >
      <span v-if="!disabled && items.length > 1" class="sortable__handle" draggable="true" :title="t('sortable.drag')" aria-hidden="true" @dragstart="dragStart($event, index)" @dragend="dragEnd">
        <v-icon :icon="mdiDrag" size="20" />
      </span>
      <span v-if="items.length > 1" class="sortable__position text-caption" aria-hidden="true">{{ index + 1 }}</span>
      <div class="sortable__content">
        <slot name="item" :item="item" :index="index">{{ itemLabel(item) }}</slot>
      </div>
      <div class="sortable__buttons">
        <!-- aria-disabled instead of disabled: the button keeps the focus at the start and at the end of the list -->
        <v-btn
          v-for="{ step, icon } in disabled || items.length < 2 ? [] : STEPS"
          :key="step"
          :icon="icon"
          :data-step="step"
          :aria-label="t(`sortable.${step}`, { name: itemLabel(item) })"
          :title="t(`sortable.${step}`, { name: itemLabel(item) })"
          :aria-disabled="!canMove(index, step)"
          :class="{ 'sortable__button--off': !canMove(index, step) }"
          size="x-small"
          variant="text"
          @click="press(index, step)"
        />
        <slot name="actions" :item="item" :index="index" />
      </div>
    </li>
  </ol>
  <div class="d-sr-only" aria-live="polite">{{ announcement }}</div>
</template>

<style scoped>
.sortable {
  list-style: none;
  padding: 0;
}
.sortable__row {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 4px 8px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.sortable__row + .sortable__row {
  margin-top: 4px;
}
.sortable__row--dragged {
  opacity: 0.5;
}
.sortable__row--before {
  box-shadow: 0 -3px 0 rgb(var(--v-theme-primary));
}
.sortable__row--after {
  box-shadow: 0 3px 0 rgb(var(--v-theme-primary));
}
.sortable__handle {
  cursor: grab;
}
.sortable__position {
  min-width: 1.5rem;
  text-align: end;
}
.sortable__content {
  flex: 1 1 auto;
  min-width: 0;
  overflow-wrap: anywhere;
}
.sortable__buttons {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
}
.sortable__button--off {
  opacity: 0.35;
}
</style>
