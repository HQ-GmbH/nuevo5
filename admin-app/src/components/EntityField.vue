<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Choice of records (articles, categories, customers …) by search: GET /v1/entities/{type}. The value is what is stored
// (ID or number), never the record. A record that no longer exists stays in the value until the user removes it.
// Texts: i18n/shared.ts.
import { mdiClose } from '@mdi/js';
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../api/client';
import type { EntityItem } from '../api/types/common';
import { useConfirm } from '../composables/confirm';
import { type EntityHits, entitySearchPath, useEntityLabels } from '../composables/useEntityLabels';
import { focusAfterRemoval } from '../focus';
import { useSessionStore } from '../stores/session';
import SortableList from './SortableList.vue';

type Value = number | string;

const props = defineProps<{
  /** Type of GET /v1/entities, e.g. "article" */
  type: string;
  label?: string;
  hint?: string;
  errorMessages?: string[];
  disabled?: boolean;
  readonly?: boolean;
  multiple?: boolean;
  /** The order is part of the value (only with multiple) */
  sortable?: boolean;
  /** What is stored; "number" is e.g. the order number of an article or the ISO code of a country */
  valueKey?: 'id' | 'number';
  /** Fixed filters of the search, e.g. { active: true } */
  filter?: Record<string, string | number | boolean>;
  /** Most entries with multiple, 100 if missing */
  maxItems?: number;
  /** Records the page knows already, so they are not asked for */
  initial?: EntityItem[];
  /** Stored names by value: a record that no longer exists is shown with its name instead of the bare value */
  names?: Readonly<Record<Value, string>>;
  density?: 'default' | 'comfortable' | 'compact';
  hideDetails?: boolean;
}>();
const value = defineModel<Value | Value[] | null>({ required: true });
const emit = defineEmits<{ picked: [items: EntityItem[]] }>();
const { t, te } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const resolver = useEntityLabels();

const key = computed(() => props.valueKey ?? 'id');
const max = computed(() => props.maxItems ?? 100);
const values = computed<Value[]>(() => (Array.isArray(value.value) ? value.value : value.value === null || value.value === '' ? [] : [value.value]));

/** A list can have thousands of entries: names are loaded and rows are drawn for the first ones and what was just picked. */
const PAGE = 100;
const visible = ref(PAGE);
const justPicked = shallowRef<ReadonlySet<Value>>(new Set());
const shown = computed<Value[]>(() => (props.multiple && !props.sortable && values.value.length > visible.value
  ? values.value.filter((item, index) => index < visible.value || justPicked.value.has(item))
  : values.value));

/** Records by value; null: asked for, does not exist (any more) */
const known = shallowRef(new Map<Value, EntityItem | null>());
const forbidden = ref(false);
const resolveFailed = ref(false);

function learn(items: readonly EntityItem[]): void {
  const next = new Map(known.value);
  items.forEach((item) => next.set(item.value, item));
  known.value = next;
}

async function resolve(): Promise<void> {
  const { type } = props;
  const unknown = shown.value.filter((item) => !known.value.has(item));
  if (unknown.length === 0) {
    return;
  }
  resolveFailed.value = false;
  try {
    const result = await resolver.resolve(type, key.value, unknown);
    if (type !== props.type) {
      return;
    }
    forbidden.value = result.forbidden;
    if (!result.forbidden) {
      const next = new Map(known.value);
      unknown.forEach((item) => next.set(item, result.items.get(item) ?? null));
      known.value = next;
    }
  } catch {
    resolveFailed.value = true;
  }
}

watch(() => [props.type, key.value], (_next, previous) => {
  if (previous !== undefined) {
    known.value = new Map();
    hits.value = [];
    forbidden.value = false;
  }
});
watch(() => props.initial, (items) => learn(items ?? []), { immediate: true });
watch([shown, () => props.type], () => void resolve(), { immediate: true });

// Search

const search = ref('');
const hits = shallowRef<EntityItem[]>([]);
const total = ref(0);
const searching = ref(false);
const searchError = ref<string | null>(null);
const menu = ref(false);
let request = 0;
let timer: ReturnType<typeof setTimeout> | undefined;

async function find(): Promise<void> {
  const current = ++request;
  searching.value = true;
  searchError.value = null;
  // the input shows the chosen record: opening the list offers all records, not only this one
  const text = !props.multiple && search.value === selectedTitle.value ? '' : search.value;
  try {
    const answer = await session.api().get<EntityHits>(entitySearchPath(props.type, { text, key: key.value, filter: props.filter }));
    if (current === request) {
      hits.value = answer.data;
      total.value = answer.meta.total;
    }
  } catch (error) {
    if (current === request) {
      hits.value = [];
      total.value = 0;
      searchError.value = t(error instanceof ApiError && error.status === 403 ? 'entity.searchForbidden' : 'entity.searchFailed');
    }
  } finally {
    if (current === request) {
      searching.value = false;
    }
  }
}

function typed(text: string | null): void {
  if ((text ?? '') === search.value) {
    return;
  }
  search.value = text ?? '';
  clearTimeout(timer);
  if (menu.value) {
    timer = setTimeout(() => void find(), 300);
  }
}
watch(menu, (open) => {
  if (open) {
    clearTimeout(timer);
    void find();
  }
});
onBeforeUnmount(() => clearTimeout(timer));

interface Choice {
  value: Value;
  title: string;
  subtitle?: string;
}

function missing(item: Value): string {
  const name = props.names?.[item];
  return name === undefined ? t('entity.missing', { value: item }) : t('entity.missingNamed', { name });
}

/** Stored value without a record, or not loaded yet. */
function placeholder(item: Value): string {
  if (forbidden.value) {
    return t('entity.unavailable', { value: item });
  }
  return known.value.has(item) ? missing(item) : t(resolveFailed.value ? 'entity.notLoaded' : 'entity.loading', { value: item });
}

function toChoice(item: EntityItem): Choice {
  return {
    value: item.value,
    title: item.active === false ? `${item.label} (${t('entity.inactive')})` : item.label,
    subtitle: item.description ?? undefined,
  };
}

const chosen = computed<Choice[]>(() => shown.value.map((item) => {
  const record = known.value.get(item);
  return record ? toChoice(record) : { value: item, title: placeholder(item) };
}));
const selectedTitle = computed(() => chosen.value[0]?.title ?? '');
const choices = computed<Choice[]>(() => {
  const found = hits.value.filter((item) => !props.multiple || !values.value.includes(item.value)).map(toChoice);
  // the chosen record must be in the list, else the input shows the bare value
  return props.multiple || found.some((item) => item.value === values.value[0]) ? found : [...found, ...chosen.value];
});
const full = computed(() => props.multiple === true && values.value.length >= max.value);
const typeName = computed(() => (te(`entity.type.${props.type}`) ? t(`entity.type.${props.type}`) : t('entity.record')));
const errors = computed(() => [
  ...(props.errorMessages ?? []),
  ...(searchError.value ? [searchError.value] : []),
  ...(resolveFailed.value ? [t('entity.resolveFailed')] : []),
]);
const hints = computed(() => [props.hint, full.value ? t('entity.full', { max: max.value }) : null].filter(Boolean).join(' · ') || undefined);

function set(next: Value[]): void {
  value.value = props.multiple ? next : next[0] ?? null;
  emit('picked', next.map((item) => known.value.get(item)).filter((item) => item !== undefined && item !== null));
}

function pick(item: Value | null | undefined): void {
  if (item === null || item === undefined) {
    if (!props.multiple) {
      set([]);
    }
    return;
  }
  learn(hits.value.filter((hit) => hit.value === item));
  if (!props.multiple) {
    set([item]);
    return;
  }
  if (!full.value && !values.value.includes(item)) {
    justPicked.value = new Set([...justPicked.value, item]);
    set([...values.value, item]);
  }
  search.value = '';
  // The input writes the title of the record into the search after this
  void nextTick(() => {
    search.value = '';
  });
}

const root = ref<HTMLElement | null>(null);
function remove(item: Value): void {
  const index = shown.value.indexOf(item);
  set(values.value.filter((other) => other !== item));
  void focusAfterRemoval(() => root.value, index);
}

/** Without the right to read, a removed record cannot be found again. */
async function removeUnavailable(item: Value): Promise<void> {
  if (await ask({ title: t('entity.removeTitle'), text: t('entity.removeText'), confirmLabel: t('entity.removeConfirm'), danger: true })) {
    remove(item);
  }
}

function reorder(items: Choice[]): void {
  set(items.map((item) => item.value));
}

const editable = computed(() => !props.disabled && !props.readonly);
</script>

<template>
  <!-- Without the right to read this type the value stays until the user removes it. Nothing of the record is shown. -->
  <v-input v-if="forbidden" :hint="hint" :error-messages="errorMessages" persistent-hint>
    <div ref="root" class="w-100" role="group" :aria-label="label ?? typeName">
      <div class="text-body-2 text-medium-emphasis">{{ label ?? typeName }}</div>
      <div>{{ t('entity.forbidden', values.length) }}</div>
      <ul v-if="chosen.length > 0" class="entity-field__list">
        <li v-for="item in chosen" :key="item.value">
          <span class="entity-field__name">{{ item.title }}</span>
          <v-btn v-if="editable" data-action="remove" :icon="mdiClose" size="x-small" variant="text" :aria-label="t('entity.remove', { name: item.title })" @click="removeUnavailable(item.value)" />
        </li>
      </ul>
      <v-btn v-if="shown.length < values.length" size="small" variant="text" class="mt-1" @click="visible += PAGE">{{ t('entity.showMore', { n: values.length - shown.length }) }}</v-btn>
    </div>
  </v-input>
  <div v-else ref="root" class="entity-field" role="group" :aria-label="multiple ? (label ?? typeName) : undefined">
    <v-autocomplete
      v-if="!multiple || editable"
      v-model:menu="menu"
      :model-value="multiple ? null : (values[0] ?? null)"
      :search="search"
      :items="choices"
      :label="label ?? typeName"
      :placeholder="t('entity.search')"
      :hint="hints"
      :error-messages="errors"
      :disabled="disabled"
      :readonly="readonly || full"
      :loading="searching"
      :clearable="!multiple && !readonly"
      :density="density ?? 'default'"
      :variant="density === 'compact' ? 'outlined' : undefined"
      :hide-details="hideDetails && errors.length === 0"
      :no-data-text="searching ? t('entity.searching') : t('entity.none')"
      no-filter
      persistent-hint
      persistent-placeholder
      @update:search="typed"
      @update:model-value="pick"
    >
      <template #item="{ props: itemProps, item }">
        <v-list-item v-bind="itemProps" :title="item.title" :subtitle="item.subtitle" />
      </template>
      <template v-if="total > hits.length" #append-item>
        <v-list-item class="text-caption" :title="t('entity.more', { shown: hits.length, total })" disabled />
      </template>
    </v-autocomplete>
    <template v-if="multiple">
      <div v-if="!editable" class="text-body-2 text-medium-emphasis mb-1">{{ label ?? typeName }}</div>
      <SortableList
        v-if="sortable && chosen.length > 0"
        :items="chosen"
        item-key="value"
        :item-label="(item: Choice) => item.title"
        :label="t('entity.chosen', { field: label ?? typeName })"
        :disabled="!editable"
        class="mt-2"
        @update:items="reorder"
      >
        <template #item="{ item }">
          {{ item.title }}<span v-if="item.subtitle" class="d-block text-caption text-medium-emphasis">{{ item.subtitle }}</span>
        </template>
        <template #actions="{ item }">
          <v-btn v-if="editable" data-action="remove" :icon="mdiClose" size="x-small" variant="text" :aria-label="t('entity.remove', { name: item.title })" @click="remove(item.value)" />
        </template>
      </SortableList>
      <ul v-else-if="chosen.length > 0" class="entity-field__list" :aria-label="t('entity.chosen', { field: label ?? typeName })">
        <li v-for="item in chosen" :key="item.value">
          <span class="entity-field__name">{{ item.title }}<span v-if="item.subtitle" class="text-caption text-medium-emphasis ms-2">{{ item.subtitle }}</span></span>
          <v-btn v-if="editable" data-action="remove" :icon="mdiClose" size="x-small" variant="text" :aria-label="t('entity.remove', { name: item.title })" @click="remove(item.value)" />
        </li>
      </ul>
      <p v-else-if="!editable" class="text-body-2">{{ t('entity.nothing') }}</p>
      <v-btn v-if="shown.length < values.length" size="small" variant="text" class="mt-1" @click="visible += PAGE">{{ t('entity.showMore', { n: values.length - shown.length }) }}</v-btn>
    </template>
  </div>
</template>

<style scoped>
.entity-field__list {
  list-style: none;
  padding: 0;
  margin-top: 4px;
}
.entity-field__list li {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 2px 8px;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.entity-field__name {
  flex: 1 1 auto;
  min-width: 0;
  overflow-wrap: anywhere;
}
</style>
