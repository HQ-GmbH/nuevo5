<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Properties of an article (C3c7), as the tab "Eigenschaften" of the Ext JS article module: property group, values
// per property (existing or new), values in the order the shop shows them. New values are created on saving.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
  addPropertyValue, foreignValues, propertiesBody, propertyState, type ArticleProperties, type PropertyEdit, type PropertyGroup, type PropertyValueEdit,
} from '../articleTabs';
import { reportDirtyPart } from '../../../composables/useDirtyParts';
import { useSessionStore } from '../../../stores/session';
import { useTabSave } from './useTabSave';

const props = defineProps<{ articleId: number; changed: string | null }>();
const emit = defineEmits<{ saved: [changed: string | null]; reload: [] }>();
const { t } = useI18n();
const session = useSessionStore();

const groups = ref<PropertyGroup[]>([]);
const stored = ref<ArticleProperties | null>(null);
const groupId = ref<number | null>(null);
const state = ref<PropertyEdit>({});
const loadError = ref<string | null>(null);
// suggestions per property id
const suggestions = ref<Record<number, PropertyValueEdit[]>>({});
const searches = ref<Record<number, string>>({});

const group = computed(() => groups.value.find((item) => item.id === groupId.value) ?? null);
const canSave = computed(() => stored.value?.canSave ?? false);
const body = computed(() => propertiesBody(groupId.value, state.value, group.value));
const storedBody = computed(() => (stored.value ? propertiesBody(stored.value.groupId, propertyState(stored.value), groups.value.find((item) => item.id === stored.value?.groupId) ?? null) : null));
const dirty = computed(() => storedBody.value !== null && JSON.stringify(body.value) !== JSON.stringify(storedBody.value));
reportDirtyPart(() => dirty.value);
const foreign = computed(() => foreignValues(state.value, group.value));

const { saving, conflict, message, save, fieldError, problemText } = useTabSave<ArticleProperties>(
  () => `/articles/${props.articleId}/properties`,
  () => props.changed,
  apply,
  (changed) => emit('saved', changed),
);

function apply(data: ArticleProperties): void {
  stored.value = data;
  groupId.value = data.groupId;
  state.value = propertyState(data);
}

async function load(): Promise<void> {
  loadError.value = null;
  try {
    const [groupList, data] = await Promise.all([
      session.api().get<{ groups: PropertyGroup[] }>('/articles/property-groups'),
      session.api().get<ArticleProperties>(`/articles/${props.articleId}/properties`),
    ]);
    groups.value = groupList.groups;
    apply(data);
  } catch (error) {
    loadError.value = problemText(error);
  }
}

async function suggest(optionId: number, query: string): Promise<void> {
  searches.value[optionId] = query;
  const params = new URLSearchParams({ optionId: String(optionId), limit: '50' });
  if (groupId.value !== null) params.set('groupId', String(groupId.value));
  if (query.trim() !== '') params.set('q', query.trim());
  try {
    const result = await session.api().get<{ data: { id: number; value: string }[] }>(`/articles/property-values?${params}`);
    suggestions.value[optionId] = result.data.map((item) => ({ id: item.id, value: item.value }));
  } catch {
    suggestions.value[optionId] = [];
  }
}

/** v-combobox gives strings for typed values and objects for chosen ones. */
function setValues(optionId: number, chosen: (PropertyValueEdit | string)[]): void {
  let values: PropertyValueEdit[] = [];
  for (const item of chosen) {
    const value = typeof item === 'string' ? (suggestions.value[optionId] ?? []).find((s) => s.value.toLowerCase() === item.trim().toLowerCase()) ?? { id: null, value: item } : item;
    values = addPropertyValue(values, value);
  }
  state.value = { ...state.value, [optionId]: values };
}

function valueIndex(optionId: number): number {
  return body.value.values.findIndex((value) => value.optionId === optionId);
}

function reset(): void {
  if (stored.value) {
    apply(stored.value);
  }
  message.value = null;
}

onMounted(load);
</script>

<template>
  <v-card class="mb-4">
    <v-card-title tag="h2">{{ t('articleTabs.properties.title') }}</v-card-title>
    <v-card-text>
      <p class="text-body-2 mb-3">
        {{ t('articleTabs.properties.intro') }}
        <router-link v-if="session.can('property', 'read')" :to="{ name: 'property-sets' }">{{ t('articleTabs.properties.manage') }}</router-link>
      </p>
      <v-alert v-if="loadError" type="warning" variant="tonal" density="compact">{{ t('articleTabs.common.loadFailed') }} {{ loadError }}</v-alert>
      <template v-else-if="stored">
        <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" role="status">{{ message.text }}</v-alert>
        <v-alert v-if="conflict" type="warning" variant="tonal" density="compact" class="mb-3">
          {{ t('articleTabs.common.conflict') }}
          <div class="mt-2 d-flex ga-2">
            <v-btn size="small" variant="tonal" @click="emit('reload')">{{ t('articleTabs.common.reload') }}</v-btn>
            <v-btn size="small" variant="tonal" @click="save(body, true)">{{ t('articleTabs.common.overwrite') }}</v-btn>
          </div>
        </v-alert>
        <p v-if="groups.length === 0" class="text-body-2">{{ t('articleTabs.properties.noGroups') }}</p>
        <v-form v-else :readonly="!canSave" @submit.prevent>
          <v-select
            v-model="groupId"
            :items="[{ id: null, name: t('articleTabs.properties.noGroup') }, ...groups]"
            item-title="name"
            item-value="id"
            :label="t('articleTabs.properties.group')"
            :hint="t('articleTabs.properties.groupHint')"
            persistent-hint
            :error-messages="fieldError('groupId', 'properties')"
          />
          <v-alert v-if="foreign > 0" type="info" variant="tonal" density="compact" class="mt-3">{{ t('articleTabs.properties.foreign', { count: foreign }) }}</v-alert>
          <p v-if="group && group.options.length === 0" class="text-body-2 mt-3">{{ t('articleTabs.properties.noOptions') }}</p>
          <div v-if="group" class="mt-4">
            <v-combobox
              v-for="option in group.options"
              :key="option.id"
              :model-value="state[option.id] ?? []"
              :items="suggestions[option.id] ?? []"
              item-title="value"
              :item-value="(item: PropertyValueEdit) => item.id ?? `new:${item.value}`"
              return-object
              multiple
              chips
              closable-chips
              :label="t('articleTabs.properties.values', { option: option.name })"
              :hint="t('articleTabs.properties.valuesHint') + (option.filterable ? '' : ` (${t('articleTabs.properties.notFilterable')})`)"
              persistent-hint
              :search="searches[option.id] ?? ''"
              :error-messages="valueIndex(option.id) >= 0 ? [...fieldError(`values.${valueIndex(option.id)}.id`, 'properties'), ...fieldError(`values.${valueIndex(option.id)}.value`, 'properties')] : []"
              class="mb-3"
              @update:search="(query: string) => suggest(option.id, query ?? '')"
              @update:model-value="(chosen: (PropertyValueEdit | string)[]) => setValues(option.id, chosen)"
              @focus="suggestions[option.id] === undefined && suggest(option.id, '')"
            >
              <template #chip="{ props: chipProps, item }">
                <v-chip v-bind="chipProps" :text="item.id === null ? `${item.value} (${t('articleTabs.properties.newValue')})` : item.value" />
              </template>
            </v-combobox>
            <p v-if="group.options.length > 0" class="text-caption">{{ t('articleTabs.properties.newValueHint') }}</p>
          </div>
        </v-form>
        <div v-if="canSave" class="d-flex ga-2 mt-3 align-center">
          <v-btn color="primary" :loading="saving" :disabled="!dirty" @click="save(body)">{{ t('articleTabs.common.save') }}</v-btn>
          <v-btn variant="text" :disabled="!dirty || saving" @click="reset">{{ t('articleTabs.common.reset') }}</v-btn>
          <span v-if="dirty" class="text-caption">{{ t('articleTabs.common.unsaved') }}</span>
        </div>
        <p v-else class="text-caption mt-2">{{ t('articleTabs.common.readOnly') }}</p>
      </template>
      <v-progress-linear v-else indeterminate :aria-label="t('articleTabs.properties.title')" />
    </v-card-text>
  </v-card>
</template>
