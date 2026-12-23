<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Translations of a record per shop (GET and PUT /v1/translations/{type}/{id}/{shopId}): the original next to each
// field, what the shop shows without translation as placeholder, and "as original" per field. Only changed fields are
// sent; the dialog stays open until saving worked. Records with endpoints of their own pass a source (translations.ts).
// Texts: i18n/shared.ts.
import { computed, defineAsyncComponent, nextTick, ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../api/client';
import type { ConfigField, FieldValue, TranslatedValue, TranslationData, TranslationFieldInfo, TranslationOverview } from '../api/types/common';
import { useConfirm } from '../composables/confirm';
import { useSave } from '../composables/useSave';
import { leaveGuard } from '../composables/useUnsavedChanges';
import { returnFocus } from '../focus';
import { formatStored } from '../format';
import { useSessionStore } from '../stores/session';
import { inheritedValue, translationChanges, translationEdit, type TranslationEdit, type TranslationPart, type TranslationSource } from '../translations';
import ConfigForm from './ConfigForm.vue';
import SaveMessages from './SaveMessages.vue';

const HtmlEditor = defineAsyncComponent(() => import('./HtmlEditor.vue'));

const props = defineProps<{
  type: string;
  recordId: number;
  /** Field that gets the focus */
  field?: string;
  /** Shop shown first, else the first one */
  shopId?: number;
  /** Other endpoints than /translations/{type}/{id} */
  source?: TranslationSource;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [result: { shopId: number; translated: boolean }] }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
returnFocus(open);
const id = useId();

const overview = shallowRef<TranslationOverview | null>(null);
const data = shallowRef<TranslationData | null>(null);
const edit = ref<TranslationEdit>({ values: {}, attributes: {} });
const shop = ref<number | null>(null);
const loading = ref(false);
const loadError = ref<string | null>(null);
const content = ref<HTMLElement | null>(null);

const path = computed(() => `/translations/${props.type}/${props.recordId}`);
const changes = computed(() => (data.value === null ? null : translationChanges(data.value, edit.value)));
const canSave = computed(() => overview.value?.canSave === true && data.value?.canSave === true);
const shopItems = computed(() => (overview.value?.shops ?? []).map((item) => ({
  value: item.id,
  title: `${item.mainId === null ? '' : '– '}${item.name}`,
  subtitle: [item.locale, t(item.translated ? 'translation.translated' : 'translation.untranslated'), item.active ? null : t('translation.inactive')].filter(Boolean).join(' · '),
})));
const currentShop = computed(() => overview.value?.shops.find((item) => item.id === shop.value) ?? null);

const { saving, conflict, message, save, fieldErrors, clear } = useSave<object, { changed: string | null }>({
  path: () => (props.source !== undefined && shop.value !== null ? props.source.path(shop.value) : `${path.value}/${shop.value}`),
  changed: () => data.value?.changed ?? null,
  done: (saved) => {
    const answer = props.source === undefined ? saved as TranslationData : props.source.read(saved);
    apply(answer);
    const translated = answer.translated ?? [...Object.values(answer.values), ...Object.values(answer.attributes)].some((item) => item.value !== null);
    if (overview.value) {
      overview.value = { ...overview.value, shops: overview.value.shops.map((item) => (item.id === answer.shopId ? { ...item, translated } : item)) };
    }
    emit('saved', { shopId: answer.shopId, translated });
  },
});

const confirmLeave = leaveGuard(() => changes.value !== null, () => ask({
  title: t('unsaved.title'),
  text: t('translation.unsaved', { shop: currentShop.value?.name ?? '' }),
  confirmLabel: t('unsaved.discard'),
  danger: true,
}));

function apply(answer: TranslationData): void {
  data.value = answer;
  edit.value = translationEdit(answer);
}

function problem(error: unknown): string {
  const status = error instanceof ApiError ? error.status : null;
  return t(status === 403 ? 'translation.forbidden' : status === 404 ? 'translation.notFound' : 'translation.loadFailed');
}

async function loadShop(next: number): Promise<void> {
  shop.value = next;
  data.value = null;
  loadError.value = null;
  clear();
  loading.value = true;
  try {
    const answer = props.source === undefined ? await session.api().get<TranslationData>(`${path.value}/${next}`) : props.source.read(await session.api().get(props.source.path(next)));
    if (shop.value === next) {
      apply(answer);
    }
  } catch (error) {
    if (shop.value === next) {
      loadError.value = problem(error);
    }
  } finally {
    if (shop.value === next) {
      loading.value = false;
    }
  }
}

async function load(): Promise<void> {
  overview.value = null;
  data.value = null;
  shop.value = null;
  loadError.value = null;
  clear();
  loading.value = true;
  try {
    const answer = await (props.source?.overview() ?? session.api().get<TranslationOverview>(path.value));
    overview.value = answer;
    const first = answer.shops.find((item) => item.id === props.shopId) ?? answer.shops[0];
    if (first) {
      await loadShop(first.id);
      await focusField();
    }
  } catch (error) {
    loadError.value = problem(error);
  } finally {
    loading.value = false;
  }
}

async function focusField(): Promise<void> {
  if (props.field === undefined) {
    return;
  }
  await nextTick();
  const row = content.value?.querySelector<HTMLElement>(`[data-field="${CSS.escape(props.field)}"]`);
  row?.scrollIntoView({ block: 'center' });
  row?.querySelector<HTMLElement>('input, textarea, [contenteditable="true"], button')?.focus();
}

watch(open, (value) => {
  if (value) {
    void load();
  }
}, { immediate: true });

async function changeShop(next: number | null): Promise<void> {
  if (next !== null && next !== shop.value && await confirmLeave()) {
    await loadShop(next);
  }
}

async function close(): Promise<void> {
  if (!saving.value && await confirmLeave()) {
    open.value = false;
  }
}

async function submit(force = false): Promise<void> {
  if (changes.value !== null) {
    await save(props.source?.write(changes.value) ?? changes.value, force);
  }
}

// Fields

interface Row {
  part: TranslationPart;
  field: TranslationFieldInfo;
  key: string;
  label: string;
  item: TranslatedValue;
}

function rowsOf(part: TranslationPart, fields: readonly TranslationFieldInfo[]): Row[] {
  return fields.flatMap((field) => {
    const item = data.value?.[part][field.name];
    const key = `translation.field.${props.type}.${field.name}`;
    return item === undefined ? [] : [{ part, field, key: `${part}.${field.name}`, label: field.label ?? (te(key) ? t(key) : field.name), item }];
  });
}
const rows = computed<Row[]>(() => (overview.value === null || data.value === null ? [] : [...rowsOf('values', overview.value.fields), ...rowsOf('attributes', overview.value.attributes)]));

function valueOf(row: Row): FieldValue {
  return edit.value[row.part][row.field.name] ?? null;
}

function update(row: Row, value: FieldValue): void {
  edit.value = { ...edit.value, [row.part]: { ...edit.value[row.part], [row.field.name]: value } };
}

/** Value for people; HTML as plain text, records and files as stored. */
function display(row: Row, value: FieldValue): string {
  if (value === null || value === '' || (Array.isArray(value) && value.length === 0)) {
    return t('translation.empty');
  }
  if (typeof value === 'boolean') {
    return t(value ? 'translation.yes' : 'translation.no');
  }
  if (row.field.type === 'html') {
    return new DOMParser().parseFromString(String(value), 'text/html').body.textContent?.replace(/\s+/g, ' ').trim() || t('translation.empty');
  }
  const option = row.field.options?.find((item) => item.value === value);
  if (option === undefined && (row.field.type === 'date' || row.field.type === 'datetime')) {
    return formatStored(value, locale.value);
  }
  return option?.label ?? (Array.isArray(value) ? value.join(', ') : String(value));
}

function placeholder(row: Row): string | undefined {
  const value = inheritedValue(row.item);
  return value === null || value === '' ? undefined : display(row, value);
}

const TEXT_TYPES = ['text', 'textarea', 'html', 'boolean'];
const booleanItems = computed(() => [
  { value: null, title: t('translation.asOriginal') },
  { value: true, title: t('translation.yes') },
  { value: false, title: t('translation.no') },
]);

/** Other types (choices, records, files, numbers) and code use the generic form, one field at a time. */
function formField(row: Row): ConfigField {
  return {
    ...row.field,
    maxLength: row.field.maxLength ?? undefined,
    label: row.label,
    help: null,
    required: false,
    scope: 'record',
    default: null,
    value: row.item.value,
    inherited: false,
    readOnly: !canSave.value,
  };
}

const NO_RESET = new Set<string>();
</script>

<template>
  <v-dialog :model-value="open" max-width="980" scrollable persistent :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => { if (!value) close(); }" @keydown.esc="close">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ overview ? t('translation.title', { name: overview.label }) : t('translation.open') }}</v-card-title>
      <v-card-text>
        <div ref="content">
          <v-alert v-if="loadError" type="warning" variant="tonal" density="compact" role="alert" class="mb-3">
            {{ loadError }}
            <v-btn size="small" variant="text" @click="load">{{ t('translation.retry') }}</v-btn>
          </v-alert>
          <p v-if="overview && overview.shops.length === 0">{{ t('translation.noShops') }}</p>
          <v-select v-if="overview && overview.shops.length > 0" :model-value="shop" :items="shopItems" :label="t('translation.shop')" :disabled="saving" item-props @update:model-value="changeShop" />
          <p v-if="currentShop?.fallbackName" class="text-body-2 text-medium-emphasis mb-3">{{ t('translation.fallback', { shop: currentShop.fallbackName }) }}</p>
          <p v-if="source?.note && overview" class="text-body-2 mb-3">{{ source.note }}</p>
          <v-progress-linear v-if="loading" indeterminate :aria-label="t('translation.loading')" />
          <SaveMessages :message="message" :conflict="conflict" @reload="shop !== null && loadShop(shop)" @force="submit(true)" />
          <p v-if="data && !canSave" class="text-body-2 mb-3">{{ t('translation.readOnly') }}</p>

          <div v-for="row in rows" :key="`${shop}:${row.key}`" class="translation-row" :data-field="row.field.name">
            <div class="translation-row__original">
              <div class="text-body-2 font-weight-medium">{{ row.label }}</div>
              <div class="text-caption text-medium-emphasis">{{ t('translation.original') }}</div>
              <div class="translation-row__text">{{ display(row, row.item.original) }}</div>
              <template v-if="row.item.fallback !== null">
                <div class="text-caption text-medium-emphasis mt-1">{{ currentShop?.fallbackName ?? t('translation.fallbackShop') }}</div>
                <div class="translation-row__text">{{ display(row, row.item.fallback) }}</div>
              </template>
            </div>
            <div class="translation-row__input">
              <v-text-field
                v-if="row.field.type === 'text'"
                :model-value="valueOf(row) ?? ''"
                :label="row.label"
                :placeholder="placeholder(row)"
                :maxlength="row.field.maxLength ?? undefined"
                :readonly="!canSave"
                :error-messages="fieldErrors(row.key)"
                persistent-placeholder
                @update:model-value="update(row, $event)"
              />
              <v-textarea
                v-else-if="row.field.type === 'textarea' && !row.field.code"
                :model-value="String(valueOf(row) ?? '')"
                :label="row.label"
                :placeholder="placeholder(row)"
                :maxlength="row.field.maxLength ?? undefined"
                :readonly="!canSave"
                :error-messages="fieldErrors(row.key)"
                auto-grow
                rows="3"
                persistent-placeholder
                @update:model-value="update(row, $event)"
              />
              <HtmlEditor
                v-else-if="row.field.type === 'html'"
                :model-value="String(valueOf(row) ?? '')"
                :label="row.label"
                :maxlength="row.field.maxLength ?? undefined"
                :disabled="!canSave"
                :error-messages="fieldErrors(row.key)"
                @update:model-value="update(row, $event)"
              />
              <v-select
                v-else-if="row.field.type === 'boolean'"
                :model-value="valueOf(row)"
                :items="booleanItems"
                :label="row.label"
                :readonly="!canSave"
                :error-messages="fieldErrors(row.key)"
                persistent-placeholder
                @update:model-value="update(row, $event)"
              />
              <template v-else-if="!TEXT_TYPES.includes(row.field.type) || row.field.code">
                <ConfigForm
                  :model-value="{ [row.field.name]: valueOf(row) }"
                  :fields="[formField(row)]"
                  :errors="{}"
                  :reset="NO_RESET"
                  :resettable="false"
                  @update:model-value="update(row, $event[row.field.name] ?? null)"
                />
                <p v-for="text in fieldErrors(row.key)" :key="text" class="text-error text-caption" role="alert">{{ text }}</p>
              </template>
              <v-btn v-if="canSave && valueOf(row) !== null && valueOf(row) !== ''" size="x-small" variant="text" :aria-label="t('translation.resetField', { field: row.label })" @click="update(row, null)">{{ t('translation.reset') }}</v-btn>
            </div>
          </div>
        </div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn :disabled="saving" @click="close">{{ t('translation.close') }}</v-btn>
        <v-btn v-if="canSave" color="primary" variant="flat" :loading="saving" :disabled="changes === null" @click="submit()">{{ t('translation.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.translation-row {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
  gap: 16px;
  padding-block: 12px;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.translation-row__text {
  max-height: 9rem;
  overflow: auto;
  overflow-wrap: anywhere;
  white-space: pre-line;
}
@media (max-width: 699.98px) {
  .translation-row {
    grid-template-columns: minmax(0, 1fr);
    gap: 4px;
  }
}
</style>
