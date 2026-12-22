<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One page of the order set by hand, as a list or as tiles: dragging (also several chosen articles), buttons for the
// keyboard and typing the place. The page saves and loads again; the focus stays on the button. Texts: i18n.ts.
import { mdiArrowLeft, mdiArrowRight, mdiChevronDown, mdiChevronUp, mdiDrag, mdiPinOffOutline } from '@mdi/js';
import { nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { OrderedArticle } from '../../api/types/category-articles';
import { formatMoney } from '../../format';
import ArticlePreview from './ArticlePreview.vue';
import { dropPlace, focusTarget, placeOf } from './categoryArticles';

const props = defineProps<{
  articles: OrderedArticle[];
  layout: 'list' | 'tiles';
  total: number;
  readonly: boolean;
  /** Saving: nothing else can be moved */
  busy: boolean;
}>();
const selected = defineModel<number[]>('selected', { required: true });
/** follow: the page shows the new place, so that the arrows can go on beyond the end of a page */
const emit = defineEmits<{ move: [articleIds: number[], place: number, follow: boolean]; release: [articleIds: number[]] }>();
const { t, locale } = useI18n();

const root = ref<HTMLElement | null>(null);
const typed = ref<Record<number, string>>({});
const invalid = ref<number | null>(null);
let focus: { id: number; action: string } | null = null;
/** Article whose typed place is being saved */
let saved: number | null = null;

watch(() => props.articles, async (articles, previous) => {
  // what is being typed in another field meanwhile stays
  const active = document.activeElement as HTMLElement | null;
  const editing = Number(active?.closest('[data-article]')?.getAttribute('data-article'));
  const text = typed.value[editing];
  typed.value = text !== undefined && editing !== focus?.id && editing !== saved ? { [editing]: text } : {};
  saved = null;
  invalid.value = null;
  const wanted = focus;
  focus = null;
  const inside = active !== null && active !== root.value && root.value?.contains(active) === true;
  await nextTick();
  if (wanted === null) {
    // moving the row in the page takes the focus away from it
    if (inside && active.isConnected && document.activeElement !== active) {
      active.focus();
    }
  } else {
    const id = focusTarget(previous.map((article) => article.id), articles.map((article) => article.id), wanted.id);
    const element = root.value?.querySelector<HTMLElement>(`[data-article="${id}"] [data-action="${wanted.action}"]`);
    // Vuetify puts data attributes of a field at its outer element
    (element?.querySelector('input') ?? element ?? root.value)?.focus();
  }
});
/** For changes whose button is gone afterwards */
defineExpose({ focus: () => root.value?.focus() });

function select(id: number, value: boolean | null): void {
  selected.value = value === true ? [...selected.value, id] : selected.value.filter((item) => item !== id);
}

function step(article: OrderedArticle, by: 1 | -1): void {
  const place = article.place + by;
  if (!props.busy && place >= 1 && place <= props.total) {
    focus = { id: article.id, action: by === 1 ? 'later' : 'earlier' };
    emit('move', [article.id], place, true);
  }
}

/** With Enter the focus stays in the field; leaving the field saves as well, but the focus goes on */
function type(article: OrderedArticle, stay: boolean): void {
  const text = typed.value[article.id];
  if (props.busy || text === undefined) {
    return;
  }
  if (text.trim() === String(article.place)) {
    invalid.value = invalid.value === article.id ? null : invalid.value;
    return;
  }
  const place = placeOf(text, props.total);
  invalid.value = place === null ? article.id : null;
  if (place !== null) {
    focus = stay ? { id: article.id, action: 'place' } : null;
    saved = article.id;
    emit('move', [article.id], place, false);
  }
}

function release(article: OrderedArticle): void {
  if (!props.busy) {
    // the button is gone afterwards
    focus = { id: article.id, action: 'place' };
    emit('release', [article.id]);
  }
}

// Dragging

const dragged = ref<number[]>([]);
const over = ref<{ index: number; after: boolean } | null>(null);

function dragStart(event: DragEvent, article: OrderedArticle): void {
  if (props.readonly || props.busy) {
    event.preventDefault();
    return;
  }
  // in the order of the page, not in that of the clicks
  dragged.value = selected.value.includes(article.id) ? props.articles.filter((item) => selected.value.includes(item.id)).map((item) => item.id) : [article.id];
  // Firefox starts dragging only with data
  event.dataTransfer?.setData('text/plain', article.name);
}

function dragOver(event: DragEvent, index: number): void {
  if (dragged.value.length === 0) {
    return;
  }
  event.preventDefault();
  const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
  over.value = { index, after: props.layout === 'list' ? event.clientY > box.top + box.height / 2 : event.clientX > box.left + box.width / 2 };
}

function drop(): void {
  const ids = props.articles.map((article) => article.id);
  if (over.value !== null && dragged.value.length > 0 && !(dragged.value.length === 1 && ids[over.value.index] === dragged.value[0])) {
    emit('move', dragged.value, dropPlace(ids, dragged.value, over.value.index, over.value.after, (props.articles[0]?.place ?? 1) - 1), false);
  }
  dragEnd();
}

function dragEnd(): void {
  dragged.value = [];
  over.value = null;
}
</script>

<template>
  <ol ref="root" tabindex="-1" class="order" :class="`order--${layout}`" :aria-label="t('categoryArticles.order.list')" :aria-busy="busy">
    <li
      v-for="(article, index) in articles"
      :key="article.id"
      :data-article="article.id"
      class="order__item"
      :class="{
        'order__item--dragged': dragged.includes(article.id),
        'order__item--before': over?.index === index && !over.after,
        'order__item--after': over?.index === index && over.after,
        'order__item--fixed': article.position !== null,
      }"
      @dragover="dragOver($event, index)"
      @drop.prevent="drop"
    >
      <div v-if="!readonly" class="order__grip">
        <v-checkbox-btn :model-value="selected.includes(article.id)" density="compact" :aria-label="t('categoryArticles.order.select', { name: article.name })" @update:model-value="select(article.id, $event)" />
        <span class="order__handle" draggable="true" :title="t('categoryArticles.order.drag')" aria-hidden="true" @dragstart="dragStart($event, article)" @dragend="dragEnd"><v-icon :icon="mdiDrag" size="20" /></span>
      </div>
      <ArticlePreview :path="article.image" :size="layout === 'list' ? 44 : 110" />
      <div class="order__text">
        <span class="order__name">{{ article.name }}</span>
        <span v-if="article.description" class="d-block text-caption text-medium-emphasis">{{ article.description }}</span>
        <span v-if="article.price !== null" class="d-block text-caption">{{ formatMoney(article.price, null, locale) }}</span>
        <v-chip v-if="article.position !== null" size="x-small" label color="primary" variant="tonal">{{ t('categoryArticles.order.fixed') }}</v-chip>
      </div>
      <div class="order__actions">
        <v-text-field
          v-if="!readonly"
          data-action="place"
          :model-value="typed[article.id] ?? String(article.place)"
          :label="t('categoryArticles.order.place')"
          :aria-label="t('categoryArticles.order.placeOf', { name: article.name })"
          :error="invalid === article.id"
          inputmode="numeric"
          maxlength="9"
          density="compact"
          variant="outlined"
          hide-details
          class="order__place"
          @update:model-value="typed = { ...typed, [article.id]: $event }"
          @keydown.enter.prevent="type(article, true)"
          @blur="type(article, false)"
        />
        <span v-else class="text-body-2">{{ article.place }}</span>
        <template v-if="!readonly">
          <!-- aria-disabled instead of disabled: the button keeps the focus while saving and at the ends of the list -->
          <v-btn data-action="earlier" :icon="layout === 'list' ? mdiChevronUp : mdiArrowLeft" size="x-small" variant="text" :aria-disabled="busy || article.place === 1" :class="{ 'order__button--off': article.place === 1 }" :aria-label="t('categoryArticles.order.earlier', { name: article.name })" :title="t('categoryArticles.order.earlier', { name: article.name })" @click="step(article, -1)" />
          <v-btn data-action="later" :icon="layout === 'list' ? mdiChevronDown : mdiArrowRight" size="x-small" variant="text" :aria-disabled="busy || article.place >= total" :class="{ 'order__button--off': article.place >= total }" :aria-label="t('categoryArticles.order.later', { name: article.name })" :title="t('categoryArticles.order.later', { name: article.name })" @click="step(article, 1)" />
          <v-btn v-if="article.position !== null" data-action="release" :icon="mdiPinOffOutline" size="x-small" variant="text" :aria-disabled="busy" :aria-label="t('categoryArticles.order.releaseOne', { name: article.name })" :title="t('categoryArticles.order.releaseOne', { name: article.name })" @click="release(article)" />
        </template>
      </div>
      <p v-if="invalid === article.id" class="order__error text-caption text-error" role="alert">{{ t('categoryArticles.order.placeInvalid', { total }) }}</p>
    </li>
  </ol>
</template>

<style scoped>
.order {
  list-style: none;
  padding: 0;
}
.order--tiles {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
  gap: 12px;
}
.order__item {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 4px 8px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.order--list .order__item {
  flex-wrap: wrap;
}
.order--list .order__item + .order__item {
  margin-top: 4px;
}
.order--tiles .order__item {
  flex-direction: column;
  align-items: stretch;
  padding: 8px;
}
.order--tiles .article-preview {
  align-self: center;
}
.order__item--fixed {
  border-color: rgb(var(--v-theme-primary));
}
.order__item--dragged {
  opacity: 0.5;
}
.order--list .order__item--before {
  box-shadow: 0 -3px 0 rgb(var(--v-theme-primary));
}
.order--list .order__item--after {
  box-shadow: 0 3px 0 rgb(var(--v-theme-primary));
}
.order--tiles .order__item--before {
  box-shadow: -4px 0 0 rgb(var(--v-theme-primary));
}
.order--tiles .order__item--after {
  box-shadow: 4px 0 0 rgb(var(--v-theme-primary));
}
.order__grip {
  display: flex;
  align-items: center;
  flex: 0 0 auto;
}
.order__handle {
  cursor: grab;
  padding: 4px;
}
.order__text {
  flex: 1 1 160px;
  min-width: 0;
  overflow-wrap: anywhere;
}
.order--tiles .order__text {
  flex-basis: auto;
}
.order__name {
  font-weight: 500;
}
.order__actions {
  display: flex;
  align-items: center;
  flex: 0 0 auto;
}
.order__place {
  width: 84px;
  flex: 0 0 auto;
}
.order__button--off {
  opacity: 0.35;
}
.order__error {
  flex-basis: 100%;
  margin: 0;
}
</style>
