<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Search preview: what the search of a shop finds for a term, with score and the explanation of Elasticsearch.
// Product names and explanations are shown as text only.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { explanationLines, formatScore, problemKey, SEARCH_API, type PreviewResult, type SearchOptions } from '../../enterpriseSearch';
import { useSessionStore } from '../../stores/session';

const LIMIT = 20;

const props = defineProps<{ options: SearchOptions }>();
const { t, locale } = useI18n();
const session = useSessionStore();

const shopId = ref<number | null>(props.options.shops[0]?.id ?? null);
const term = ref('');
const result = ref<PreviewResult | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const expanded = ref<Set<number>>(new Set());

const shopItems = computed(() => props.options.shops.map((shop) => ({ title: shop.name, value: shop.id })));
const hasMore = computed(() => result.value !== null && result.value.data.length < result.value.meta.total && result.value.meta.page < 1000);

async function fetchPage(page: number): Promise<PreviewResult> {
  const query = new URLSearchParams({ q: term.value.trim(), page: String(page), limit: String(LIMIT) });
  if (shopId.value !== null) {
    query.set('shopId', String(shopId.value));
  }
  return session.api().get<PreviewResult>(`${SEARCH_API}/preview?${query.toString()}`);
}

async function search(): Promise<void> {
  if (term.value.trim() === '') {
    return;
  }
  loading.value = true;
  error.value = null;
  expanded.value = new Set();
  try {
    result.value = await fetchPage(1);
  } catch (e) {
    result.value = null;
    error.value = t(`hqSearch.error.${problemKey(e)}`);
  } finally {
    loading.value = false;
  }
}

async function more(): Promise<void> {
  const current = result.value;
  if (!current) {
    return;
  }
  loading.value = true;
  try {
    const next = await fetchPage(current.meta.page + 1);
    result.value = { ...next, data: [...current.data, ...next.data] };
  } catch (e) {
    error.value = t(`hqSearch.error.${problemKey(e)}`);
  } finally {
    loading.value = false;
  }
}

function toggle(index: number): void {
  const next = new Set(expanded.value);
  if (next.has(index)) {
    next.delete(index);
  } else {
    next.add(index);
  }
  expanded.value = next;
}
</script>

<template>
  <div>
    <p class="mb-2">{{ t('hqSearch.preview.intro') }}</p>
    <form class="d-flex flex-wrap align-center ga-4 mb-2" @submit.prevent="search">
      <v-select v-model="shopId" :items="shopItems" :label="t('hqSearch.shop')" hide-details class="shop" />
      <v-text-field v-model="term" :label="t('hqSearch.preview.term')" type="search" maxlength="100" hide-details class="term" />
      <v-btn type="submit" color="primary" :loading="loading" :disabled="term.trim() === ''">{{ t('hqSearch.preview.search') }}</v-btn>
    </form>
    <v-alert v-if="error" type="warning" variant="tonal" class="mb-2" role="alert">{{ error }}</v-alert>

    <template v-if="result">
      <p class="text-body-2 mb-2" role="status">
        {{ result.meta.total === 0 ? t('hqSearch.preview.noResults') : t('hqSearch.preview.results', { total: result.meta.total, max: formatScore(result.maxScore, locale) }) }}
      </p>
      <v-table v-if="result.data.length > 0" density="compact">
        <thead>
          <tr>
            <th class="text-end">#</th>
            <th>{{ t('hqSearch.preview.number') }}</th>
            <th>{{ t('hqSearch.preview.name') }}</th>
            <th class="text-end">{{ t('hqSearch.preview.score') }}</th>
            <th>{{ t('hqSearch.preview.explanation') }}</th>
          </tr>
        </thead>
        <tbody>
          <template v-for="(product, index) in result.data" :key="`${product.variantId}-${index}`">
            <tr>
              <td class="text-end">{{ index + 1 }}</td>
              <td>{{ product.number }}</td>
              <td>
                {{ product.name ?? '' }}
                <v-chip v-if="product.topSeller" size="x-small" variant="tonal" class="ml-1">{{ t('hqSearch.preview.topSeller') }}</v-chip>
              </td>
              <td class="text-end">{{ formatScore(product.score, locale) }}</td>
              <td>
                <v-btn v-if="product.explanation" variant="text" size="small" :aria-expanded="expanded.has(index)" @click="toggle(index)">
                  {{ expanded.has(index) ? t('hqSearch.preview.hideExplanation') : t('hqSearch.preview.showExplanation') }}
                </v-btn>
              </td>
            </tr>
            <tr v-if="expanded.has(index)">
              <td colspan="5">
                <ul class="explanation">
                  <li v-for="(line, lineIndex) in explanationLines(product.explanation)" :key="lineIndex" :style="{ paddingLeft: `${line.depth * 16}px` }">
                    <strong>{{ formatScore(line.value, locale) }}</strong> {{ line.description }}
                    <span v-if="line.omitted > 0" class="text-medium-emphasis"> · {{ t('hqSearch.preview.omitted', { n: line.omitted }) }}</span>
                  </li>
                </ul>
              </td>
            </tr>
          </template>
        </tbody>
      </v-table>
      <v-btn v-if="hasMore" variant="text" class="mt-2" :loading="loading" @click="more">{{ t('hqSearch.preview.more') }}</v-btn>
    </template>
  </div>
</template>

<style scoped>
.shop {
  min-width: 200px;
  max-width: 300px;
}
.term {
  min-width: 240px;
  max-width: 420px;
}
.explanation {
  list-style: none;
  padding: 8px 0;
  font-family: monospace;
  font-size: 0.8125rem;
  white-space: pre-wrap;
  word-break: break-word;
}
</style>
