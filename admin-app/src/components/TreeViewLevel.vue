<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script lang="ts">
import type { ComputedRef, Ref, ShallowRef } from 'vue';
import type { TreeEntry as Entry } from '../trees';

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type AnyEntry = Entry<any>;

/** What the levels need from TreeView.vue; the type of the nodes does not matter here. */
export interface TreeContext {
  t: (key: string, values?: Record<string, unknown>) => string;
  selection: ComputedRef<'none' | 'single' | 'multiple'>;
  movable: ComputedRef<boolean>;
  selected: Ref<number[]>;
  dragged: ShallowRef<AnyEntry | null>;
  over: ShallowRef<{ entry: AnyEntry; place: 'before' | 'into' | 'after' } | null>;
  toggle: (entry: AnyEntry) => Promise<void>;
  select: (entry: AnyEntry) => void;
  step: (entry: AnyEntry, direction: -1 | 1) => Promise<void>;
  openMove: (entry: AnyEntry) => void;
  more: (entry: AnyEntry | null) => Promise<void>;
  dragStart: (entry: AnyEntry) => void;
  dragOver: (entry: AnyEntry, place: 'before' | 'into' | 'after') => boolean;
  drop: () => Promise<void>;
  dragEnd: () => void;
}
</script>

<script setup lang="ts">
// One level of TreeView.vue, nested for open nodes. Only used there.
import { mdiChevronDown, mdiChevronRight, mdiChevronUp, mdiFileMoveOutline } from '@mdi/js';

const props = defineProps<{ entries: AnyEntry[]; total: number; parent: AnyEntry | null; context: TreeContext; label?: string }>();
defineSlots<{ label(props: { entry: AnyEntry }): unknown; actions?(props: { entry: AnyEntry }): unknown }>();
const { t, selection, movable, selected, over, dragged } = props.context;

function isSelected(entry: AnyEntry): boolean {
  return selected.value.includes(entry.node.id);
}

function dragStart(event: DragEvent, entry: AnyEntry): void {
  // Firefox starts dragging only with data
  event.dataTransfer?.setData('text/plain', entry.node.name);
  props.context.dragStart(entry);
}

function dragOver(event: DragEvent, entry: AnyEntry): void {
  const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
  const part = (event.clientY - box.top) / box.height;
  // edges: beside the node, middle: into it
  if (props.context.dragOver(entry, part < 0.3 ? 'before' : part > 0.7 ? 'after' : 'into')) {
    event.preventDefault();
  }
}

function dropClass(entry: AnyEntry): string | null {
  return over.value?.entry === entry ? `tree-row--${over.value.place}` : null;
}
</script>

<template>
  <ul v-if="entries.length > 0" class="tree-level" :aria-label="label">
    <li v-for="(entry, index) in entries" :key="entry.node.id">
      <div
        class="tree-row"
        :class="[dropClass(entry), { 'tree-row--selected': isSelected(entry), 'tree-row--dragged': dragged === entry }]"
        :data-node="entry.node.id"
        :draggable="movable"
        @dragstart.stop="dragStart($event, entry)"
        @dragover="dragOver($event, entry)"
        @drop.prevent="context.drop()"
        @dragend="context.dragEnd()"
      >
        <v-btn
          v-if="entry.node.childCount > 0"
          :icon="entry.open ? mdiChevronDown : mdiChevronRight"
          data-action="toggle"
          variant="text"
          size="x-small"
          :loading="entry.loading"
          :aria-expanded="entry.open ? 'true' : 'false'"
          :aria-label="t(entry.open ? 'tree.close' : 'tree.open', { name: entry.node.name })"
          @click="context.toggle(entry)"
        />
        <span v-else class="tree-row__spacer" />
        <v-checkbox-btn
          v-if="selection === 'multiple'"
          :model-value="isSelected(entry)"
          :aria-label="entry.node.name"
          density="compact"
          class="tree-row__check"
          @update:model-value="context.select(entry)"
        />
        <!-- with checkboxes the name is only text: the checkbox carries it for screen readers -->
        <span v-if="selection === 'multiple'" class="tree-row__name" @click="context.select(entry)"><slot name="label" :entry="entry" /></span>
        <button v-else type="button" class="tree-row__name tree-row__button" :aria-pressed="selection === 'single' ? isSelected(entry) : undefined" @click="context.select(entry)"><slot name="label" :entry="entry" /></button>
        <span v-if="movable || $slots.actions" class="tree-row__actions">
          <template v-if="movable">
            <v-btn :icon="mdiChevronUp" data-action="up" size="x-small" variant="text" :aria-disabled="index === 0" :class="{ 'tree-row__off': index === 0 }" :aria-label="t('tree.up', { name: entry.node.name })" :title="t('tree.up', { name: entry.node.name })" @click="context.step(entry, -1)" />
            <v-btn :icon="mdiChevronDown" data-action="down" size="x-small" variant="text" :aria-disabled="index === entries.length - 1" :class="{ 'tree-row__off': index === entries.length - 1 }" :aria-label="t('tree.down', { name: entry.node.name })" :title="t('tree.down', { name: entry.node.name })" @click="context.step(entry, 1)" />
            <v-btn :icon="mdiFileMoveOutline" data-action="to" size="x-small" variant="text" :aria-label="t('tree.moveTo', { name: entry.node.name })" :title="t('tree.moveTo', { name: entry.node.name })" @click="context.openMove(entry)" />
          </template>
          <slot name="actions" :entry="entry" />
        </span>
      </div>
      <TreeViewLevel v-if="entry.open" :entries="entry.children" :total="entry.total" :parent="entry" :context="context" class="tree-level--inner">
        <template #label="scope"><slot name="label" v-bind="scope" /></template>
        <template v-if="$slots.actions" #actions="scope"><slot name="actions" v-bind="scope" /></template>
      </TreeViewLevel>
    </li>
    <li v-if="entries.length < total">
      <v-btn variant="text" size="small" class="ms-6" :loading="parent?.loading" @click="context.more(parent)">{{ t('tree.more', { shown: entries.length, total }) }}</v-btn>
    </li>
  </ul>
</template>

<style scoped>
.tree-level {
  list-style: none;
  padding: 0;
}
.tree-level--inner {
  padding-inline-start: 1.25rem;
}
.tree-row {
  display: flex;
  align-items: center;
  gap: 4px;
  min-height: 32px;
  border-radius: 4px;
}
.tree-row:hover {
  background: rgba(var(--v-theme-on-surface), 0.04);
}
.tree-row--selected {
  background: rgba(var(--v-theme-primary), 0.12);
}
.tree-row--dragged {
  opacity: 0.5;
}
.tree-row--before {
  box-shadow: 0 -2px 0 rgb(var(--v-theme-primary));
}
.tree-row--after {
  box-shadow: 0 2px 0 rgb(var(--v-theme-primary));
}
.tree-row--into {
  outline: 2px solid rgb(var(--v-theme-primary));
}
.tree-row__spacer {
  flex: none;
  width: 32px;
}
.tree-row__check {
  flex: none;
}
.tree-row__name {
  flex: 1 1 auto;
  min-width: 0;
  padding: 4px;
  overflow-wrap: anywhere;
}
.tree-row__button {
  border: 0;
  border-radius: 4px;
  background: none;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;
}
.tree-row__button:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
}
.tree-row__actions {
  display: flex;
  flex: none;
  align-items: center;
}
.tree-row__off {
  opacity: 0.35;
}
</style>
