<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Own addresses of the sitemap, e.g. of a blog outside the shop.
import { mdiDeleteOutline, mdiPlus } from '@mdi/js';
import { computed, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SitemapCustomUrl, SitemapShop } from '../../api/types/caches';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { fromDateTimeInput, toDateTimeInput } from '../../forms';
import { formatDateTime, formatNumber } from '../../format';
import { customUrlItems, foreignHost, FREQUENCIES, newCustomUrl, PRIORITIES } from './caches';
import { useSitemapList } from './useSitemapList';

defineProps<{ shops: SitemapShop[] }>();
const dirty = defineModel<boolean>('dirty', { required: true });
const { t } = useI18n();
const list = ref<HTMLElement | null>(null);
const { rows, locked, loaded, loadError, readonly, saver, errorText, listError, load, save, add, remove } = useSitemapList<SitemapCustomUrl>({ path: '/sitemap/custom-urls', create: newCustomUrl, body: customUrlItems, dirty, root: list });
const { saving, message, conflict } = saver;

const priorities = computed(() => PRIORITIES.map((value) => ({ value, title: value === 1 || value === 0.5 || value === 0 ? t(`caches.sitemap.priority${value * 10}`, { value: formatNumber(value, 1) }) : formatNumber(value, 1) })));
const frequencies = computed(() => FREQUENCIES.map((value) => ({ value, title: t(`caches.sitemap.frequency.${value}`) })));

async function addRow(): Promise<void> {
  add();
  await nextTick();
  const inputs = list.value?.querySelectorAll<HTMLElement>('[data-url] input');
  inputs?.[inputs.length - 1]?.focus();
}
</script>

<template>
  <v-card tag="section">
    <v-card-title tag="h2" class="text-wrap">{{ t('caches.sitemap.urlsTitle') }}</v-card-title>
    <v-card-text>
      <p class="mb-4">{{ t('caches.sitemap.urlsText') }}</p>
      <v-alert v-if="loadError" type="warning" variant="tonal" density="compact" role="alert">
        {{ loadError }}
        <v-btn size="small" variant="text" @click="load">{{ t('settings.retry') }}</v-btn>
      </v-alert>
      <v-form v-if="loaded" :readonly="readonly" @submit.prevent="save()">
        <div ref="list">
          <p v-if="rows.length === 0" class="mb-3">{{ t('caches.sitemap.urlsEmpty') }}</p>
          <fieldset v-for="(row, index) in rows" :key="row.key" class="entry mb-4">
            <legend class="d-sr-only">{{ t('caches.sitemap.entry', { number: index + 1 }) }}</legend>
            <div class="d-flex align-start ga-2">
              <v-text-field v-model="row.url" data-url type="url" maxlength="512" :label="t('caches.sitemap.url')" :hint="t('caches.sitemap.urlHint')" persistent-hint :error-messages="errorText(index, 'url')" class="mb-3" />
              <v-btn v-if="!readonly" :icon="mdiDeleteOutline" variant="text" data-action="remove" :aria-label="t('caches.sitemap.removeEntry', { name: row.url || index + 1 })" :title="t('caches.sitemap.removeEntry', { name: row.url || index + 1 })" @click="remove(index)" />
            </div>
            <v-alert v-if="foreignHost(row.url, row.shopId, shops)" type="warning" variant="tonal" density="compact" class="mb-3" role="status">{{ t('caches.sitemap.foreignHost') }}</v-alert>
            <div class="grid">
              <v-select v-model="row.priority" :items="priorities" :label="t('caches.sitemap.priority')" :hint="t('caches.sitemap.priorityHint')" persistent-hint :error-messages="errorText(index, 'priority')" />
              <v-select v-model="row.changeFrequency" :items="frequencies" :label="t('caches.sitemap.frequencyLabel')" :hint="t('caches.sitemap.frequencyHint')" persistent-hint :error-messages="errorText(index, 'changeFrequency')" />
              <v-text-field type="datetime-local" :model-value="toDateTimeInput(row.lastModified)" :label="t('caches.sitemap.lastModified')" :hint="t('caches.sitemap.lastModifiedHint')" persistent-hint :error-messages="errorText(index, 'lastModified')" @update:model-value="(value: string | null) => (row.lastModified = fromDateTimeInput(value ?? ''))" />
              <ShopSelect v-model="row.shopId" allow-all :readonly="readonly" :error-messages="errorText(index, 'shopId')" />
            </div>
          </fieldset>
          <p v-if="listError" class="text-error mb-2" role="alert">{{ listError }}</p>
          <v-btn v-if="!readonly" variant="tonal" size="small" :prepend-icon="mdiPlus" class="mb-4" @click="addRow">{{ t('caches.sitemap.addUrl') }}</v-btn>
        </div>
        <template v-if="locked.length > 0">
          <h3>{{ t('caches.sitemap.pluginTitle') }}</h3>
          <ul class="ps-6 mb-4">
            <li v-for="row in locked" :key="row.key" class="text-break">{{ row.url }} ({{ formatNumber(row.priority, 1) }}, {{ formatDateTime(row.lastModified) }})</li>
          </ul>
        </template>
        <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="save(true)" />
        <div v-if="!readonly" class="save-row">
          <v-btn type="submit" color="primary" variant="flat" :loading="saving" :disabled="!dirty">{{ dirty ? t('caches.sitemap.saveUrls') : t('settings.unchanged') }}</v-btn>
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
