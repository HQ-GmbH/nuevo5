<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One report: period, shops and amounts, key figures, chart, table and export. Everything is made from the answer of the
// server, so a report of a plugin needs no page of its own (docs/backend/reports.md). The choice is part of the address.
import { mdiChevronLeft, mdiChevronRight, mdiMagnify } from '@mdi/js';
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { ReportChart, ReportColumn, ReportData, ReportRow } from '../../api/types/reports';
import DataChart from '../../components/DataChart.vue';
import DateRange from '../../components/DateRange.vue';
import InfoHint from '../../components/InfoHint.vue';
import PageHeader from '../../components/PageHeader.vue';
import ShareChart from '../../components/ShareChart.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { useShops } from '../../composables/useShops';
import { isoDate } from '../../format';
import { useSessionStore } from '../../stores/session';
import ReportExport from './ReportExport.vue';
import {
  chartCategories, chartKey, drillsOf, exportPath, forOtherReport, hidesRates, isImplausible, isNumber, keyFigures, MAX_SEARCH, PAGE_SIZES, readState, type ReportState, reportPath, valueText, webAddress, writeState,
} from './reports';

const props = defineProps<{
  name: string;
  /** Without it the page has the name of the report */
  title?: string;
  subtitle?: string;
  classicTo?: RouteLocationRaw | null;
  /** Names of the reports, for the way back from a report that was opened from a row */
  labels?: Readonly<Record<string, string>>;
  /** Part of a page that has a head of its own, e.g. a tab */
  embedded?: boolean;
}>();

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const { shops } = useShops();
const id = useId();

const data = ref<ReportData | null>(null);
const chart = ref<ReportChart | null>(null);
const loading = ref(false);
const problem = ref<string | null>(null);
const measure = ref(0);
const exporting = ref(false);
const exportMessage = ref<{ type: 'success' | 'error'; text: string } | null>(null);

const state = computed(() => readState(route.query));
/** What is chosen but not yet shown */
const draft = ref<Pick<ReportState, 'from' | 'to' | 'shops' | 'amount' | 'search'>>({ from: '', to: '', shops: [], amount: 'gross', search: null });
const range = computed({
  get: () => ({ from: draft.value.from, to: draft.value.to }) as { from: string | null; to: string | null },
  set: (value) => {
    if (value.from !== null && value.to !== null) {
      draft.value = { ...draft.value, from: value.from, to: value.to };
    }
  },
});

let request = 0;
let chartOf: string | null = null;
async function load(): Promise<void> {
  const current = ++request;
  const key = chartKey(props.name, state.value);
  loading.value = true;
  problem.value = null;
  try {
    const answer = await session.api().get<ReportData>(reportPath(props.name, state.value, key !== chartOf));
    if (current !== request) {
      return;
    }
    data.value = answer;
    if (key !== chartOf) {
      chart.value = answer.chart;
      measure.value = Math.min(measure.value, Math.max(0, (answer.chart?.measures.length ?? 1) - 1));
      // Some reports have a chart only for the first page in their own order: asked for again until there is one
      chartOf = answer.chart !== null ? key : null;
    }
  } catch (error) {
    if (current === request) {
      problem.value = explain(error);
      data.value = null;
      chart.value = null;
      chartOf = null;
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

function explain(error: unknown): string {
  if (error instanceof ApiError) {
    const code = String(error.problem.code ?? '');
    if (['too_slow', 'period_too_long', 'too_many_rows'].includes(code)) {
      return t(`reports.error.${code}`, { max: new Intl.NumberFormat(locale.value).format(error.problem.max ?? 0) });
    }
    if (error.status === 403 || error.status === 404) {
      return t(error.status === 403 ? 'reports.error.forbidden' : 'reports.error.missing');
    }
  }
  return t('reports.error.other');
}

const shown = computed(() => JSON.stringify([route.name, writeState(state.value)]));
const ownRoute = route.name;
watch(shown, () => {
  // the address already belongs to the next page while this one is being left
  if (route.name !== ownRoute || ((props.embedded || typeof route.query.report === 'string') && route.query.report !== props.name)) {
    return;
  }
  draft.value = { from: state.value.from, to: state.value.to, shops: [...state.value.shops], amount: state.value.amount, search: state.value.search };
  exportMessage.value = null;
  void load();
}, { immediate: true });

function location(name: string, next: ReportState): RouteLocationRaw {
  return { name: route.name ?? 'reports', query: { ...(typeof route.query.report === 'string' ? { report: name } : {}), ...writeState(next) } };
}
function go(change: Partial<ReportState>): void {
  void router.push(location(props.name, { ...state.value, ...change }));
}
function apply(): void {
  draft.value.search = draft.value.search?.trim() || null;
  const next = { ...state.value, ...draft.value, page: 1 };
  if (JSON.stringify(writeState(next)) === JSON.stringify(writeState(state.value))) {
    chartOf = null;
    void load();
  } else {
    go({ ...draft.value, page: 1, sort: null });
  }
}

const text = (value: ReportRow[string] | undefined, column: Pick<ReportColumn, 'name' | 'type'>): string => valueText(isImplausible(column, value) ? null : value, column.type, data.value?.currency ?? '', locale.value, t);

// Key figures
const figures = computed(() => (data.value === null ? [] : keyFigures(data.value).map((column) => ({ ...column, text: text(data.value?.totals[column.name], column) }))));

// Chart
const activeMeasure = computed(() => chart.value?.measures[measure.value] ?? null);
const measures = computed(() => chart.value?.measures.map((item, index) => ({ value: index, title: item.label })) ?? []);
const categories = computed(() => (chart.value === null ? [] : chartCategories(chart.value.categories, chart.value.categoryType, locale.value, t)));
const series = computed(() => activeMeasure.value?.series.map((item) => ({
  key: item.name, name: item.label, values: item.values.map((value) => (isImplausible({ name: item.name, type: activeMeasure.value?.valueType ?? 'decimal' }, value) ? null : value)),
})) ?? []);
const chartFormat = (value: number): string => valueText(value, activeMeasure.value?.valueType ?? 'decimal', data.value?.currency ?? '', locale.value, t);
const items = computed(() => activeMeasure.value?.shares.map((item, index) => ({ key: String(index), label: item.label ?? t('charts.others'), value: item.value })) ?? []);

// Table
const headers = computed(() => [
  ...(data.value?.columns ?? []).map((column) => ({ key: column.name, title: column.label, sortable: column.sortable, align: isNumber(column.type) ? 'end' as const : 'start' as const })),
  ...((data.value?.drills.length ?? 0) > 0 ? [{ key: 'drills', title: t('reports.open'), sortable: false, align: 'start' as const }] : []),
]);
const sortBy = computed(() => {
  const sort = data.value?.sort ?? null;
  return sort === null ? [] : [{ key: sort.replace(/^-/, ''), order: sort.startsWith('-') ? 'desc' as const : 'asc' as const }];
});
const lastPage = computed(() => Math.max(1, Math.ceil((data.value?.total ?? 0) / state.value.limit)));
const rangeText = computed(() => {
  const total = data.value?.total ?? 0;
  const first = (state.value.page - 1) * state.value.limit;
  return { from: first + 1, to: Math.min(total, first + state.value.limit), total };
});
const explained = computed(() => data.value?.columns.filter((column) => column.help !== null && column.shopId === null) ?? []);
function sort(next: ReadonlyArray<{ key: string; order?: boolean | 'asc' | 'desc' }>): void {
  const first = next[0];
  go({ sort: first === undefined ? null : `${first.order === 'desc' ? '-' : ''}${first.key}`, page: 1 });
}

// Way back from a report that was opened from a row
const path = computed(() => {
  const steps = data.value?.path ?? [];
  if (data.value === null || steps.length === 0) {
    return [];
  }
  const root = data.value.report.listed ? props.name : state.value.back;
  return [
    ...(root !== null ? [{ label: props.labels?.[root] ?? data.value.report.label, to: location(root, forOtherReport(state.value)) }] : []),
    ...steps.map((step, index) => ({ label: step.label, to: index < steps.length - 1 ? location(props.name, forOtherReport(state.value, step.parent)) : null })),
  ];
});
function drillTarget(name: string, parent: string): RouteLocationRaw {
  return location(name, forOtherReport(state.value, parent, name === props.name ? null : props.name));
}

async function download(format: 'csv' | 'xlsx'): Promise<void> {
  exporting.value = true;
  exportMessage.value = null;
  try {
    const url = URL.createObjectURL(await session.api().download('GET', exportPath(props.name, state.value, format)));
    const link = document.createElement('a');
    link.href = url;
    link.download = `${props.name}_${state.value.from}_${state.value.to}.${format}`;
    link.click();
    // not at once: the browser still reads the file
    setTimeout(() => URL.revokeObjectURL(url), 60_000);
    exportMessage.value = { type: 'success', text: t('reports.exported') };
  } catch (error) {
    exportMessage.value = { type: 'error', text: explain(error) };
  } finally {
    exporting.value = false;
  }
}
</script>

<template>
  <PageHeader v-if="!embedded" :title="title ?? data?.report.label ?? labels?.[name] ?? t('reports.title')" :subtitle="subtitle ?? data?.report.hint" :classic-to="classicTo">
    <template #actions>
      <ReportExport :loading="exporting" :disabled="data === null || data.total === 0" @choose="download" />
    </template>
  </PageHeader>
  <v-alert v-if="exportMessage" :type="exportMessage.type" variant="tonal" density="compact" class="mb-4" :role="exportMessage.type === 'success' ? 'status' : 'alert'">{{ exportMessage.text }}</v-alert>
  <slot name="before" />

  <nav v-if="path.length > 0" class="mb-4" :aria-label="t('reports.choose')">
    <ol class="path">
      <li v-for="(step, index) in path" :key="index" :aria-current="step.to === null ? 'page' : undefined">
        <router-link v-if="step.to" :to="step.to">{{ step.label }}</router-link>
        <template v-else>{{ step.label }}</template>
      </li>
    </ol>
  </nav>

  <v-card class="mb-4">
    <v-card-text>
      <form class="filters" @submit.prevent="apply">
        <div class="filters__field">
          <DateRange v-model="range" :label="t('reports.period')" :max="isoDate(new Date())" :clearable="false" compact />
          <InfoHint :id="`${id}-period`" :label="t('reports.period')" :text="t('reports.periodHint')" />
        </div>
        <div v-if="shops.length > 1 && data?.report.shops !== false" class="filters__field filters__field--grow">
          <ShopSelect :model-value="draft.shops" multiple compact :label="t('reports.shops')" :aria-describedby="`${id}-shops`" @update:model-value="draft.shops = [$event ?? []].flat()" />
          <InfoHint :id="`${id}-shops`" :label="t('reports.shops')" :text="t('reports.shopsHint')" />
        </div>
        <div v-if="data?.report.amounts" class="filters__field">
          <v-select
            v-model="draft.amount"
            :items="[{ value: 'gross', title: t('reports.gross') }, { value: 'net', title: t('reports.net') }]"
            :label="t('reports.amount')"
            :aria-describedby="`${id}-amount`"
            density="compact"
            variant="outlined"
            hide-details
            class="filters__amount"
          />
          <InfoHint :id="`${id}-amount`" :label="t('reports.amount')" :text="t('reports.amountHint')" />
        </div>
        <v-text-field
          v-if="data?.report.searchable"
          v-model="draft.search"
          type="search"
          :label="t('reports.search')"
          :prepend-inner-icon="mdiMagnify"
          :maxlength="MAX_SEARCH"
          density="compact"
          variant="outlined"
          hide-details
          class="filters__search"
        />
        <v-btn type="submit" color="primary" variant="flat" :loading="loading">{{ t('reports.apply') }}</v-btn>
        <template v-if="embedded">
          <v-spacer />
          <ReportExport :loading="exporting" :disabled="data === null || data.total === 0" @choose="download" />
        </template>
      </form>
    </v-card-text>
  </v-card>

  <v-alert v-if="problem" type="error" variant="tonal" density="compact" class="mb-4" role="alert">
    {{ problem }}
    <template #append><v-btn variant="text" size="small" @click="load">{{ t('reports.retry') }}</v-btn></template>
  </v-alert>
  <v-progress-linear v-if="loading && data === null" indeterminate :aria-label="t('reports.table')" />

  <template v-if="data">
    <section v-if="figures.length > 0" class="mb-4" :aria-labelledby="`${id}-figures`">
      <h2 :id="`${id}-figures`" class="d-sr-only">{{ t('reports.figures') }}</h2>
      <!-- One list per card: a card brings elements of its own that are not allowed directly in a <dl> -->
      <div class="figures">
        <v-card v-for="figure in figures" :key="figure.name" class="figures__card">
          <dl class="ma-0">
            <dt class="text-body-2 text-medium-emphasis">
              {{ figure.label }}
              <InfoHint v-if="figure.help" :id="`${id}-figure-${figure.name}`" :label="figure.label" :text="figure.help" />
            </dt>
            <dd>{{ figure.text }}</dd>
          </dl>
        </v-card>
      </div>
    </section>

    <v-alert v-if="hidesRates(data)" type="info" variant="tonal" density="compact" class="mb-4">{{ t('reports.rateHidden') }}</v-alert>

    <v-card v-if="chart && activeMeasure" class="mb-4">
      <v-card-title tag="h2">{{ activeMeasure.label }}</v-card-title>
      <v-card-text>
        <v-select
          v-if="measures.length > 1"
          v-model="measure"
          :items="measures"
          :label="t('reports.measure')"
          density="compact"
          variant="outlined"
          hide-details
          class="measure"
        />
        <ShareChart v-if="chart.type === 'shares'" :title="activeMeasure.label" :items="items" :name-title="chart.categoryLabel" :value-title="activeMeasure.label" :format="chartFormat" />
        <DataChart
          v-else
          :title="activeMeasure.label"
          :type="chart.type"
          :categories="categories"
          :category-title="chart.categoryLabel"
          :series="series"
          :format="chartFormat"
          :whole="activeMeasure.valueType === 'integer'"
        />
      </v-card-text>
    </v-card>

    <v-card>
      <v-card-title tag="h2">{{ t('reports.table') }}</v-card-title>
      <v-data-table-server
        class="table"
        :class="{ 'table--empty': data.rows.length === 0 }"
        :headers="headers"
        :items="data.rows"
        :items-length="data.total"
        :items-per-page="state.limit"
        :page="state.page"
        :sort-by="sortBy"
        :loading="loading"
        :loading-text="t('list.loading')"
        :mobile-breakpoint="760"
        density="compact"
        must-sort
        hover
        @update:sort-by="sort"
      >
        <template #no-data><span role="status">{{ t('reports.empty') }}</span></template>
        <template v-for="column in data.columns" :key="column.name" #[`item.${column.name}`]="{ item }">
          <router-link v-if="column.article && item[column.article] && session.can('article', 'read')" :to="{ name: 'article', params: { id: String(item[column.article]) } }">{{ text(item[column.name], column) }}</router-link>
          <a v-else-if="column.type === 'url' && webAddress(item[column.name])" :href="webAddress(item[column.name]) ?? undefined" target="_blank" rel="noopener noreferrer" class="address">{{ item[column.name] }}<span class="d-sr-only"> {{ t('reports.newWindow') }}</span></a>
          <span v-else :class="{ address: column.type === 'url' }">{{ text(item[column.name], column) }}</span>
        </template>
        <template #item.drills="{ item }">
          <span class="d-inline-flex flex-wrap ga-3">
            <router-link v-for="entry in drillsOf(item, data.drills)" :key="entry.drill.report" :to="drillTarget(entry.drill.report, entry.parent)">{{ entry.drill.label }}</router-link>
          </span>
        </template>
        <template #bottom>
          <div v-if="data.total > 0" class="foot">
            <span role="status">{{ t('list.range', rangeText) }}</span>
            <v-spacer />
            <v-select
              v-if="data.total > PAGE_SIZES[0]"
              :model-value="state.limit"
              :items="[...PAGE_SIZES] as number[]"
              :label="t('list.perPage')"
              density="compact"
              hide-details
              class="foot__size"
              @update:model-value="go({ limit: $event ?? PAGE_SIZES[0], page: 1 })"
            />
            <template v-if="lastPage > 1">
              <v-btn variant="outlined" size="small" :prepend-icon="mdiChevronLeft" :disabled="state.page <= 1" @click="go({ page: state.page - 1 })">{{ t('list.previous') }}</v-btn>
              <v-btn variant="outlined" size="small" :append-icon="mdiChevronRight" :disabled="state.page >= lastPage" @click="go({ page: state.page + 1 })">{{ t('list.next') }}</v-btn>
            </template>
          </div>
        </template>
      </v-data-table-server>
    </v-card>

    <details v-if="explained.length > 0 || data.report.note" class="mt-4">
      <summary>{{ t('reports.columns') }}</summary>
      <dl class="explained text-body-2">
        <template v-for="column in explained" :key="column.name">
          <dt>{{ column.label }}</dt>
          <dd>{{ column.help }}</dd>
        </template>
        <template v-if="data.report.note">
          <dt>{{ t('reports.note') }}</dt>
          <dd>{{ data.report.note }}</dd>
        </template>
      </dl>
    </details>
  </template>
</template>

<style scoped>
.filters {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 16px;
}
.filters > .v-btn {
  --v-btn-height: 40px;
}
.filters__field {
  display: flex;
  align-items: flex-start;
  gap: 4px;
}
.filters__field--grow {
  flex: 1 1 260px;
  max-width: 420px;
}
.filters__field--grow > :first-child {
  flex: 1 1 auto;
  min-width: 0;
}
.filters__amount {
  min-width: 140px;
}
.filters__search {
  flex: 0 1 260px;
  min-width: 200px;
}
@media (max-width: 759.98px) {
  /* one field below the other, the info symbols in one column */
  .filters__field {
    flex: 1 1 100%;
    max-width: none;
  }
  .filters__search {
    flex: 1 1 100%;
  }
  .filters__field > :first-child {
    flex: 1 1 auto;
    min-width: 0;
  }
  .filters > .v-btn {
    --v-btn-height: 48px;
    flex: 1 1 100%;
  }
  .table--empty :deep(thead:has(.v-data-table__td-sort-select)) {
    display: none;
  }
}
.figures {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(180px, 100%), 1fr));
  gap: 16px;
}
.figures__card {
  padding: 16px;
  overflow: visible;
}
.figures dt {
  display: flex;
  align-items: center;
  justify-content: space-between;
  min-height: 36px;
}
.figures dd {
  margin: 0;
  font-family: var(--v-font-heading, inherit);
  font-size: 1.5rem;
  font-weight: 700;
  line-height: 1.75rem;
}
.measure {
  max-width: 320px;
}
.path {
  list-style: none;
  padding: 0;
  display: flex;
  flex-wrap: wrap;
}
.path li + li::before {
  content: '/';
  margin: 0 8px;
}
.table :deep(th) {
  white-space: nowrap;
}
.table :deep(td) {
  font-variant-numeric: tabular-nums;
}
.address {
  overflow-wrap: anywhere;
}
.foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 10px 16px;
}
.foot__size {
  flex: 0 0 140px;
}
.explained dt {
  margin-top: 8px;
  font-weight: 700;
}
.explained dd {
  margin: 0;
}
summary {
  cursor: pointer;
}
</style>
