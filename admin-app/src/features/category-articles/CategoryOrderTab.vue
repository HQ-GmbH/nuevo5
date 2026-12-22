<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Tab "Reihenfolge" of the category page: articles sorted by hand. Every change is saved at once. Texts: i18n.ts.
import { mdiPinOffOutline, mdiPlus, mdiRestore, mdiViewGridOutline, mdiViewListOutline } from '@mdi/js';
import { computed, onActivated, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { Category } from '../../api/types/categories';
import type { ManualOrder } from '../../api/types/category-articles';
import { useConfirm } from '../../composables/confirm';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import ArticlePicker from './ArticlePicker.vue';
import { assignProblem, MAX_ARTICLES, placeOf, positionsFrom } from './categoryArticles';
import OrderList from './OrderList.vue';
import { articleProblemKey } from './problems';

const props = defineProps<{ category: Category }>();
const emit = defineEmits<{ changed: [] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const order = shallowRef<ManualOrder | null>(null);
const page = ref(1);
const limit = ref(25);
const sortingId = ref<number | null>(null);
const layout = ref<'list' | 'tiles'>('list');
const selected = ref<number[]>([]);
const target = ref('');
const picking = ref(false);
const list = ref<{ focus: () => void } | null>(null);
const loading = ref(false);
const saving = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);
/** For screen readers: the list itself shows the change */
const announcement = ref('');

const readonly = computed(() => !session.can('category', 'update'));
const total = computed(() => order.value?.meta.total ?? 0);
const pages = computed(() => Math.max(1, Math.ceil(total.value / limit.value)));
const targetPlace = computed(() => placeOf(target.value, total.value));
const canAdd = computed(() => !readonly.value && assignProblem(props.category) === null);

function fail(error: unknown): void {
  if (!(error instanceof ApiError)) {
    throw error;
  }
  message.value = { type: 'error', text: t(articleProblemKey(error.problem)) };
}

let turn = 0;
async function load(): Promise<void> {
  const current = ++turn;
  loading.value = true;
  try {
    const query = new URLSearchParams({ page: String(page.value), limit: String(limit.value), ...(sortingId.value !== null ? { sortingId: String(sortingId.value) } : {}) });
    const answer = await session.api().get<ManualOrder>(`/categories/${props.category.id}/manual-sorting?${query}`);
    if (current !== turn) {
      return;
    }
    if (answer.data.length === 0 && answer.meta.total > 0 && page.value > 1) {
      // the last page is gone, e.g. after removing articles
      page.value = Math.ceil(answer.meta.total / limit.value);
      await load();
      return;
    }
    order.value = answer;
    sortingId.value = answer.meta.sortingId;
    selected.value = selected.value.filter((id) => answer.data.some((article) => article.id === id));
  } catch (error) {
    if (current !== turn) {
      return;
    }
    if (error instanceof ApiError && error.status === 400 && sortingId.value !== null) {
      // the category no longer offers the sorting, e.g. after a change in the tab beside this one
      sortingId.value = null;
      await load();
      return;
    }
    fail(error);
  } finally {
    if (current === turn) {
      loading.value = false;
    }
  }
}
// also when the tab is shown again: the other tabs change articles and sortings
onActivated(() => {
  message.value = null;
  void load();
});

function reloadFirst(): void {
  page.value = 1;
  void load();
}

async function change(work: () => Promise<string>): Promise<void> {
  if (saving.value) {
    return;
  }
  saving.value = true;
  message.value = null;
  try {
    announcement.value = await work();
  } catch (error) {
    fail(error);
  } finally {
    await load();
    saving.value = false;
  }
}

async function assign(ids: readonly number[], place: number, count: number): Promise<void> {
  const positions = positionsFrom(ids, place, count);
  for (let start = 0; start < positions.length; start += MAX_ARTICLES) {
    await session.api().put(`/categories/${props.category.id}/manual-sorting`, { sortingId: sortingId.value, positions: positions.slice(start, start + MAX_ARTICLES) });
  }
}

function move(ids: number[], place: number, follow = false): Promise<void> {
  return change(async () => {
    await assign(ids, place, total.value);
    if (follow) {
      page.value = Math.ceil(place / limit.value);
    }

    return t('categoryArticles.order.moved', { count: ids.length, place });
  });
}

/** The chosen ones in the order of the list */
function chosen(): number[] {
  return (order.value?.data ?? []).filter((article) => selected.value.includes(article.id)).map((article) => article.id);
}

/** The buttons for the chosen articles and for the reset are gone afterwards */
function focusList(): void {
  list.value?.focus();
}

function moveChosen(place: number): void {
  const ids = chosen();
  selected.value = [];
  target.value = '';
  void move(ids, place).then(focusList);
}

function release(ids: number[]): Promise<void> {
  selected.value = selected.value.filter((id) => !ids.includes(id));
  return change(async () => {
    await session.api().post(`/categories/${props.category.id}/manual-sorting/release`, { articleIds: ids });

    return t('categoryArticles.order.released', { count: ids.length });
  });
}

async function reset(): Promise<void> {
  if (await ask({
    title: t('categoryArticles.order.resetTitle'),
    text: t('categoryArticles.order.resetText', { name: props.category.name, count: order.value?.meta.fixed ?? 0 }),
    confirmLabel: t('categoryArticles.order.reset'),
    danger: true,
  })) {
    void change(async () => {
      await session.api().delete(`/categories/${props.category.id}/manual-sorting`);
      message.value = { type: 'success', text: t('categoryArticles.order.resetDone') };

      return '';
    }).then(focusList);
  }
}

/** New articles start at the top of the page shown, where they are seen */
function added(ids: number[]): void {
  void change(async () => {
    await assign(ids, (page.value - 1) * limit.value + 1, total.value + ids.length);
    message.value = { type: 'success', text: t('categoryArticles.order.added', { count: ids.length }) };

    return '';
  }).then(() => emit('changed'));
}
</script>

<template>
  <!-- One root: KeepAlive would show the leave transition of a message on its own -->
  <div>
    <v-alert v-if="category.streamId !== null" type="info" color="primary" variant="tonal" class="mb-4">{{ t('categoryArticles.order.stream') }}</v-alert>
    <template v-else>
      <p class="text-body-2 mb-3">{{ t('categoryArticles.order.intro') }}</p>
      <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" :role="message.type === 'error' ? 'alert' : 'status'">
        {{ message.text }} <v-btn v-if="message.type === 'error'" size="small" variant="text" @click="message = null; load()">{{ t('categoryArticles.retry') }}</v-btn>
      </v-alert>
      <v-progress-linear v-if="order === null && loading" indeterminate :aria-label="t('categoryArticles.loading')" />
      <template v-if="order">
        <v-alert v-if="order.sortings.length === 0" type="warning" variant="tonal" class="mb-4">{{ t('categoryArticles.order.noSorting') }}</v-alert>
        <template v-else>
          <v-alert v-if="!order.meta.usedByDefault" type="warning" variant="tonal" density="compact" class="mb-3">{{ t(order.meta.offered ? 'categoryArticles.order.notDefault' : 'categoryArticles.order.notOffered') }}</v-alert>
          <div class="order-toolbar">
            <v-select v-model="sortingId" :items="order.sortings" item-value="id" item-title="name" :label="t('categoryArticles.order.base')" density="compact" hide-details class="order-toolbar__sorting" @update:model-value="reloadFirst" />
            <v-select v-model="limit" :items="[25, 50, 100]" :label="t('categoryArticles.order.perPage')" density="compact" hide-details class="order-toolbar__limit" @update:model-value="reloadFirst" />
            <v-btn-toggle v-model="layout" mandatory density="compact" variant="outlined" :aria-label="t('categoryArticles.order.layout')">
              <v-btn value="list" :icon="mdiViewListOutline" :aria-label="t('categoryArticles.order.asList')" :title="t('categoryArticles.order.asList')" />
              <v-btn value="tiles" :icon="mdiViewGridOutline" :aria-label="t('categoryArticles.order.asTiles')" :title="t('categoryArticles.order.asTiles')" />
            </v-btn-toggle>
            <v-spacer />
            <v-btn v-if="!readonly && order.meta.fixed > 0" variant="text" :prepend-icon="mdiRestore" :disabled="saving" @click="reset">{{ t('categoryArticles.order.reset') }}</v-btn>
            <v-btn v-if="canAdd" color="primary" :prepend-icon="mdiPlus" :disabled="saving" @click="picking = true">{{ t('categoryArticles.add') }}</v-btn>
          </div>
          <p class="text-body-2 text-medium-emphasis mb-3">{{ t('categoryArticles.order.facts', { total: formatNumber(total, undefined, locale), fixed: formatNumber(order.meta.fixed, undefined, locale) }) }} {{ t('categoryArticles.order.baseHint') }}</p>

          <form v-if="selected.length > 0" class="order-bulk" :aria-label="t('list.bulkActions')" @submit.prevent="targetPlace !== null && moveChosen(targetPlace)">
            <span class="order-bulk__count" aria-live="polite">{{ t('list.selected', selected.length) }}</span>
            <v-text-field v-model="target" :label="t('categoryArticles.order.target', { total })" inputmode="numeric" maxlength="9" density="compact" variant="outlined" hide-details class="order-bulk__place" />
            <v-btn type="submit" size="small" variant="tonal" :disabled="saving || targetPlace === null">{{ t('categoryArticles.order.moveThere') }}</v-btn>
            <v-btn v-if="page > 1" size="small" variant="tonal" :disabled="saving" @click="moveChosen((page - 2) * limit + 1)">{{ t('categoryArticles.order.toPrevious') }}</v-btn>
            <v-btn v-if="page < pages" size="small" variant="tonal" :disabled="saving" @click="moveChosen(page * limit + 1)">{{ t('categoryArticles.order.toNext') }}</v-btn>
            <v-btn size="small" variant="tonal" :prepend-icon="mdiPinOffOutline" :disabled="saving" @click="release(chosen()).then(focusList)">{{ t('categoryArticles.order.release') }}</v-btn>
            <v-spacer />
            <v-btn size="small" variant="text" @click="selected = []">{{ t('list.clearSelection') }}</v-btn>
          </form>

          <v-progress-linear :active="loading || saving" indeterminate class="mb-1" :aria-label="t('categoryArticles.loading')" />
          <p v-if="order.data.length === 0">{{ t('categoryArticles.order.empty') }}</p>
          <OrderList ref="list" v-model:selected="selected" :articles="order.data" :layout="layout" :total="total" :readonly="readonly" :busy="saving" @move="move" @release="release" />
          <v-pagination v-if="pages > 1" v-model="page" :length="pages" :total-visible="7" density="comfortable" class="mt-4" @update:model-value="load" />
          <div class="d-sr-only" aria-live="polite">{{ announcement }}</div>
        </template>
      </template>
      <ArticlePicker v-model="picking" :category-id="category.id" :category-name="category.name" @added="added" />
    </template>
  </div>
</template>

<style scoped>
.order-toolbar,
.order-bulk {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-bottom: 8px;
}
.order-toolbar__sorting {
  flex: 0 1 280px;
  min-width: 200px;
}
.order-toolbar__limit {
  flex: 0 0 130px;
}
.order-bulk {
  padding: 6px 8px 6px 16px;
  border-radius: 4px;
  background: rgba(var(--v-theme-primary), 0.1);
}
.order-bulk__count {
  font-weight: 500;
}
.order-bulk__place {
  flex: 0 0 190px;
}
</style>
