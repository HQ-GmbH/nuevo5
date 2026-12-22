<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Areas with free text fields, grouped, with a short explanation of how the fields are used.
import { computed, onMounted, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import type { FreeTextTable } from '../../api/types/attributes';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { GROUPS, matches } from './fields';
import { useFreeTextLabels } from './useFreeTextLabels';

const { t } = useI18n();
const session = useSessionStore();
const { tableLabel } = useFreeTextLabels();
const classic = computed(() => findMenuItemByController(session.menu, 'Attributes'));

const tables = shallowRef<FreeTextTable[]>([]);
const loading = ref(true);
const failed = ref(false);
const search = ref('');

const groups = computed(() => GROUPS
  .map((name) => ({
    name,
    tables: tables.value
      .map((table) => ({ ...table, title: tableLabel(table.name, table.label) }))
      .filter((table) => (GROUPS as readonly string[]).includes(table.group) ? table.group === name : name === 'other')
      .filter((table) => matches([table.title, table.name], search.value)),
  }))
  .filter((group) => group.tables.length > 0));

async function load(): Promise<void> {
  loading.value = true;
  failed.value = false;
  try {
    tables.value = (await session.api().get<{ tables: FreeTextTable[] }>('/attribute-tables')).tables;
  } catch {
    failed.value = true;
  } finally {
    loading.value = false;
  }
}

onMounted(load);
</script>

<template>
  <PageHeader :title="t('freeTextFields.title')" :subtitle="t('freeTextFields.subtitle')" preview :classic-to="classic ? { name: 'legacy', params: { id: String(classic.id) } } : null" />

  <v-alert v-if="failed" type="warning" variant="tonal" role="alert">{{ t('freeTextFields.loadFailed') }} <v-btn size="small" variant="text" @click="load">{{ t('freeTextFields.retry') }}</v-btn></v-alert>
  <v-progress-linear v-else-if="loading" indeterminate :aria-label="t('freeTextFields.loading')" />
  <template v-else>
    <section class="how mb-4" aria-labelledby="free-text-how">
      <h2 id="free-text-how" class="text-subtitle-1">{{ t('freeTextFields.overview.how') }}</h2>
      <ol class="ps-5 text-body-2">
        <li>{{ t('freeTextFields.overview.step1') }}</li>
        <li>{{ t('freeTextFields.overview.step2') }}</li>
        <li>{{ t('freeTextFields.overview.step3') }}</li>
      </ol>
    </section>

    <v-text-field v-model="search" type="search" :label="t('freeTextFields.overview.search')" clearable hide-details class="search mb-4" @click:clear="search = ''" />
    <p v-if="groups.length === 0" role="status">{{ t('freeTextFields.overview.nothing') }}</p>

    <div class="groups">
      <v-card v-for="group in groups" :key="group.name">
        <v-card-title tag="h2" class="text-h6 text-wrap">{{ t(`freeTextFields.group.${group.name}`) }}</v-card-title>
        <v-card-text>
          <ul class="areas">
            <li v-for="table in group.tables" :key="table.name">
              <router-link :to="{ name: 'free-text-fields', params: { table: table.name } }">{{ table.title }}</router-link>
              <span class="text-body-2 text-medium-emphasis">{{ t('freeTextFields.overview.own', table.ownFields) }}, {{ t('freeTextFields.overview.visible', table.visibleFields) }}</span>
            </li>
          </ul>
        </v-card-text>
      </v-card>
    </div>
  </template>
</template>

<style scoped>
.how {
  padding: 12px 16px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.search {
  max-width: 420px;
}
.groups {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(340px, 100%), 1fr));
  gap: 16px;
  align-items: start;
}
.areas {
  margin: 0;
  padding: 0;
  list-style: none;
}
.areas li {
  display: flex;
  flex-direction: column;
  padding: 6px 0;
}
.areas li + li {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
</style>
