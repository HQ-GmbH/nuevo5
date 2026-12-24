<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One sorting: its name, where it can be chosen, its criteria in their order and a preview.
import { mdiArrowLeft, mdiClose, mdiDelete } from '@mdi/js';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { Sorting, SortingCriterion, SortingFormOptions } from '../../api/types/search-settings';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import SortableList from '../../components/SortableList.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useDelete } from '../../composables/useDelete';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import SortingPreview from './components/SortingPreview.vue';
import { criterionKey, ownErrorKey, sortingBody, type SortingEdit, sortingState } from './searchSettings';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();

type Entry = SortingCriterion & { entryKey: string };

const options = ref<SortingFormOptions | null>(null);
const sorting = ref<Sorting | null>(null);
const edit = ref<SortingEdit>(sortingState(null));
const original = ref<SortingEdit>(sortingState(null));
const loading = ref(false);
const loadError = ref<string | null>(null);

const creating = computed(() => props.id === undefined && sorting.value === null);
const readonly = computed(() => !session.can('config', creating.value ? 'create' : 'update'));
const dirty = computed(() => Object.keys(sortingBody(original.value, edit.value, false)).length > 0);

const entries = computed<Entry[]>({
  get: () => edit.value.criteria.map((criterion) => ({ ...criterion, entryKey: criterionKey(criterion) })),
  set: (list) => {
    edit.value.criteria = list.map(({ entryKey: _, ...criterion }) => criterion);
  },
});

/** What can still be added: each kind once, each free text field once. */
const addable = computed(() => {
  const used = new Set(edit.value.criteria.map(criterionKey));

  return [
    ...(options.value?.criteria ?? []).filter((item) => item.type !== 'attribute' && !used.has(criterionKey(item))).map((item) => ({ value: `${item.type}|`, title: t(`searchSettings.criterion.${item.type}`) })),
    ...(options.value?.attributeFields ?? []).filter((field) => !used.has(`attribute|${field.name}`)).map((field) => ({ value: `attribute|${field.name}`, title: t('searchSettings.attributeNamed', { field: field.label }) })),
  ];
});

function name(criterion: SortingCriterion): string {
  if (criterion.type === 'unknown') {
    return t('searchSettings.unknownCriterion', { class: criterion.key ?? '' });
  }
  if (criterion.type === 'attribute') {
    return t('searchSettings.attributeNamed', { field: options.value?.attributeFields.find((field) => field.name === criterion.field)?.label ?? criterion.field ?? '' });
  }

  return t(`searchSettings.criterion.${criterion.type}`);
}

function directions(criterion: SortingCriterion): Array<{ value: string; title: string }> {
  const allowed = options.value?.criteria.find((item) => item.type === criterion.type)?.directions ?? [];
  const known = ['price', 'name', 'number', 'popularity', 'releaseDate', 'stock', 'manufacturer', 'deliveryTime', 'searchRanking', 'manual'].includes(criterion.type);

  return allowed.map((direction) => ({ value: direction, title: known ? t(`searchSettings.directions.${criterion.type}${direction}`) : t(direction === 'ASC' ? 'searchSettings.ascending' : 'searchSettings.descending') }));
}

const picker = ref<string | null>(null);
async function add(value: string | null): Promise<void> {
  if (value === null) {
    return;
  }
  const [type = '', field = ''] = value.split('|');
  const direction = ['searchRanking', 'popularity', 'stock', 'releaseDate'].includes(type) ? 'DESC' : 'ASC';
  edit.value.criteria.push({ type, direction, ...(field !== '' ? { field } : {}) });
  picker.value = value;
  await nextTick();
  picker.value = null;
}

function apply(data: Sorting): void {
  sorting.value = data;
  edit.value = sortingState(data);
  original.value = sortingState(data);
}

const creator = useSave<Record<string, unknown>, Sorting>({ method: 'post', path: () => '/search-sortings', changed: () => null, done: apply });
const updater = useSave<Record<string, unknown>, Sorting>({ path: () => `/search-sortings/${sorting.value?.id}`, changed: () => sorting.value?.changed ?? null, done: apply });
const saver = computed(() => (creating.value ? creator : updater));

useUnsavedChanges(() => dirty.value && !creator.saving.value && !updater.saving.value);

function fieldErrors(field: string): string[] {
  const own = ownErrorKey(saver.value.errors.value.find((error) => error.field === field)?.code ?? '');

  return own ? [t(own)] : saver.value.fieldErrors(field);
}

async function save(force = false): Promise<void> {
  if (!creating.value) {
    await updater.save(sortingBody(original.value, edit.value, false), force);
    return;
  }
  if (await creator.save(sortingBody(original.value, edit.value, true))) {
    updater.message.value = { type: 'success', text: t('searchSettings.sortingCreated') };
    await nextTick();
    await router.replace({ name: 'search-sorting', params: { id: String(sorting.value?.id) } });
  }
}

let request = 0;
async function load(): Promise<void> {
  const current = ++request;
  loading.value = true;
  loadError.value = null;
  sorting.value = null;
  creator.clear();
  updater.clear();
  try {
    const [choices, data] = await Promise.all([
      options.value ?? session.api().get<SortingFormOptions>('/search-sortings/form-options'),
      props.id !== undefined ? session.api().get<Sorting>(`/search-sortings/${props.id}`) : null,
    ]);
    if (current !== request) {
      return;
    }
    options.value = choices;
    if (data) {
      apply(data);
    } else {
      edit.value = sortingState(null);
      original.value = sortingState(null);
    }
  } catch (error) {
    noteMissing(error);
    if (current === request) {
      const status = error instanceof ApiError ? error.status : 0;
      loadError.value = t(status === 404 ? 'searchSettings.sortingNotFound' : status === 403 ? 'searchSettings.forbidden' : 'searchSettings.loadFailed');
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

const { remove, busy: deleting, error: deleteError } = useDelete({
  type: 'sorting',
  path: (id) => `/search-sortings/${id}`,
  done: () => {
    // deleted: nothing left to save
    edit.value = original.value;
    void router.push({ name: 'search-sortings' });
  },
});

// After creating, the address changes to the sorting that is already shown
watch(() => props.id, (id) => {
  if (id === undefined || sorting.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });
</script>

<template>
  <PageHeader :title="sorting ? sorting.label : creating ? t('searchSettings.newSorting') : t('searchSettings.sortingsTitle')">
    <template #actions>
      <v-btn variant="text" :prepend-icon="mdiArrowLeft" :to="{ name: 'search-sortings' }">{{ t('searchSettings.allSortings') }}</v-btn>
      <TranslationButton v-if="sorting" type="sorting" :record-id="sorting.id" />
      <v-btn v-if="sorting && session.can('config', 'delete')" variant="text" color="error" :prepend-icon="mdiDelete" :loading="deleting" @click="remove(sorting.id, sorting.label)">{{ t('searchSettings.delete') }}</v-btn>
      <v-btn v-if="options && !readonly && (creating || sorting)" color="primary" variant="flat" :loading="saver.saving.value" :disabled="!creating && !dirty" @click="save()">{{ t(creating ? 'searchSettings.create' : 'searchSettings.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-progress-linear v-if="loading" indeterminate class="mb-3" />
  <v-alert v-if="loadError" type="warning" variant="tonal" role="alert">
    {{ loadError }}
    <v-btn size="small" variant="text" @click="load">{{ t('searchSettings.retry') }}</v-btn>
  </v-alert>
  <SaveMessages :message="saver.message.value" :conflict="saver.conflict.value" @reload="load" @force="save(true)" />
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>

  <template v-if="options && !loading && (creating || sorting)">
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-3">{{ t('searchSettings.readonly') }}</v-alert>
    <v-alert v-if="sorting && sorting.streamCount > 0" type="info" variant="tonal" density="compact" class="mb-3">{{ t('searchSettings.usedByStreams', { count: sorting.streamCount }, sorting.streamCount) }}</v-alert>
    <v-row>
      <v-col cols="12" lg="7">
        <v-card class="mb-4">
          <v-card-title tag="h2" class="ma-0">{{ t('searchSettings.general') }}</v-card-title>
          <v-card-text>
            <v-text-field v-model="edit.label" :label="t('searchSettings.label')" :hint="t(sorting?.defaultLabel ? 'searchSettings.defaultLabelHint' : 'searchSettings.sortingLabelHint')" persistent-hint maxlength="255" :readonly="readonly" :error-messages="fieldErrors('label')" class="mb-3" />
            <v-switch v-model="edit.active" :label="t('searchSettings.active')" :hint="t('searchSettings.sortingActiveHint')" persistent-hint color="primary" :readonly="readonly" :error-messages="fieldErrors('active')" class="mb-2" />
            <v-switch v-model="edit.displayInCategories" :label="t('searchSettings.showInCategories')" :hint="t('searchSettings.sortingInCategoriesHint')" persistent-hint color="primary" :readonly="readonly" :error-messages="fieldErrors('displayInCategories')" />
          </v-card-text>
        </v-card>
        <v-card>
          <v-card-title tag="h2" class="ma-0">{{ t('searchSettings.criteria') }}</v-card-title>
          <v-card-text>
            <p class="mt-0">{{ t('searchSettings.criteriaIntro') }}</p>
            <v-alert v-if="fieldErrors('criteria').length > 0" type="error" variant="tonal" density="compact" class="mb-2" role="alert">{{ t('searchSettings.criteriaRequired') }}</v-alert>
            <SortableList v-model:items="entries" item-key="entryKey" :item-label="name" :label="t('searchSettings.criteria')" :disabled="readonly">
              <template #item="{ item, index }">
                <div class="criterion">
                  <span class="criterion__name">{{ name(item) }}</span>
                  <span v-if="item.type === 'unknown'" class="text-body-medium text-medium-emphasis">{{ t('searchSettings.unknownCriterionText') }}</span>
                  <v-select
                    v-else
                    :model-value="item.direction"
                    :items="directions(item)"
                    :label="t('searchSettings.direction')"
                    :aria-label="t('searchSettings.directionOf', { name: name(item) })"
                    :readonly="readonly"
                    :error-messages="[...fieldErrors(`criteria.${index}.type`), ...fieldErrors(`criteria.${index}.field`), ...fieldErrors(`criteria.${index}.direction`)]"
                    density="compact"
                    :hint="item.type === 'deliveryTime' ? t('searchSettings.deliveryTimeHint') : undefined"
                    persistent-hint
                    hide-details="auto"
                    class="criterion__direction"
                    @update:model-value="edit.criteria[index]!.direction = $event"
                  />
                </div>
              </template>
              <template #actions="{ item, index }">
                <v-btn v-if="!readonly" :icon="mdiClose" size="x-small" variant="text" :aria-label="t('searchSettings.removeNamed', { name: name(item) })" :title="t('searchSettings.remove')" @click="edit.criteria.splice(index, 1)" />
              </template>
            </SortableList>
            <v-autocomplete v-if="!readonly" :model-value="picker" :items="addable" :label="t('searchSettings.addCriterion')" :hint="t('searchSettings.addCriterionHint')" persistent-hint class="mt-3" @update:model-value="add" />
          </v-card-text>
        </v-card>
      </v-col>
      <v-col cols="12" lg="5">
        <v-card>
          <v-card-title tag="h2" class="ma-0">{{ t('searchSettings.preview') }}</v-card-title>
          <v-card-text>
            <SortingPreview :sorting="sorting" :edit="edit" :original="original" :options="options" />
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>
  </template>
</template>

<style scoped>
.criterion {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
}
.criterion__name {
  flex: 1 1 160px;
}
.criterion__direction {
  flex: 1 1 200px;
}
</style>
