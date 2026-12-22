<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Filter builder of the article overview with filter templates (C3c12), in place of the query language and the saved
// filters of the Ext JS module. "Apply" hands the conditions to the list (query parameter "conditions").
import { mdiContentSave, mdiDelete, mdiPencil } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../../api/client';
import type { ArticleFilterOptions, CategoryOption } from '../../../api/types/articles';
import { categoryLabel } from '../articles';
import type { FilterFieldsResponse, FilterTemplate } from '../articleMassEdit';
import { countConditions, emptyGroup, fromApi, toApi, type ApiGroup, type BuilderGroup, type FilterFieldDescription } from '../../../filterBuilder';
import { useSessionStore } from '../../../stores/session';
import FilterBuilder, { type FilterOptionItem } from '../../../components/FilterBuilder.vue';

const props = defineProps<{ options: ArticleFilterOptions }>();
const emit = defineEmits<{ apply: [conditions: ApiGroup | null] }>();
const { t, te } = useI18n();
const session = useSessionStore();

const definition = ref<FilterFieldsResponse | null>(null);
const group = ref<BuilderGroup>(emptyGroup());
const templates = ref<FilterTemplate[]>([]);
const chosenTemplate = ref<number | null>(null);
const categoryNames = ref<Record<string, string>>({});
const error = ref<string | null>(null);
const message = ref<string | null>(null);
const busy = ref(false);
const appliedCount = ref(0);

const fields = computed(() => definition.value?.fields ?? []);
const count = computed(() => countConditions(group.value));
const canAdd = computed(() => count.value < (definition.value?.maxConditions ?? 40));
const template = computed(() => templates.value.find((item) => item.id === chosenTemplate.value) ?? null);

onMounted(async () => {
  try {
    definition.value = await session.api().get<FilterFieldsResponse>('/articles/filter-fields');
    await loadTemplates();
  } catch {
    error.value = t('massEdit.filter.loadFailed');
  }
});

async function loadTemplates(): Promise<void> {
  const result = await session.api().get<{ items: FilterTemplate[]; categoryNames: Record<string, string> }>('/articles/filter-templates');
  templates.value = result.items;
  categoryNames.value = { ...categoryNames.value, ...result.categoryNames };
}

function fieldLabel(field: FilterFieldDescription): string {
  if (field.label !== undefined) {
    return field.label;
  }
  return te(`massEdit.fields.${field.name}`) ? t(`massEdit.fields.${field.name}`) : field.name;
}
function groupLabel(name: string): string {
  return te(`massEdit.groups.${name}`) ? t(`massEdit.groups.${name}`) : name;
}
function isSearchable(field: FilterFieldDescription): boolean {
  return field.optionSource === 'categories';
}
function optionItems(field: FilterFieldDescription): FilterOptionItem[] {
  switch (field.optionSource) {
    case 'suppliers':
      return props.options.suppliers.map((item) => ({ value: item.id, title: item.name }));
    case 'taxes':
      return props.options.taxes.map((item) => ({ value: item.id, title: item.name }));
    case 'categories':
      return Object.entries(categoryNames.value).map(([id, name]) => ({ value: Number(id), title: name }));
    default:
      return [];
  }
}
async function searchOptions(field: FilterFieldDescription, text: string): Promise<void> {
  if (field.optionSource !== 'categories') {
    return;
  }
  try {
    const result = await session.api().get<{ items: CategoryOption[] }>(`/articles/category-options?q=${encodeURIComponent(text.slice(0, 100))}`);
    const names = { ...categoryNames.value };
    for (const item of result.items) {
      names[String(item.id)] = categoryLabel(item);
    }
    categoryNames.value = names;
  } catch {
    // the field shows no new choices
  }
}

function apply(): void {
  const conditions = toApi(group.value, fields.value);
  appliedCount.value = conditions === null ? 0 : countConditions(conditions);
  emit('apply', conditions);
}
function reset(): void {
  group.value = emptyGroup();
  chosenTemplate.value = null;
  apply();
}
function load(id: number | null): void {
  chosenTemplate.value = id;
  const found = templates.value.find((item) => item.id === id);
  if (found !== undefined) {
    group.value = fromApi(found.conditions, fields.value);
    apply();
  }
}

// Saving, renaming, deleting templates
const dialog = ref<'save' | 'rename' | 'delete' | null>(null);
const name = ref('');
const isPublic = ref(false);
function openDialog(kind: 'save' | 'rename' | 'delete'): void {
  name.value = kind === 'rename' ? (template.value?.name ?? '') : '';
  isPublic.value = kind === 'rename' ? (template.value?.public ?? false) : false;
  message.value = null;
  dialog.value = kind;
}
async function submit(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    if (dialog.value === 'save') {
      const conditions = toApi(group.value, fields.value);
      const created = await session.api().post<FilterTemplate>('/articles/filter-templates', { name: name.value, conditions: conditions ?? { match: 'all', conditions: [] }, public: isPublic.value });
      await loadTemplates();
      chosenTemplate.value = created.id;
      message.value = t('massEdit.filter.saved');
    } else if (dialog.value === 'rename' && template.value !== null) {
      const body: Record<string, unknown> = { name: name.value, conditions: toApi(group.value, fields.value) ?? { match: 'all', conditions: [] } };
      if (template.value.own || definition.value?.canEdit) {
        body.public = isPublic.value;
      }
      await session.api().put(`/articles/filter-templates/${template.value.id}`, body);
      await loadTemplates();
      message.value = t('massEdit.filter.saved');
    } else if (dialog.value === 'delete' && template.value !== null) {
      await session.api().delete(`/articles/filter-templates/${template.value.id}`);
      chosenTemplate.value = null;
      await loadTemplates();
      message.value = t('massEdit.filter.deleted');
    }
    dialog.value = null;
  } catch (e) {
    error.value = templateError(e);
  } finally {
    busy.value = false;
  }
}
function templateError(e: unknown): string {
  if (e instanceof ApiError) {
    if (e.problem.status === 403) {
      return t('massEdit.filter.forbidden');
    }
    if (e.problem.status === 422) {
      const codes = (e.problem.errors ?? []).map((item) => `${item.field}:${item.code}`);
      if (codes.some((code) => code.startsWith('conditions'))) {
        return t('massEdit.filter.noConditions');
      }
      if (codes.includes('public:user_required')) {
        return t('massEdit.filter.userRequired');
      }
      return t('massEdit.filter.nameInvalid');
    }
    if (e.problem.status === 409) {
      return t('massEdit.filter.tooMany');
    }
  }
  return t('massEdit.filter.saveFailed');
}
defineExpose({ reset });
</script>

<template>
  <v-card variant="outlined" class="pa-4 mb-4">
    <h2 class="mb-2">{{ t('massEdit.filter.title') }}</h2>
    <p class="text-body-2 mb-4">{{ t('massEdit.filter.intro') }}</p>
    <v-alert v-if="error" type="warning" variant="tonal" class="mb-2" role="alert" closable @click:close="error = null">{{ error }}</v-alert>
    <v-alert v-if="message" type="success" variant="tonal" class="mb-2" role="status" closable @click:close="message = null">{{ message }}</v-alert>

    <div class="d-flex flex-wrap align-center ga-2 mb-4">
      <v-select
        :model-value="chosenTemplate"
        :items="templates"
        item-title="name"
        item-value="id"
        :label="t('massEdit.filter.template')"
        :no-data-text="t('massEdit.filter.noTemplates')"
        density="compact"
        hide-details
        clearable
        class="template"
        @update:model-value="load($event)"
      >
        <template #item="{ props: itemProps, item }">
          <v-list-item v-bind="itemProps" :subtitle="item.public ? t('massEdit.filter.public') : t('massEdit.filter.private')" />
        </template>
      </v-select>
      <v-btn v-if="definition?.canCreate" :prepend-icon="mdiContentSave" variant="text" :disabled="count === 0" @click="openDialog('save')">{{ t('massEdit.filter.saveAs') }}</v-btn>
      <v-btn v-if="template && definition?.canEdit" :prepend-icon="mdiPencil" variant="text" @click="openDialog('rename')">{{ t('massEdit.filter.update') }}</v-btn>
      <v-btn v-if="template && definition?.canDelete" :prepend-icon="mdiDelete" variant="text" color="error" @click="openDialog('delete')">{{ t('massEdit.filter.delete') }}</v-btn>
    </div>

    <FilterBuilder
      v-model:group="group"
      :fields="fields"
      :field-label="fieldLabel"
      :group-label="groupLabel"
      :option-items="optionItems"
      :search-options="searchOptions"
      :is-searchable="isSearchable"
      :max-depth="Math.max(1, (definition?.maxDepth ?? 3) - 1)"
      :can-add="canAdd"
    />
    <p v-if="!canAdd" class="text-caption">{{ t('massEdit.filter.limit', { count: definition?.maxConditions ?? 40 }) }}</p>

    <div class="d-flex flex-wrap ga-2 mt-2">
      <v-btn color="primary" variant="tonal" @click="apply">{{ t('massEdit.filter.apply') }}</v-btn>
      <v-btn variant="text" @click="reset">{{ t('massEdit.filter.reset') }}</v-btn>
      <span class="text-body-2 align-self-center" role="status">{{ appliedCount > 0 ? t('massEdit.filter.applied', appliedCount) : '' }}</span>
    </div>

    <v-dialog :model-value="dialog !== null" max-width="520" @update:model-value="dialog = $event ? dialog : null">
      <v-card>
        <v-card-title tag="h2">{{ dialog === 'delete' ? t('massEdit.filter.deleteTitle') : dialog === 'rename' ? t('massEdit.filter.update') : t('massEdit.filter.saveAs') }}</v-card-title>
        <v-card-text>
          <p v-if="dialog === 'delete'">{{ t('massEdit.filter.deleteText', { name: template?.name ?? '' }) }}</p>
          <template v-else>
            <p v-if="dialog === 'rename'" class="mb-2">{{ t('massEdit.filter.updateText') }}</p>
            <v-text-field v-model="name" :label="t('massEdit.filter.name')" maxlength="100" counter autofocus />
            <v-checkbox v-if="definition?.canEdit" v-model="isPublic" :label="t('massEdit.filter.publicLabel')" hide-details />
          </template>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="busy" @click="dialog = null">{{ t('massEdit.cancel') }}</v-btn>
          <v-btn :color="dialog === 'delete' ? 'error' : 'primary'" :loading="busy" :disabled="dialog !== 'delete' && name.trim() === ''" @click="submit">
            {{ dialog === 'delete' ? t('massEdit.filter.delete') : t('massEdit.save') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-card>
</template>

<style scoped>
.template {
  min-width: 240px;
  max-width: 360px;
}
</style>
