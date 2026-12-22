<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Pages that do not appear in the sitemap. The kinds and records are the ones the sitemap knows.
import { mdiDeleteOutline, mdiPlus } from '@mdi/js';
import { computed, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ExclusionType, SitemapExclusion } from '../../api/types/caches';
import EntityField from '../../components/EntityField.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { type Keyed, EXCLUSION_ENTITIES, EXCLUSION_TYPES, exclusionItems, incompleteExclusions, newExclusion } from './caches';
import { useSitemapList } from './useSitemapList';

const dirty = defineModel<boolean>('dirty', { required: true });
const { t } = useI18n();
const list = ref<HTMLElement | null>(null);
const { rows, locked, loaded, loadError, readonly, saver, errorText, listError, load, save, add, remove } = useSitemapList<SitemapExclusion>({ path: '/sitemap/exclusions', create: newExclusion, body: exclusionItems, dirty, root: list });
const { saving, message, conflict } = saver;
const incomplete = ref<number[]>([]);

const types = computed(() => EXCLUSION_TYPES.map((value) => ({ value, title: t(`caches.sitemap.type.${value}`) })));

/** Entries of plugins and unknown kinds are never in "rows". */
function entity(row: SitemapExclusion): (typeof EXCLUSION_ENTITIES)[ExclusionType] {
  return EXCLUSION_ENTITIES[row.type as ExclusionType];
}

function setType(row: Keyed<SitemapExclusion>, type: SitemapExclusion['type']): void {
  if (row.type !== type) {
    row.type = type;
    // the numbers belong to the other kind
    row.recordIds = [];
  }
}

function recordErrors(row: SitemapExclusion, index: number): string[] {
  return incomplete.value.includes(index) && row.recordIds.length === 0 ? [t('caches.sitemap.chooseRecords')] : errorText(index, 'recordIds');
}

async function submit(force = false): Promise<void> {
  incomplete.value = incompleteExclusions(rows.value);
  if (incomplete.value.length === 0) {
    await save(force);
    return;
  }
  await nextTick();
  list.value?.querySelectorAll<HTMLElement>('fieldset.entry')[incomplete.value[0] ?? 0]?.querySelector<HTMLElement>('[data-records] input')?.focus();
}

async function addRow(): Promise<void> {
  incomplete.value = [];
  add();
  await nextTick();
  const inputs = list.value?.querySelectorAll<HTMLElement>('[data-type] input');
  inputs?.[inputs.length - 1]?.focus();
}

function removeRow(index: number): void {
  incomplete.value = [];
  remove(index);
}
</script>

<template>
  <v-card tag="section">
    <v-card-title tag="h2" class="text-wrap">{{ t('caches.sitemap.exclusionsTitle') }}</v-card-title>
    <v-card-text>
      <p class="mb-4">{{ t('caches.sitemap.exclusionsText') }}</p>
      <v-alert v-if="loadError" type="warning" variant="tonal" density="compact" role="alert">
        {{ loadError }}
        <v-btn size="small" variant="text" @click="load">{{ t('settings.retry') }}</v-btn>
      </v-alert>
      <v-form v-if="loaded" :readonly="readonly" @submit.prevent="submit()">
        <div ref="list">
          <p v-if="rows.length === 0" class="mb-3">{{ t('caches.sitemap.exclusionsEmpty') }}</p>
          <fieldset v-for="(row, index) in rows" :key="row.key" class="entry mb-4">
            <legend class="d-sr-only">{{ t('caches.sitemap.entry', { number: index + 1 }) }}</legend>
            <div class="d-flex align-start ga-2">
              <div class="grid flex-grow-1">
                <v-select data-type :model-value="row.type" :items="types" :label="t('caches.sitemap.typeLabel')" :error-messages="errorText(index, 'type')" @update:model-value="(type: SitemapExclusion['type']) => setType(row, type)" />
                <ShopSelect v-model="row.shopId" allow-all :readonly="readonly" :error-messages="errorText(index, 'shopId')" />
              </div>
              <v-btn v-if="!readonly" :icon="mdiDeleteOutline" variant="text" data-action="remove" :aria-label="t('caches.sitemap.removeEntry', { name: index + 1 })" :title="t('caches.sitemap.removeEntry', { name: index + 1 })" @click="removeRow(index)" />
            </div>
            <v-radio-group v-model="row.all" :label="t('caches.sitemap.scope')" density="compact" hide-details class="mb-2">
              <v-radio :value="false" :label="t('caches.sitemap.some')" />
              <v-radio :value="true" :label="t('caches.sitemap.all', { type: t(`caches.sitemap.type.${row.type}`) })" />
            </v-radio-group>
            <v-alert v-if="row.all" type="warning" variant="tonal" density="compact" role="status">{{ t('caches.sitemap.allHint') }}</v-alert>
            <div v-else data-records>
              <EntityField :key="row.type" v-model="row.recordIds" multiple :type="entity(row).type" :filter="entity(row).filter" :max-items="500" :label="t('caches.sitemap.records')" :readonly="readonly" :error-messages="recordErrors(row, index)" />
            </div>
          </fieldset>
          <p v-if="listError" class="text-error mb-2" role="alert">{{ listError }}</p>
          <v-btn v-if="!readonly" variant="tonal" size="small" :prepend-icon="mdiPlus" class="mb-4" @click="addRow">{{ t('caches.sitemap.addExclusion') }}</v-btn>
        </div>
        <template v-if="locked.length > 0">
          <h3>{{ t('caches.sitemap.pluginTitle') }}</h3>
          <ul class="ps-6 mb-4">
            <li v-for="row in locked" :key="row.key" class="text-break">{{ row.type === 'other' ? row.resource : t(`caches.sitemap.type.${row.type}`) }}: {{ row.all ? t('caches.sitemap.allShort') : row.recordIds.join(', ') }}</li>
          </ul>
        </template>
        <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
        <div v-if="!readonly" class="save-row">
          <v-btn type="submit" color="primary" variant="flat" :loading="saving" :disabled="!dirty">{{ dirty ? t('caches.sitemap.saveExclusions') : t('settings.unchanged') }}</v-btn>
        </div>
        <p class="text-body-2 mt-2">{{ t('caches.sitemap.later') }}</p>
      </v-form>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.entry {
  padding: 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.grid {
  display: grid;
  gap: 12px;
  align-items: start;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
}
</style>
