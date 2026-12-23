<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Where the articles come from: up to five sources in their order. A new one is chosen in a dialog.
import { mdiDeleteOutline, mdiOpenInNew, mdiPlus } from '@mdi/js';
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EmotionFormOptions } from '../../api/types/emotions';
import EntityField from '../../components/EntityField.vue';
import SortableList from '../../components/SortableList.vue';
import { focusAfterRemoval, returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { type AutofillSource, MAX_SOURCES, sourceKey } from './autofill';
import type { SourceNames } from './useSourceNames';

const props = defineProps<{
  sortings: EmotionFormOptions['sortings'];
  names: SourceNames;
  /** The shopping world has categories, which can be a source as well */
  hasCategories: boolean;
  readonly: boolean;
  /** Texts for the source at this place */
  errors: (index: number) => string[];
  /** Texts for the list as a whole */
  listErrors: string[];
}>();
const sources = defineModel<AutofillSource[]>({ required: true });
const { t } = useI18n();
const session = useSessionStore();
const id = useId();
const root = ref<HTMLElement | null>(null);

type Entry = { key: string; source: AutofillSource };
const entries = computed<Entry[]>({
  get: () => sources.value.map((source) => ({ key: sourceKey(source), source })),
  set: (list) => { sources.value = list.map(({ source }) => source); },
});
const nameOf = ({ source }: Entry): string => props.names.name(source);

function linkOf(source: AutofillSource): { name: string; params: { id: string } } | null {
  const record = source.type === 'stream' ? { name: 'product-stream', id: source.streamId } : { name: 'category', id: source.categoryId };
  return record.id === null || props.names.isMissing(source) || !session.can(source.type === 'stream' ? 'productstream' : 'category', 'read') ? null : { name: record.name, params: { id: String(record.id) } };
}

/** With the stored one, also if it does not exist any more */
function sortingItems(stored: number | null): Array<{ value: number | null; title: string }> {
  const preset = props.sortings.find(({ active }) => active);
  return [
    { value: null, title: preset === undefined ? t('autofill.sources.sortingNone') : t('autofill.sources.sortingPreset', { name: preset.name }) },
    ...props.sortings.map((sorting) => ({ value: sorting.id, title: sorting.active ? sorting.name : t('autofill.sources.sortingInactive', { name: sorting.name }) })),
    ...(stored === null || props.sortings.some((sorting) => sorting.id === stored) ? [] : [{ value: stored, title: t('autofill.sources.sortingGone') }]),
  ];
}
function sort(index: number, sortingId: number | null): void {
  sources.value = sources.value.map((source, at) => (at === index && source.type === 'category' ? { ...source, sortingId } : source));
}

function remove(index: number): void {
  sources.value = sources.value.filter((_source, at) => at !== index);
  void focusAfterRemoval(() => root.value, index);
}

// Adding

type Kind = 'stream' | 'category' | 'own';
const open = ref(false);
returnFocus(open);
const kind = ref<Kind>('stream');
const recordId = ref<number | null>(null);
const sortingId = ref<number | null>(null);
const problem = ref<string | null>(null);
const canReadStreams = computed(() => session.can('productstream', 'read'));
const kinds = computed(() => (['stream', 'category', 'own'] as const).map((value) => ({
  value,
  disabled: value === 'stream' ? !canReadStreams.value : value === 'own' && (!props.hasCategories || has({ type: 'category', categoryId: null, sortingId: null })),
})));
const has = (source: AutofillSource): boolean => sources.value.some((other) => sourceKey(other) === sourceKey(source));
watch(kind, () => {
  recordId.value = null;
  problem.value = null;
});
watch(recordId, () => { problem.value = null; });

function start(): void {
  kind.value = kinds.value.find(({ disabled }) => !disabled)?.value ?? 'category';
  recordId.value = null;
  sortingId.value = null;
  problem.value = null;
  open.value = true;
}

function add(): void {
  if (kind.value !== 'own' && recordId.value === null) {
    problem.value = t(`autofill.sources.choose.${kind.value}`);
    return;
  }
  const source: AutofillSource = kind.value === 'stream' ? { type: 'stream', streamId: recordId.value ?? 0 } : { type: 'category', categoryId: kind.value === 'own' ? null : recordId.value, sortingId: sortingId.value };
  if (has(source)) {
    problem.value = t('autofill.sources.duplicate');
    return;
  }
  // the page takes over the new list with the next rendering only
  const list = [...sources.value, source];
  sources.value = list;
  open.value = false;
  if (list.length >= MAX_SOURCES) {
    // the button that opened the dialog is disabled now and cannot get the focus back
    void focusAfterRemoval(() => root.value, MAX_SOURCES);
  }
}
</script>

<template>
  <div ref="root">
    <p class="mb-2">{{ t('autofill.sources.text') }}</p>
    <SortableList v-if="entries.length > 0" v-model:items="entries" item-key="key" :item-label="nameOf" :label="t('autofill.sources.label')" :disabled="readonly">
      <template #item="{ item, index }">
        <div class="autofill-source">
          <div>
            <router-link v-if="linkOf(item.source)" :to="linkOf(item.source)!" class="font-weight-medium">{{ nameOf(item) }}</router-link>
            <strong v-else class="font-weight-medium">{{ nameOf(item) }}</strong>
            <div class="text-body-2 text-medium-emphasis">{{ t(item.source.type === 'stream' ? 'autofill.sources.kind.stream' : item.source.categoryId === null ? 'autofill.sources.kind.ownHint' : 'autofill.sources.kind.category') }}</div>
          </div>
          <v-select v-if="item.source.type === 'category'" :model-value="item.source.sortingId" :items="sortingItems(item.source.sortingId)" :label="t('autofill.sources.sorting')" :aria-label="t('autofill.sources.sortingOf', { name: nameOf(item) })" density="compact" hide-details :readonly="readonly" @update:model-value="(value: number | null) => sort(index, value)" />
        </div>
        <p v-for="text in errors(index)" :key="text" class="text-error text-body-2 mb-0">{{ text }}</p>
      </template>
      <template v-if="!readonly" #actions="{ item, index }">
        <v-btn :icon="mdiDeleteOutline" size="small" variant="text" data-action="remove" :aria-label="t('autofill.sources.removeOne', { name: nameOf(item) })" :title="t('autofill.sources.remove')" @click="remove(index)" />
      </template>
    </SortableList>
    <p v-else class="mb-2">{{ t('autofill.sources.empty') }}</p>
    <p v-for="text in listErrors" :key="text" class="text-error text-body-2 mb-0" role="alert">{{ text }}</p>
    <div class="d-flex flex-wrap align-center ga-3 mt-3">
      <v-btn v-if="!readonly" variant="outlined" :prepend-icon="mdiPlus" :disabled="sources.length >= MAX_SOURCES" @click="start">{{ t('autofill.sources.add') }}</v-btn>
      <span class="text-body-2 text-medium-emphasis">{{ t('autofill.sources.count', { n: sources.length, max: MAX_SOURCES }) }}</span>
      <router-link v-if="!readonly && session.can('productstream', 'create')" :to="{ name: 'product-stream-new' }" target="_blank" rel="noopener">{{ t('autofill.sources.newStream') }}<v-icon :icon="mdiOpenInNew" size="14" class="ms-1" aria-hidden="true" /><span class="d-sr-only">{{ t('emotions.settings.newWindow') }}</span></router-link>
    </div>

    <v-dialog v-model="open" max-width="560" scrollable :aria-labelledby="`${id}-title`">
      <v-card>
        <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('autofill.sources.add') }}</v-card-title>
        <v-card-text>
          <form :id="`${id}-form`" novalidate @submit.prevent="add">
            <v-radio-group v-model="kind" :label="t('autofill.sources.from')" hide-details class="mb-4">
              <v-radio v-for="entry in kinds" :key="entry.value" :value="entry.value" :disabled="entry.disabled">
                <template #label>
                  <span>{{ t(`autofill.sources.kind.${entry.value}`) }}<span class="d-block text-body-2 text-medium-emphasis">{{ t(entry.value === 'stream' && !canReadStreams ? 'autofill.sources.kind.streamForbidden' : `autofill.sources.kind.${entry.value}Hint`) }}</span></span>
                </template>
              </v-radio>
            </v-radio-group>
            <EntityField v-if="kind === 'stream'" key="stream" v-model="recordId" type="product-stream" :label="t('autofill.sources.kind.stream')" :error-messages="problem ? [problem] : []" />
            <template v-else>
              <EntityField v-if="kind === 'category'" key="category" v-model="recordId" type="category" :label="t('autofill.sources.kind.category')" :hint="t('autofill.sources.subcategories')" :error-messages="problem ? [problem] : []" class="mb-3" />
              <v-select v-model="sortingId" :items="sortingItems(null)" :label="t('autofill.sources.sorting')" :error-messages="problem && kind === 'own' ? [problem] : []" />
            </template>
          </form>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="outlined" @click="open = false">{{ t('emotions.cancel') }}</v-btn>
          <v-btn color="primary" variant="flat" type="submit" :form="`${id}-form`">{{ t('autofill.sources.submit') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.autofill-source {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}
.autofill-source > div:first-child {
  flex: 1 1 180px;
  min-width: 0;
  overflow-wrap: anywhere;
}
.autofill-source > .v-input {
  flex: 1 1 220px;
}
</style>
