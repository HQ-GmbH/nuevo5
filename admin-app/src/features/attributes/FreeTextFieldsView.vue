<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Free text fields of one area: own fields, fields every shop has, and the locked fields of plugins and of the shop.
import { mdiPlus } from '@mdi/js';
import { computed, onMounted, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { FreeTextField, FreeTextList } from '../../api/types/attributes';
import PageHeader from '../../components/PageHeader.vue';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { isVisible, matches, type Section, sectionOf } from './fields';
import { useFreeTextLabels } from './useFreeTextLabels';

const props = defineProps<{ table: string }>();
const { t, te } = useI18n();
const session = useSessionStore();
const { tableLabel, tableLabels } = useFreeTextLabels();

const list = shallowRef<FreeTextList | null>(null);
const failed = ref(false);
const search = ref('');
const showUnused = ref(false);
const repairing = ref(false);
const repaired = ref<{ type: 'success' | 'error'; text: string } | null>(null);

const canUpdate = computed(() => session.can('attributes', 'update'));
const title = computed(() => tableLabel(props.table, list.value?.label));

const SECTIONS: readonly Section[] = ['own', 'prepared', 'locked'];
const sections = computed(() => SECTIONS.map((name) => {
  const all = (list.value?.fields ?? []).filter((field) => sectionOf(field) === name);
  const found = all.filter((field) => matches([field.label, field.name, t(`freeTextFields.type.${field.type}`)], search.value));
  // Shops have up to 20 prepared fields, most of them unused
  const unused = name === 'own' || search.value !== '' ? [] : found.filter((field) => !isVisible(field) && field.label === '');

  return { name, all, unused: unused.length, fields: showUnused.value ? found : found.filter((field) => !unused.includes(field)) };
}).filter((section) => section.name === 'own' || section.all.length > 0));
const nothing = computed(() => search.value !== '' && sections.value.every((section) => section.fields.length === 0));

function extras(field: FreeTextField): string {
  return [field.translatable ? t('freeTextFields.list.translatable') : '', field.readOnly ? t('freeTextFields.list.readOnly') : ''].filter((text) => text !== '').join(', ');
}

async function load(): Promise<void> {
  const table = props.table;
  failed.value = false;
  list.value = null;
  try {
    const answer = await session.api().get<FreeTextList>(`/attribute-tables/${table}/fields`);
    if (table === props.table) {
      list.value = answer;
    }
  } catch {
    failed.value = true;
  }
}

async function repair(): Promise<void> {
  repairing.value = true;
  repaired.value = null;
  try {
    const { modelsGenerated } = await session.api().post<{ modelsGenerated: boolean }>('/attribute-models/generate');
    repaired.value = modelsGenerated
      ? { type: 'success', text: t('freeTextFields.repair.done') }
      : { type: 'error', text: t('freeTextFields.repair.failed') };
  } catch (error) {
    const problem = error instanceof ApiError ? error.problem : null;
    const key = `freeTextFields.problem.${problem?.code ?? ''}`;
    repaired.value = { type: 'error', text: t(problem === null ? 'save.failed' : te(key) ? key : problemKey(problem)) };
  } finally {
    repairing.value = false;
  }
}

onMounted(load);
watch(() => props.table, load);
</script>

<template>
  <p class="mb-2"><router-link :to="{ name: 'free-text-tables' }">{{ t('freeTextFields.list.back') }}</router-link></p>
  <PageHeader :title="t('freeTextFields.list.title', { table: title })" preview>
    <template #actions>
      <v-btn v-if="canUpdate && list" color="primary" :prepend-icon="mdiPlus" :to="{ name: 'free-text-field-new', params: { table } }">{{ t('freeTextFields.list.new') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="failed" type="warning" variant="tonal" role="alert">{{ t('freeTextFields.loadFailed') }} <v-btn size="small" variant="text" @click="load">{{ t('freeTextFields.retry') }}</v-btn></v-alert>
  <v-progress-linear v-else-if="!list" indeterminate :aria-label="t('freeTextFields.loading')" />
  <template v-else>
    <v-alert v-if="!canUpdate" type="info" variant="tonal" density="compact" class="mb-3">{{ t('freeTextFields.readOnlyRight') }}</v-alert>
    <v-alert v-if="list.sharedWith.length > 0" type="info" variant="tonal" density="compact" class="mb-3">{{ t('freeTextFields.list.shared', { tables: tableLabels(list.sharedWith) }) }}</v-alert>
    <v-text-field v-model="search" type="search" :label="t('freeTextFields.list.search')" clearable hide-details class="search mb-4" @click:clear="search = ''" />
    <p v-if="nothing" role="status">{{ t('freeTextFields.list.nothing') }}</p>

    <template v-for="section in sections" :key="section.name">
      <v-card v-if="section.fields.length > 0 || search === ''" class="mb-4">
        <v-card-title tag="h2" class="text-h6 text-wrap">{{ t(`freeTextFields.list.${section.name}`) }}</v-card-title>
        <v-card-text>
          <p class="text-body-2 text-medium-emphasis">{{ t(`freeTextFields.list.${section.name}Text`) }}</p>
          <p v-if="section.name === 'own' && section.all.length === 0" class="mb-0">
            {{ t('freeTextFields.list.ownEmpty') }}
            <router-link v-if="canUpdate" :to="{ name: 'free-text-field-new', params: { table } }">{{ t('freeTextFields.create') }}</router-link>
          </p>
          <v-table v-if="section.fields.length > 0" density="comfortable">
            <caption class="d-sr-only">{{ t(`freeTextFields.list.${section.name}`) }}</caption>
            <thead>
              <tr>
                <th scope="col">{{ t('freeTextFields.list.label') }}</th>
                <th scope="col">{{ t('freeTextFields.list.name') }}</th>
                <th scope="col">{{ t('freeTextFields.list.type') }}</th>
                <th scope="col">{{ t('freeTextFields.list.visible') }}</th>
                <th scope="col">{{ t('freeTextFields.list.extras') }}</th>
                <th scope="col" class="text-right">{{ t('freeTextFields.list.position') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="field in section.fields" :key="field.name">
                <th scope="row"><router-link :to="{ name: 'free-text-field', params: { table, name: field.name } }">{{ field.label !== '' ? field.label : t('freeTextFields.list.noLabel') }}</router-link></th>
                <td><code>{{ field.name }}</code></td>
                <td>{{ t(`freeTextFields.type.${field.type}`) }}</td>
                <td>{{ isVisible(field) ? t('freeTextFields.yes') : t('freeTextFields.list.hidden') }}</td>
                <td>{{ extras(field) }}</td>
                <td class="text-right">{{ field.configured ? field.position : '' }}</td>
              </tr>
            </tbody>
          </v-table>
          <v-btn v-if="section.unused > 0" variant="text" size="small" class="mt-2" :aria-expanded="showUnused ? 'true' : 'false'" @click="showUnused = !showUnused">
            {{ showUnused ? t('freeTextFields.list.hideUnused') : t('freeTextFields.list.showUnused', { n: section.unused }) }}
          </v-btn>
        </v-card-text>
      </v-card>
    </template>

    <div v-if="canUpdate" class="repair">
      <v-btn variant="text" size="small" :loading="repairing" @click="repair">{{ t('freeTextFields.repair.button') }}</v-btn>
      <span class="text-body-2 text-medium-emphasis">{{ t('freeTextFields.repair.text') }}</span>
    </div>
    <v-alert v-if="repaired" :type="repaired.type" variant="tonal" density="compact" class="mt-3" :role="repaired.type === 'success' ? 'status' : 'alert'">{{ repaired.text }}</v-alert>
  </template>
</template>

<style scoped>
.search {
  max-width: 420px;
}
.repair {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
}
</style>
