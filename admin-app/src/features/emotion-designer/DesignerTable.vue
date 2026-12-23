<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// The grid as a table in the order for screen readers: does everything the grid does. On narrow screens a list of cards.
import { mdiDotsVertical } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import MediaPreview from '../../components/MediaPreview.vue';
import ElementSummary from './ElementSummary.vue';
import type { LibraryItem } from './library';
import { baseFromDesktop, elementOf, readingOrder, sizeOf } from './layout';
import type { GridOverlay } from './overlays';
import { type Rect, VIEWS } from './types';
import type { Designer } from './useDesigner';
import type { ElementText } from './useElementTexts';

const props = defineProps<{
  designer: Designer;
  texts: ReadonlyMap<string, ElementText>;
  warnings: (key: string) => string[];
  label: (key: string) => string;
  library: readonly LibraryItem[];
  /** Cards instead of a table */
  narrow: boolean;
  overlays?: readonly GridOverlay[];
}>();
const emit = defineEmits<{ edit: [key: string]; position: [key: string] }>();
const { t } = useI18n();
const { layout, state, view, selected, canArrange } = props.designer;
const root = ref<HTMLElement | null>(null);

/** New elements have no place in the order before saving; here they stand where they will be. */
const order = computed(() => {
  const fresh = layout.value.elements.filter(({ key }) => state.value.elements[key]?.id === null).map(({ key }) => key);
  return readingOrder(baseFromDesktop(layout.value, fresh));
});
const rows = computed(() => order.value.map((key) => {
  const element = elementOf(layout.value, key);
  const place = element.views[view.value];
  const shown = [...VIEWS].reverse().filter((entry) => element.views[entry].visible);
  return {
    key,
    place,
    size: sizeOf(place),
    shown: shown.length === VIEWS.length ? t('designer.table.all') : shown.length === 0 ? t('designer.table.nowhere') : props.designer.viewNames(shown),
    hiddenText: shown.length === 0 ? t('designer.table.nowhere') : t('designer.table.hiddenHere', { views: props.designer.viewNames(shown) }),
  };
}));
const shownOverlays = computed(() => (props.overlays ?? []).filter((overlay) => overlay.view === view.value));

const marked = ref<string[]>([]);
watch(order, (keys) => { marked.value = marked.value.filter((key) => keys.includes(key)); });
const hiddenMarked = computed(() => marked.value.length > 0 && marked.value.every((key) => !elementOf(layout.value, key).views[view.value].visible));

const allMarked = computed(() => rows.value.length > 0 && marked.value.length === rows.value.length);

function mark(key: string, on: boolean): void {
  marked.value = on ? [...marked.value, key] : marked.value.filter((entry) => entry !== key);
}

function cardText(row: (typeof rows.value)[number]): string {
  if (!row.place.visible) {
    return row.hiddenText;
  }
  return rectText(row.place);
}

function rectText(place: Rect): string {
  const size = sizeOf(place);
  const rowText = size.rows > 1 ? t('designer.table.rows', { from: place.startRow, to: place.endRow }) : t('designer.table.row', { row: place.startRow });
  return `${rowText}, ${size.cols >= layout.value.cols ? t('designer.table.fullWidth') : t('designer.table.cols', { from: place.startCol, width: t('designer.colsWide', size.cols) })}`;
}

type Action = 'position' | 'duplicate' | 'hide' | 'show' | 'remove';
const LABELS: Record<Action, string> = { position: 'designer.action.position', duplicate: 'designer.action.duplicate', hide: 'designer.action.hide', show: 'designer.action.show', remove: 'designer.action.remove' };

async function run(action: Action, keys: string[]): Promise<void> {
  const [first] = keys;
  if (first === undefined) {
    return;
  }
  switch (action) {
    case 'position':
      emit('position', first);
      return;
    case 'duplicate': {
      const copy = await props.designer.duplicateElements(keys);
      marked.value = [];
      return copy === null ? undefined : focusRow(copy);
    }
    case 'hide':
      props.designer.hideElements(keys);
      return;
    case 'show':
      keys.forEach((key) => props.designer.showElement(key));
      // the button of the row is gone
      return keys.length === 1 && marked.value.length === 0 ? focusRow(first) : undefined;
    case 'remove': {
      const before = order.value;
      if (await props.designer.removeElements(keys)) {
        // the button is gone with its row
        const rest = before.filter((key) => order.value.includes(key));
        const next = before.slice(before.indexOf(first)).find((key) => rest.includes(key)) ?? rest.at(-1);
        await focusRow(next ?? null);
      }
    }
  }
}

async function focusRow(key: string | null): Promise<void> {
  await new Promise((resolve) => setTimeout(resolve));
  const target = key === null ? null : root.value?.querySelector<HTMLElement>(`[data-row="${key}"] [data-action="edit"]`);
  (target ?? root.value?.querySelector<HTMLElement>('[data-add] input'))?.focus();
}

const chosen = ref<number | null>(null);
const choice = computed(() => props.library.find(({ component }) => component.id === chosen.value) ?? null);
const adding = computed(() => props.library.map(({ component, name, problem }) => ({ value: component.id, title: name, props: { disabled: problem !== null, subtitle: problem === null ? undefined : t(`designer.library.${problem}`) } })));

async function add(): Promise<void> {
  if (choice.value === null) {
    return;
  }
  const key = await props.designer.addElement(choice.value.component);
  if (key !== null) {
    emit('edit', key);
  }
}

defineExpose({ focusRow });
</script>

<template>
  <div ref="root">
    <div v-if="marked.length > 0" role="region" :aria-label="t('designer.table.marked', marked.length)" class="table-actions mb-3">
      <strong>{{ t('designer.table.marked', marked.length) }}</strong>
      <v-btn v-if="marked.length === 1" variant="outlined" @click="run('position', marked)">{{ t(LABELS.position) }}</v-btn>
      <v-btn variant="outlined" @click="run('duplicate', marked)">{{ t(LABELS.duplicate) }}</v-btn>
      <v-btn variant="outlined" @click="run(hiddenMarked ? 'show' : 'hide', marked)">{{ t(hiddenMarked ? LABELS.show : LABELS.hide) }}</v-btn>
      <v-btn variant="outlined" color="error" @click="run('remove', marked)">{{ t(LABELS.remove) }}</v-btn>
    </div>

    <p v-if="rows.length === 0" :class="{ 'mb-3': shownOverlays.length > 0 }">{{ t('designer.empty.table') }}</p>
    <ul v-if="narrow && rows.length + shownOverlays.length > 0" class="cards">
      <li v-for="row in rows" :key="row.key" :data-row="row.key" class="cards__item">
        <button type="button" class="cards__open" data-action="edit" @click="emit('edit', row.key)">
          <ElementSummary v-if="texts.get(row.key)" :element="texts.get(row.key)!" :warnings="warnings(row.key)" />
          <span class="text-body-2 text-medium-emphasis">{{ cardText(row) }}</span>
        </button>
        <v-menu v-if="canArrange">
          <template #activator="{ props: button }">
            <v-btn v-bind="button" :icon="mdiDotsVertical" variant="text" :aria-label="t('designer.table.more', { name: label(row.key) })" />
          </template>
          <v-list>
            <v-list-item v-for="action in (['position', 'duplicate', row.place.visible ? 'hide' : 'show', 'remove'] as Action[])" :key="action" :title="t(LABELS[action])" @click="run(action, [row.key])" />
          </v-list>
        </v-menu>
      </li>
      <li v-for="(overlay, index) in shownOverlays" :key="`o${index}`" class="cards__item cards__item--auto">
        <MediaPreview :medium="{ type: 'IMAGE', path: null, previewPath: overlay.previewPath }" :size="40" />
        <span>{{ overlay.label }}<span class="d-block text-body-2 text-medium-emphasis">{{ rectText(overlay.rect) }}</span></span>
      </li>
    </ul>
    <v-table v-else-if="!narrow && rows.length + shownOverlays.length > 0" class="designer-table" tabindex="0" role="region" :aria-label="t('designer.table.label', { view: t(`designer.view.${view}`) })">
      <thead>
        <tr>
          <th v-if="canArrange" scope="col"><v-checkbox-btn :model-value="allMarked" :indeterminate="marked.length > 0 && !allMarked" :aria-label="t('designer.table.markAll')" @update:model-value="(value: unknown) => { marked = value === true ? [...order] : []; }" /></th>
          <th scope="col">{{ t('designer.table.element') }}</th>
          <th scope="col" class="text-end">{{ t('designer.position.row') }}</th>
          <th scope="col" class="text-end">{{ t('designer.position.col') }}</th>
          <th scope="col">{{ t('designer.table.size') }}</th>
          <th scope="col">{{ t('designer.table.visible') }}</th>
          <th scope="col">{{ t('designer.table.action') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="row.key" :data-row="row.key" :class="{ 'designer-table__selected': selected === row.key }">
          <td v-if="canArrange"><v-checkbox-btn :model-value="marked.includes(row.key)" :aria-label="t('designer.table.markOne', { name: label(row.key) })" @update:model-value="(value: unknown) => mark(row.key, value === true)" /></td>
          <th scope="row" class="py-2"><ElementSummary v-if="texts.get(row.key)" :element="texts.get(row.key)!" :warnings="warnings(row.key)" /></th>
          <template v-if="row.place.visible">
            <td class="text-end">{{ row.place.startRow }}</td>
            <td class="text-end">{{ row.place.startCol }}</td>
            <td>{{ row.size.rows }} × {{ row.size.cols }}</td>
            <td>{{ row.shown }}</td>
          </template>
          <td v-else colspan="4">{{ row.hiddenText }}</td>
          <td>
            <v-btn variant="text" color="primary" data-action="edit" :aria-label="t('designer.table.editOne', { name: label(row.key) })" @click="emit('edit', row.key)">{{ t('designer.table.edit') }}</v-btn>
            <v-btn v-if="canArrange && !row.place.visible" variant="text" color="primary" :aria-label="t('designer.hidden.showOne', { name: label(row.key) })" @click="run('show', [row.key])">{{ t('designer.action.show') }}</v-btn>
          </td>
        </tr>
        <tr v-for="(overlay, index) in shownOverlays" :key="`o${index}`">
          <td v-if="canArrange" />
          <th scope="row" class="py-2">{{ overlay.label }}</th>
          <td class="text-end">{{ overlay.rect.startRow }}</td>
          <td class="text-end">{{ overlay.rect.startCol }}</td>
          <td>{{ sizeOf(overlay.rect).rows }} × {{ sizeOf(overlay.rect).cols }}</td>
          <td colspan="2" />
        </tr>
      </tbody>
    </v-table>
    <slot name="autofill" />

    <section v-if="canArrange" class="mt-6" data-add>
      <h3 class="mb-2">{{ t('designer.table.add') }}</h3>
      <div class="table-add">
        <v-select v-model="chosen" :items="adding" :label="t('designer.table.element')" hide-details />
        <v-btn color="primary" variant="flat" :disabled="choice === null || choice.problem !== null" @click="add">{{ t('designer.table.addFree') }}</v-btn>
      </div>
    </section>

    <section v-if="rows.length > 0" class="mt-6">
      <h3 class="mb-2">{{ t('designer.order.title') }}</h3>
      <p>{{ t('designer.order.text', { names: order.map((key) => texts.get(key)?.text || texts.get(key)?.kind || '').join(', ') }) }}</p>
      <v-btn v-if="canArrange" variant="outlined" class="mt-3" @click="designer.adaptReadingOrder()">{{ t('designer.order.adapt') }}</v-btn>
    </section>
  </div>
</template>

<style scoped>
.table-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 8px 12px;
  border: 1px solid rgb(var(--v-theme-primary));
  border-radius: 4px;
}
.table-add {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}
.table-add > .v-input {
  flex: 1 1 220px;
}
.designer-table th[scope='row'] {
  min-width: 200px;
  font-weight: 400;
}
.designer-table__selected {
  box-shadow: inset 3px 0 rgb(var(--v-theme-primary));
}
.cards {
  margin: 0;
  padding: 0;
  list-style: none;
}
.cards__item {
  display: flex;
  align-items: center;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.cards__item + .cards__item {
  margin-top: 8px;
}
.cards__item--auto {
  gap: 8px;
  min-height: 56px;
  padding: 10px 12px;
  border: 2px dashed rgb(var(--v-theme-primary));
}
.cards__open {
  flex: 1;
  min-width: 0;
  min-height: 56px;
  padding: 10px 12px;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;
}
.cards__open:focus-visible {
  outline: 3px solid rgb(var(--v-theme-primary));
  outline-offset: -3px;
}
</style>
