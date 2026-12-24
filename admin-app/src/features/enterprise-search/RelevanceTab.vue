<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Relevance of the fields of the product index: list (C2b) and a dialog to create or change an entry. The fields
// come from the product mapping (options.searchFields); without Elasticsearch the field is typed by hand.
import { mdiDelete } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import ResourceList from '../../components/ResourceList.vue';
import { formatScore, problemKey, SEARCH_API, type QueryType, type RelevanceEntry, type RelevanceInput, type SearchOptions } from './enterpriseSearch';
import { errorsByField } from '../../forms';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{ options: SearchOptions }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();

const list = ref<{ reload: () => Promise<void> } | null>(null);
const editing = ref<{ id: number | null; input: RelevanceInput; boost: string } | null>(null);
const errors = ref<Record<string, string>>({});
const toDelete = ref<RelevanceEntry | null>(null);
const busy = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);

const columns = computed(() => [
  { key: 'name', title: t('hqSearch.relevance.name') },
  { key: 'field', title: t('hqSearch.relevance.field') },
  { key: 'queryType', title: t('hqSearch.relevance.queryType') },
  { key: 'boost', title: t('hqSearch.relevance.boost'), align: 'end' as const },
  { key: 'active', title: t('hqSearch.relevance.active') },
  { key: 'id', title: t('list.actions'), align: 'end' as const, exportColumns: [] },
]);
const booleanFilters = computed(() => [{ key: 'active', title: t('hqSearch.relevance.active') }]);
const queryTypeItems = computed(() => props.options.queryTypes.map((type) => ({ title: t(`hqSearch.relevance.queryTypes.${type}`), value: type })));
const canEdit = computed(() => (editing.value?.id === null ? props.options.privileges.create : props.options.privileges.update));

function entry(row: Record<string, unknown>): RelevanceEntry {
  return row as unknown as RelevanceEntry;
}

function errorText(field: string): string[] {
  const code = errors.value[field];
  return code ? [te(`hqSearch.fieldError.${code}`) ? t(`hqSearch.fieldError.${code}`) : t('hqSearch.fieldError.type')] : [];
}

function create(): void {
  errors.value = {};
  editing.value = { id: null, input: { name: '', boost: 1, field: '', queryType: 'fuzzy', shopId: 1, active: true }, boost: '1' };
}

function edit(row: Record<string, unknown>): void {
  const item = entry(row);
  errors.value = {};
  editing.value = {
    id: item.id,
    input: { name: item.name, boost: item.boost, field: item.field, queryType: item.queryType, shopId: item.shopId, active: item.active },
    boost: String(item.boost),
  };
}

async function save(): Promise<void> {
  const current = editing.value;
  if (!current) {
    return;
  }
  busy.value = true;
  errors.value = {};
  const boost = Number(current.boost.replace(',', '.'));
  // The server checks the number; text that is not a number is sent as text and answered with "type"
  const body = { ...current.input, boost: current.boost.trim() !== '' && Number.isFinite(boost) ? boost : current.boost };
  try {
    if (current.id === null) {
      await session.api().post<RelevanceEntry>(`${SEARCH_API}/relevance`, body);
    } else {
      await session.api().put<RelevanceEntry>(`${SEARCH_API}/relevance/${current.id}`, body);
    }
    editing.value = null;
    message.value = { type: 'success', text: t('hqSearch.saved') };
    await list.value?.reload();
  } catch (e) {
    if (e instanceof ApiError && e.problem.status === 422) {
      errors.value = errorsByField(e.problem.errors);
    } else {
      editing.value = null;
      message.value = { type: 'error', text: t(`hqSearch.error.${problemKey(e)}`) };
    }
  } finally {
    busy.value = false;
  }
}

async function remove(): Promise<void> {
  const item = toDelete.value;
  if (!item) {
    return;
  }
  busy.value = true;
  try {
    await session.api().delete(`${SEARCH_API}/relevance/${item.id}`);
    message.value = { type: 'success', text: t('hqSearch.deleted', { name: item.name }) };
    await list.value?.reload();
  } catch (e) {
    message.value = { type: 'error', text: t(`hqSearch.error.${problemKey(e)}`) };
  } finally {
    busy.value = false;
    toDelete.value = null;
  }
}

function queryTypeLabel(type: QueryType): string {
  return te(`hqSearch.relevance.queryTypes.${type}`) ? t(`hqSearch.relevance.queryTypes.${type}`) : type;
}
</script>

<template>
  <div>
    <p class="mb-2">{{ t('hqSearch.relevance.intro') }} {{ t('hqSearch.reindexNote') }}</p>
    <div class="d-flex flex-wrap align-center ga-4 mb-2">
      <v-spacer />
      <v-btn v-if="options.privileges.create" color="primary" variant="tonal" @click="create">{{ t('hqSearch.relevance.create') }}</v-btn>
    </div>
    <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-2" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>

    <ResourceList ref="list" :resource="`${SEARCH_API}/relevance`" item-key="id" :columns="columns" :boolean-filters="booleanFilters" @select="edit">
      <template #item.queryType="{ item }">{{ queryTypeLabel(entry(item).queryType) }}</template>
      <template #item.boost="{ item }">{{ formatScore(entry(item).boost, locale) }}</template>
      <template #item.active="{ item }">{{ entry(item).active ? t('hqSearch.yes') : t('hqSearch.no') }}</template>
      <template #item.id="{ item }">
        <v-btn
          v-if="options.privileges.delete"
          :icon="mdiDelete"
          variant="text"
          size="small"
          :aria-label="`${t('hqSearch.delete')}: ${entry(item).name}`"
          @click.stop="toDelete = entry(item)"
        />
      </template>
    </ResourceList>

    <v-dialog :model-value="editing !== null" max-width="560" @update:model-value="editing = null">
      <v-card v-if="editing">
        <v-card-title tag="h2">{{ editing.id === null ? t('hqSearch.relevance.newTitle') : t('hqSearch.relevance.editTitle') }}</v-card-title>
        <v-card-text>
          <v-text-field v-model="editing.input.name" :label="`${t('hqSearch.relevance.name')} *`" maxlength="255" :readonly="!canEdit" :error-messages="errorText('name')" />
          <v-combobox
            v-if="options.searchFields !== null"
            v-model="editing.input.field"
            :items="options.searchFields"
            :label="`${t('hqSearch.relevance.field')} *`"
            :readonly="!canEdit"
            :error-messages="errorText('field')"
          />
          <template v-else>
            <v-alert type="info" variant="tonal" density="compact" class="mb-2">{{ t('hqSearch.relevance.fieldsUnknown') }}</v-alert>
            <v-text-field v-model="editing.input.field" :label="`${t('hqSearch.relevance.field')} *`" maxlength="255" :readonly="!canEdit" :error-messages="errorText('field')" />
          </template>
          <v-select v-model="editing.input.queryType" :items="queryTypeItems" :label="`${t('hqSearch.relevance.queryType')} *`" :readonly="!canEdit" :error-messages="errorText('queryType')" />
          <v-text-field v-model="editing.boost" :label="`${t('hqSearch.relevance.boost')} *`" inputmode="decimal" :readonly="!canEdit" :error-messages="errorText('boost')" />
          <v-checkbox v-model="editing.input.active" :label="t('hqSearch.relevance.active')" :readonly="!canEdit" hide-details />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="busy" @click="editing = null">{{ t('hqSearch.cancel') }}</v-btn>
          <v-btn v-if="canEdit" color="primary" :loading="busy" @click="save">{{ t('hqSearch.save') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog :model-value="toDelete !== null" max-width="480" @update:model-value="toDelete = null">
      <v-card>
        <v-card-title tag="h2">{{ t('hqSearch.relevance.deleteTitle') }}</v-card-title>
        <v-card-text>{{ t('hqSearch.relevance.deleteText', { name: toDelete?.name ?? '' }) }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="busy" @click="toDelete = null">{{ t('hqSearch.cancel') }}</v-btn>
          <v-btn color="error" :loading="busy" @click="remove">{{ t('hqSearch.delete') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>
