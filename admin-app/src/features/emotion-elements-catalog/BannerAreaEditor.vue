<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Dialog for the clickable areas of a banner: on the picture with mouse, finger or keys, or with numbers. The areas are
// buttons over the picture, placed in percent as in the shop. Nothing changes before "apply".
import { computed, ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useDisplay } from 'vuetify';
import { useConfirm } from '../../composables/confirm';
import { useEntityLabels } from '../../composables/useEntityLabels';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { returnFocus } from '../../focus';
import { type AreaList, SIDES, useAreaList } from './areaList';
import { type AreaProblem, type BannerArea, boxOf, type Handle, type ImageSize, opensNewWindow, percentOf, scaleOf, toImage } from './bannerAreas';
import { readLink } from './bannerLinks';
import LinkField from './LinkField.vue';
import { useLinkNames } from './linkNames';

const props = defineProps<{
  areas: readonly BannerArea[];
  /** Address of the picture; null: cannot be shown */
  src: string | null;
  /** Size of the original; null: not known, then there is only the table */
  size: ImageSize | null;
  /** Name of the picture */
  name: string;
  readonly: boolean;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ apply: [areas: readonly BannerArea[]] }>();
const { t } = useI18n();
const { smAndDown } = useDisplay();
const confirm = useConfirm();
returnFocus(open);
const id = useId();
const root = ref<{ $el: HTMLElement } | null>(null);
const frame = ref<HTMLElement | null>(null);

const list = shallowRef<AreaList>(useAreaList([], null));
/** Mistakes in new areas are shown after the first try, those of old ones at once */
const checked = ref(false);
const failed = ref(false);
watch(open, (value) => {
  if (value) {
    list.value = useAreaList(props.areas, props.size);
    checked.value = false;
    failed.value = false;
  }
}, { immediate: true });

// The page only knows what was applied
useUnsavedChanges(() => open.value && !props.readonly && list.value.changed.value);

const entries = computed(() => list.value.entries.value);
const selected = computed({ get: () => list.value.selected.value, set: (key) => { list.value.selected.value = key; } });
const current = computed(() => list.value.current.value);
const currentIndex = computed(() => entries.value.findIndex((entry) => entry.key === selected.value));

const textOf = (value: unknown): string => (typeof value === 'string' ? value : typeof value === 'number' ? String(value) : '');
const isOn = (value: unknown): boolean => !['', '0', 'false', 'null', 'undefined'].includes(String(value));
const nameOf = (area: BannerArea, index: number): string => t('emotionBanner.areas.name', { n: index + 1, title: textOf(area.title).trim() || t('emotionBanner.areas.unnamed') });

const shown = computed(() => (props.size === null ? [] : entries.value.flatMap((entry, index) => {
  const box = boxOf(entry.area);
  if (box === null || props.size === null) {
    return [];
  }
  const { x, y, width, height } = percentOf(box, props.size);
  return [{ key: entry.key, area: entry.area, name: nameOf(entry.area, index), style: { left: `${x}%`, top: `${y}%`, width: `${width}%`, height: `${height}%` } }];
})));
const frameStyle = computed(() => (props.size === null ? {} : {
  aspectRatio: `${props.size.width} / ${props.size.height}`,
  // the whole picture stays in view, small ones are enlarged
  maxWidth: `min(${Math.max(props.size.width, 320)}px, calc(65vh * ${props.size.width / props.size.height}))`,
}));

// Links by name

const names = useLinkNames(useEntityLabels());
watch(entries, (all) => void names.learn(all.map(({ area }) => textOf(area.link))), { immediate: true });

function linkText(area: BannerArea): string {
  const choice = readLink(textOf(area.link), 'area');
  return choice.value === null ? t('emotionBanner.areas.noLink') : names.nameOf(choice) ?? (choice.target === 'category' ? `${t('emotionBanner.link.category')} ${choice.value}` : String(choice.value));
}

// Mistakes

const problems = computed(() => list.value.problems.value.filter(({ level }) => checked.value || level === 'warning'));
const problemsOf = (index: number, codes?: ReadonlyArray<AreaProblem['code']>): AreaProblem[] => problems.value.filter((problem) => problem.index === index && (codes === undefined || codes.includes(problem.code)));
const problemText = ({ code, level, with: other }: AreaProblem): string => t(`emotionBanner.areas.problem.${code}${code === 'title' && level === 'warning' ? 'Old' : ''}`, { n: (other ?? 0) + 1 });
const numbersWrong = computed(() => list.value.numbersWrong.value);

// Announcements for screen readers, not for every key of a series

const announcement = ref('');
let announcing: ReturnType<typeof setTimeout> | undefined;
function announce(text: string): void {
  clearTimeout(announcing);
  announcing = setTimeout(() => { announcement.value = text; }, 400);
}
function announcePlace(key: number): void {
  const index = entries.value.findIndex((entry) => entry.key === key);
  const entry = entries.value[index];
  const box = entry === undefined ? null : boxOf(entry.area);
  if (entry !== undefined && box !== null) {
    announce(t('emotionBanner.areas.place', { name: nameOf(entry.area, index), ...box }));
  }
}

// Focus

/** A select also has a hidden one */
const INPUT = 'input:not([type="hidden"])';
const focusOn = (selector: string): void => {
  // after the page has changed
  setTimeout(() => root.value?.$el.querySelector<HTMLElement>(selector)?.focus());
};
const focusRow = (key: number | null): void => focusOn(key === null ? '[data-action="add"]' : `[data-row="${key}"]`);

// Actions

function add(key: number | null): void {
  if (key !== null) {
    announcePlace(key);
    focusOn(`[data-part="title"] ${INPUT}`);
  }
}

function remove(key: number): void {
  const index = list.value.remove(key);
  announce(t('emotionBanner.areas.removed', { n: index + 1 }));
  focusRow(selected.value);
}

function move(key: number, by: -1 | 1): void {
  if (list.value.move(key, by)) {
    announce(t('emotionBanner.areas.moved', { n: currentIndex.value + 1, total: entries.value.length }));
  }
}

function onAreaKey(event: KeyboardEvent, key: number): void {
  if (props.readonly) {
    return;
  }
  if (event.key === 'Delete') {
    event.preventDefault();
    remove(key);
  } else if (list.value.press(key, event)) {
    event.preventDefault();
    announcePlace(key);
  }
}

// Dragging

const HANDLES: readonly Handle[] = ['n', 'ne', 'e', 'se', 's', 'sw', 'w', 'nw'];
let dragged: { key: number; pointer: number; x: number; y: number; scale: number; start: BannerArea; handle: Handle | null; element: Element } | null = null;

function dragStart(event: PointerEvent, key: number, handle: Handle | null): void {
  // without the border: the areas are placed inside of it
  const width = frame.value?.clientWidth ?? 0;
  if (event.button !== 0 || !event.isPrimary) {
    return;
  }
  selected.value = key;
  // read after the choice: that takes over a number just typed
  const area = current.value?.area;
  if (area === undefined || props.readonly || props.size === null || width === 0) {
    return;
  }
  const element = event.currentTarget as Element;
  // not every browser focuses a clicked button, the keys need it
  element.closest('button')?.focus({ preventScroll: true });
  element.setPointerCapture(event.pointerId);
  dragged = { key, pointer: event.pointerId, x: event.clientX, y: event.clientY, scale: scaleOf(width, props.size), start: area, handle, element };
}

function dragMove(event: PointerEvent): void {
  if (dragged !== null && event.pointerId === dragged.pointer) {
    list.value.drag(dragged.key, dragged.start, dragged.handle, toImage(event.clientX - dragged.x, dragged.scale), toImage(event.clientY - dragged.y, dragged.scale));
  }
}

function dragEnd(event: PointerEvent, cancelled = false): void {
  if (dragged === null || event.pointerId !== dragged.pointer) {
    return;
  }
  if (cancelled) {
    list.value.drag(dragged.key, dragged.start, null, 0, 0);
  }
  announcePlace(dragged.key);
  dragged = null;
}

// Closing

async function cancel(): Promise<void> {
  if (dragged !== null) {
    const { key, start, pointer, element } = dragged;
    dragged = null;
    element.releasePointerCapture(pointer);
    list.value.drag(key, start, null, 0, 0);
    return;
  }
  if (!props.readonly && list.value.changed.value && !await confirm({ title: t('emotionBanner.areas.discard.title'), text: t('emotionBanner.areas.discard.text'), confirmLabel: t('emotionBanner.areas.discard.confirm'), cancelLabel: t('unsaved.stay'), danger: true, suggestCancel: true })) {
    return;
  }
  open.value = false;
}

function apply(): void {
  if (!list.value.commitNumbers()) {
    focusOn(`[data-part="numbers"] ${INPUT}`);
    return;
  }
  checked.value = true;
  const wrong = list.value.problems.value.find(({ level }) => level === 'error');
  if (wrong !== undefined) {
    selected.value = entries.value[wrong.index]?.key ?? null;
    announce(problemText(wrong));
    focusOn(`[data-part="${wrong.code}"] .v-input--error ${INPUT}`);
    return;
  }
  if (list.value.changed.value) {
    emit('apply', list.value.areas());
  }
  open.value = false;
}

function onKey(event: KeyboardEvent): void {
  if (event.key === 'Escape') {
    event.stopPropagation();
    // Escape in an open list only closes the list
    if (!(event.target as Element).closest('.v-select--active-menu, .v-autocomplete--active-menu')) {
      void cancel();
    }
  }
}
</script>

<template>
  <v-dialog :model-value="open" persistent scrollable max-width="1280" :fullscreen="smAndDown" content-class="designer-dialog" :aria-labelledby="`${id}-title`" @after-enter="focusRow(selected)">
    <v-card ref="root" @keydown="onKey">
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('emotionBanner.areas.title') }}</v-card-title>
      <v-card-subtitle class="text-wrap">{{ t('emotionBanner.areas.banner', { name }) }}</v-card-subtitle>
      <v-card-text class="areas__body">
        <p :id="`${id}-intro`" class="mb-4">{{ t(size === null ? 'emotionBanner.areas.introTable' : readonly ? 'emotionBanner.areas.introReadonly' : 'emotionBanner.areas.intro') }}</p>
        <div class="areas">
          <div class="areas__main">
            <template v-if="size !== null">
              <div ref="frame" class="areas__frame" role="group" :aria-label="t('emotionBanner.areas.picture')" :style="frameStyle">
                <img v-if="src !== null && !failed" :src="src" alt="" draggable="false" class="areas__image" @error="failed = true" />
                <span v-else class="areas__missing">{{ t('emotionBanner.areas.noImage', { width: size.width, height: size.height }) }}</span>
                <button
                  v-for="entry in shown"
                  :key="entry.key"
                  type="button"
                  class="areas__area"
                  :class="{ 'areas__area--selected': entry.key === selected }"
                  :style="entry.style"
                  :aria-pressed="entry.key === selected"
                  :aria-describedby="`${id}-keys`"
                  @focus="selected = entry.key"
                  @keydown="onAreaKey($event, entry.key)"
                  @pointerdown="dragStart($event, entry.key, null)"
                  @pointermove="dragMove"
                  @pointerup="dragEnd"
                  @pointercancel="dragEnd($event, true)"
                >
                  <span class="areas__name">{{ entry.name }}</span>
                  <template v-if="entry.key === selected && !readonly">
                    <span v-for="handle in HANDLES" :key="handle" class="areas__handle" :class="`areas__handle--${handle}`" aria-hidden="true" @pointerdown.stop="dragStart($event, entry.key, handle)" />
                  </template>
                </button>
              </div>
              <p v-if="!readonly" :id="`${id}-keys`" class="text-body-2 text-medium-emphasis mt-2">{{ t('emotionBanner.areas.keys') }}</p>
            </template>
            <v-alert v-else type="info" variant="tonal" density="compact">{{ t('emotionBanner.areas.noSize') }}</v-alert>

            <v-table v-if="entries.length > 0" class="mt-4 areas__table">
              <caption class="d-sr-only">{{ t('emotionBanner.areas.list') }}</caption>
              <thead>
                <tr>
                  <th scope="col">{{ t('emotionBanner.areas.area') }}</th>
                  <th scope="col">{{ t('emotionBanner.areas.link') }}</th>
                  <th v-for="side in SIDES" :key="side" scope="col" class="text-end">{{ t(`emotionBanner.areas.${side}`) }}</th>
                  <th v-if="!readonly" scope="col">{{ t('emotionBanner.areas.action') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(entry, index) in entries" :key="entry.key" :class="{ 'areas__row--selected': entry.key === selected }">
                  <th scope="row">
                    <v-btn variant="text" color="primary" class="areas__choose" :data-row="entry.key" :aria-current="entry.key === selected || undefined" @click="selected = entry.key">{{ nameOf(entry.area, index) }}</v-btn>
                    <ul v-if="problemsOf(index).length > 0" class="areas__problems text-body-2">
                      <li v-for="(problem, number) in problemsOf(index)" :key="number" :class="{ 'text-error': problem.level === 'error' }">{{ problemText(problem) }}</li>
                    </ul>
                  </th>
                  <td class="areas__link">{{ linkText(entry.area) }}</td>
                  <td v-for="side in SIDES" :key="side" class="text-end">{{ textOf(entry.area[side]) || '–' }}</td>
                  <td v-if="!readonly">
                    <v-btn variant="text" :aria-label="t('emotionBanner.areas.removeOne', { name: nameOf(entry.area, index) })" @click="remove(entry.key)">{{ t('emotionBanner.areas.remove') }}</v-btn>
                  </td>
                </tr>
              </tbody>
            </v-table>
            <p v-else class="mt-4">{{ t('emotionBanner.areas.none') }}</p>
            <v-btn v-if="!readonly" class="mt-4" variant="outlined" data-action="add" :disabled="size === null" @click="add(list.add())">{{ t('emotionBanner.areas.add') }}</v-btn>
          </div>

          <section v-if="current !== null" class="areas__form" :aria-labelledby="`${id}-area`">
            <h3 :id="`${id}-area`">{{ nameOf(current.area, currentIndex) }}</h3>
            <div data-part="title">
              <v-text-field
                :model-value="textOf(current.area.title)"
                :label="`${t('emotionBanner.areas.titleField')} *`"
                :hint="t('emotionBanner.areas.titleHint')"
                :error-messages="problemsOf(currentIndex, ['title']).filter(({ level }) => level === 'error').map(problemText)"
                :disabled="readonly"
                maxlength="255"
                autocomplete="off"
                persistent-hint
                @update:model-value="(value: string | null) => list.update(current!.key, { title: value ?? '' })"
              />
            </div>
            <v-checkbox :model-value="isOn(current.area.as_tooltip)" :label="t('emotionBanner.areas.tooltip')" :disabled="readonly" hide-details @update:model-value="(value) => list.update(current!.key, { as_tooltip: value === true ? 1 : 0 })" />
            <div data-part="link" class="mt-2">
              <LinkField
                :key="current.key"
                use="area"
                :model-value="textOf(current.area.link)"
                :invalid="problemsOf(currentIndex, ['link']).length > 0"
                :disabled="readonly"
                @update:model-value="(value: string) => list.update(current!.key, { link: value })"
              />
            </div>
            <v-checkbox :model-value="opensNewWindow(current.area)" :label="t('emotionBanner.areas.newWindow')" :disabled="readonly" hide-details @update:model-value="(value) => list.update(current!.key, { linkLocation: value === true ? 'external' : 'internal' })" />
            <div data-part="numbers" class="areas__numbers mt-3">
              <v-text-field
                v-for="side in SIDES"
                :key="side"
                :model-value="list.numberOf(side)"
                type="number"
                step="1"
                :min="side === 'width' || side === 'height' ? 10 : 0"
                :label="t(`emotionBanner.areas.${side}`)"
                :hint="side === 'width' || side === 'height' ? t('emotionBanner.areas.least') : undefined"
                :disabled="readonly"
                :error="numbersWrong"
                :aria-describedby="numbersWrong ? `${id}-numbers` : undefined"
                persistent-hint
                @update:model-value="(value: string | null) => list.typeNumber(side, value ?? '')"
                @change="list.commitNumbers()"
              />
            </div>
            <p v-if="numbersWrong" :id="`${id}-numbers`" class="text-body-2 text-error mt-1" role="alert">{{ t('emotionBanner.areas.numbersWrong') }}</p>
            <div v-if="!readonly" class="d-flex flex-wrap ga-2 mt-4">
              <v-btn variant="outlined" :disabled="size === null" @click="add(list.duplicate(current.key))">{{ t('emotionBanner.areas.duplicate') }}</v-btn>
              <template v-if="entries.length > 1">
                <v-btn variant="outlined" :aria-disabled="currentIndex === 0" :class="{ 'opacity-50': currentIndex === 0 }" @click="move(current.key, -1)">{{ t('emotionBanner.areas.up') }}</v-btn>
                <v-btn variant="outlined" :aria-disabled="currentIndex === entries.length - 1" :class="{ 'opacity-50': currentIndex === entries.length - 1 }" @click="move(current.key, 1)">{{ t('emotionBanner.areas.down') }}</v-btn>
              </template>
            </div>
            <p v-if="!readonly && entries.length > 1" class="text-body-2 text-medium-emphasis mt-2">{{ t('emotionBanner.areas.order') }}</p>
          </section>
        </div>
        <v-alert type="info" variant="tonal" density="compact" class="mt-6">{{ t('emotionBanner.areas.insteadOfLink') }}</v-alert>
        <div class="d-sr-only" aria-live="polite">{{ announcement }}</div>
      </v-card-text>
      <v-card-actions class="flex-wrap">
        <v-spacer />
        <v-btn @click="cancel">{{ t(readonly ? 'confirm.close' : 'confirm.cancel') }}</v-btn>
        <v-btn v-if="!readonly" color="primary" variant="flat" @click="apply">{{ t('designer.apply') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
/* holds the texts for screen readers, else they make the dialog longer */
.areas__body {
  position: relative;
}
.areas {
  display: flex;
  flex-wrap: wrap;
  gap: 24px 32px;
  align-items: flex-start;
}
.areas__main {
  flex: 2 1 420px;
  min-width: 0;
}
.areas__form {
  flex: 1 1 280px;
  min-width: 0;
}
.areas__frame {
  position: relative;
  width: 100%;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgba(var(--v-theme-on-surface), 0.06);
  user-select: none;
}
.areas__image {
  display: block;
  width: 100%;
  height: 100%;
}
.areas__missing {
  position: absolute;
  inset: 0;
  padding: 8px;
}
.areas__area {
  position: absolute;
  overflow: visible;
  padding: 0;
  border: 2px dashed rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-surface), 0.6);
  color: rgb(var(--v-theme-on-surface));
  font: inherit;
  text-align: start;
  cursor: move;
}
.areas__area--selected {
  z-index: 1;
  border: 3px solid rgb(var(--v-theme-primary));
  touch-action: none;
}
.areas__area:focus-visible {
  outline: 3px solid rgb(var(--v-theme-on-surface));
  outline-offset: 2px;
}
.areas__name {
  position: absolute;
  inset: 0;
  overflow: hidden;
  padding: 2px 6px;
  font-weight: 600;
}
.areas__handle {
  position: absolute;
  width: 12px;
  height: 12px;
  margin: -6px;
  border: 2px solid rgb(var(--v-theme-surface));
  background: rgb(var(--v-theme-primary));
  touch-action: none;
}
/* larger than it looks, for fingers */
.areas__handle::before {
  position: absolute;
  inset: -10px;
  content: '';
}
.areas__handle--n { top: 0; left: 50%; cursor: ns-resize; }
.areas__handle--s { top: 100%; left: 50%; cursor: ns-resize; }
.areas__handle--e { top: 50%; left: 100%; cursor: ew-resize; }
.areas__handle--w { top: 50%; left: 0; cursor: ew-resize; }
.areas__handle--nw { top: 0; left: 0; cursor: nwse-resize; }
.areas__handle--se { top: 100%; left: 100%; cursor: nwse-resize; }
.areas__handle--ne { top: 0; left: 100%; cursor: nesw-resize; }
.areas__handle--sw { top: 100%; left: 0; cursor: nesw-resize; }
.areas__table th[scope='row'] {
  min-width: 160px;
  font-weight: 400;
}
.areas__row--selected {
  box-shadow: inset 3px 0 rgb(var(--v-theme-primary));
}
.areas__choose {
  max-width: 100%;
  height: auto;
  min-height: 36px;
  text-align: start;
  white-space: normal;
}
.areas__link {
  min-width: 120px;
  overflow-wrap: anywhere;
}
.areas__problems {
  padding: 0 16px 8px;
  list-style: none;
}
.areas__numbers {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px 16px;
}
</style>
