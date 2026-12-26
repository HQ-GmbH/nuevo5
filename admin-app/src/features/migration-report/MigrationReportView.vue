<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Report after the change from Shopware 5 (docs/backend/migration-report.md). Only reads; the shops are opened by the
// server in a second request because that can take a while.
import { mdiAlertCircleOutline, mdiCheckCircle, mdiInformationOutline } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RouteLocationRaw } from 'vue-router';
import { ApiError } from '../../api/client';
import type { MigrationFigure, MigrationFinding, MigrationPlugin, MigrationReport, MigrationShop } from '../../api/types/migration-report';
import PageHeader from '../../components/PageHeader.vue';
import { problemKey } from '../../composables/useSave';
import { formatDateTime, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';

const { t, te } = useI18n();
const session = useSessionStore();

const report = ref<MigrationReport | null>(null);
const shops = ref<MigrationShop[] | null>(null);
const loading = ref(false);
const checking = ref(false);
const error = ref<string | null>(null);
const shopError = ref<string | null>(null);
const message = ref<string | null>(null);

const ORDER = ['no_article', 'no_shipping', 'no_payment', 'payment_without_plugin', 'payment_unclear'];
const orderFindings = computed(() => (report.value?.findings ?? []).filter(({ code }) => ORDER.includes(code)));
const openFindings = computed(() => (report.value?.findings ?? []).filter(({ code }) => !ORDER.includes(code)));
const allSame = computed(() => (report.value?.figures ?? []).every(({ result }) => result === 'same' || result === 'more'));

const next = computed(() => [
  { key: 'checks', to: { name: 'system-checks' }, show: session.can('systeminfo', 'read') },
  { key: 'setup', to: { name: 'setup-checklist' }, show: true },
  { key: 'themes', to: { name: 'shop-themes' }, show: session.can('theme', 'read') },
].filter(({ show }) => show));

/** Page that helps with a finding */
function pageOf({ code }: MigrationFinding): { key: string; to: RouteLocationRaw } | null {
  if (code === 'no_shipping' && session.can('shipping', 'read')) {
    return { key: 'shipping', to: { name: 'shipping-methods' } };
  }

  return ['no_payment', 'payment_without_plugin', 'payment_unclear'].includes(code) && session.can('payment', 'read') ? { key: 'payment', to: { name: 'payment-methods' } } : null;
}

function text(prefix: string, code: string): string {
  const name = `migrationReport.${prefix}.${code}`;

  return te(name) ? t(name) : code;
}

/** Totals have decimals, counts do not */
function amount({ key }: MigrationFigure, value: string | null): string {
  return value === null ? t('migrationReport.figures.unknown') : formatNumber(Number(value), key === 'prices' || key === 'order_total' ? 2 : 0);
}

function facts(plugin: MigrationPlugin): string {
  return [
    ...(plugin.version !== '' ? [t('migrationReport.plugins.version', { version: plugin.version })] : []),
    ...(plugin.outcome !== null ? [t(`migrationReport.plugins.outcome.${plugin.outcome}`)] : []),
    ...(plugin.license ? [t('migrationReport.plugins.license', { license: plugin.license })] : []),
    ...(report.value?.migration && plugin.active ? [t('migrationReport.plugins.active')] : []),
    ...(plugin.installed ? [] : [t('migrationReport.plugins.removed')]),
  ].join(' · ');
}

const failure = (e: unknown): string => t(e instanceof ApiError ? problemKey(e.problem) : 'migrationReport.loadFailed');

async function checkShops(): Promise<void> {
  checking.value = true;
  try {
    shops.value = (await session.api().post<{ shops: MigrationShop[] }>('/migration-report/shops/check', {})).shops;
    shopError.value = null;
  } catch (e) {
    shopError.value = failure(e);
  } finally {
    checking.value = false;
  }
}

async function load(announce = false): Promise<void> {
  if (loading.value || checking.value) {
    return;
  }
  loading.value = true;
  message.value = null;
  try {
    report.value = await session.api().get<MigrationReport>('/migration-report');
    error.value = null;
  } catch (e) {
    error.value = failure(e);
  } finally {
    loading.value = false;
  }
  await checkShops();
  message.value = announce && error.value === null && shopError.value === null ? t('migrationReport.refreshed') : null;
}

onMounted(() => load());
</script>

<template>
  <PageHeader :title="t('migrationReport.title')" :subtitle="t('migrationReport.subtitle')">
    <template #actions>
      <v-btn variant="tonal" :loading="loading || checking" @click="load(true)">{{ t('migrationReport.refresh') }}</v-btn>
    </template>
  </PageHeader>
  <div class="page">
    <v-progress-linear v-if="loading && report === null" indeterminate class="mb-4" :aria-label="t('migrationReport.loading')" />
    <v-alert v-if="error" type="error" variant="tonal" role="alert" class="mb-4">
      {{ error }}
      <v-btn size="small" variant="text" @click="load()">{{ t('migrationReport.retry') }}</v-btn>
    </v-alert>
    <v-alert v-if="message" type="success" variant="tonal" density="compact" role="status" class="mb-4">{{ message }}</v-alert>

    <template v-if="report">
      <p v-if="report.migration" class="mb-6">{{ t('migrationReport.migration', { date: formatDateTime(report.migration.startedAt), version: report.migration.version ?? '' }) }}</p>
      <v-alert v-else type="info" variant="tonal" class="mb-6">{{ t('migrationReport.withoutAssistant') }}</v-alert>

      <section class="mb-6" aria-labelledby="migration-shops" :aria-busy="checking">
        <h2 id="migration-shops" class="mb-3">{{ t('migrationReport.shops.title') }}</h2>
        <v-progress-linear v-if="checking && shops === null" indeterminate :aria-label="t('migrationReport.shops.checking')" />
        <v-alert v-if="shopError" type="error" variant="tonal" role="alert">{{ shopError }}</v-alert>
        <p v-if="shops && shops.length === 0">{{ t('migrationReport.shops.none') }}</p>
        <ul v-if="shops && shops.length > 0" class="rows">
          <li v-for="shop in shops" :key="shop.id">
            <v-icon :icon="shop.problem === null && shop.theme !== false ? mdiCheckCircle : mdiAlertCircleOutline" :color="shop.problem === null && shop.theme !== false ? 'success' : 'warning'" role="img" :aria-label="t(shop.problem === null && shop.theme !== false ? 'migrationReport.ok' : 'migrationReport.problem')" />
            <div class="rows__text">
              <strong>{{ shop.name }}</strong>
              <div>{{ shop.problem === null ? t('migrationReport.shops.reached') : text('shops.problem', shop.problem) }}</div>
              <div class="text-body-2">{{ t(shop.theme === null ? 'migrationReport.shops.languageShop' : shop.theme ? 'migrationReport.shops.theme' : 'migrationReport.shops.noTheme') }}</div>
            </div>
            <v-btn size="small" variant="text" :href="shop.url" target="_blank" rel="noopener" :aria-label="t('migrationReport.shops.openName', { name: shop.name })">{{ t('migrationReport.shops.open') }}</v-btn>
          </li>
        </ul>
      </section>

      <section class="mb-6" aria-labelledby="migration-order">
        <h2 id="migration-order" class="mb-3">{{ t('migrationReport.order.title') }}</h2>
        <ul class="rows">
          <li v-if="orderFindings.length === 0">
            <v-icon :icon="mdiCheckCircle" color="success" role="img" :aria-label="t('migrationReport.ok')" />
            <div class="rows__text">{{ t('migrationReport.order.ready') }}</div>
          </li>
          <li v-for="finding in orderFindings" :key="finding.code">
            <v-icon :icon="mdiAlertCircleOutline" color="warning" role="img" :aria-label="t('migrationReport.problem')" />
            <div class="rows__text">
              {{ text('finding', finding.code) }}
              <ul v-if="finding.names.length > 0" class="names"><li v-for="name in finding.names" :key="name">{{ name }}</li></ul>
            </div>
            <v-btn v-if="pageOf(finding)" size="small" variant="text" :to="pageOf(finding)!.to">{{ t(`migrationReport.page.${pageOf(finding)!.key}`) }}</v-btn>
          </li>
          <li v-if="report.migration">
            <v-icon :icon="report.orders > 0 ? mdiCheckCircle : mdiInformationOutline" :color="report.orders > 0 ? 'success' : undefined" role="img" :aria-label="t(report.orders > 0 ? 'migrationReport.ok' : 'migrationReport.hint')" />
            <div class="rows__text">{{ report.orders > 0 ? t('migrationReport.order.done', { count: formatNumber(report.orders, 0) }, report.orders) : t('migrationReport.order.test') }}</div>
          </li>
        </ul>
      </section>

      <section class="mb-6" aria-labelledby="migration-plugins">
        <h2 id="migration-plugins" class="mb-3">{{ t('migrationReport.plugins.title') }}</h2>
        <p v-if="report.plugins.length === 0">{{ t(report.migration ? 'migrationReport.plugins.none' : 'migrationReport.plugins.noneInactive') }}</p>
        <template v-else>
          <p>{{ t(report.migration ? 'migrationReport.plugins.intro' : 'migrationReport.plugins.introInactive') }}</p>
          <ul class="rows">
            <li v-for="plugin in report.plugins" :key="plugin.name">
              <div class="rows__text">
                <strong>{{ plugin.label }}</strong>
                <div class="text-body-2">{{ facts(plugin) }}</div>
                <details v-if="plugin.reasons.length > 0">
                  <summary>{{ t('migrationReport.plugins.reasons') }}</summary>
                  <ul class="names" lang="de"><li v-for="reason in plugin.reasons" :key="reason">{{ reason }}</li></ul>
                </details>
              </div>
            </li>
          </ul>
          <v-btn v-if="session.can('pluginmanager', 'read')" class="mt-3" size="small" variant="tonal" :to="{ name: 'plugins' }">{{ t('migrationReport.plugins.page') }}</v-btn>
        </template>
      </section>

      <section v-if="report.figures.length > 0" class="mb-6" aria-labelledby="migration-figures">
        <h2 id="migration-figures" class="mb-3">{{ t('migrationReport.figures.title') }}</h2>
        <p>{{ t(allSame ? 'migrationReport.figures.allSame' : 'migrationReport.figures.differ') }}</p>
        <v-table density="compact">
          <caption class="d-sr-only">{{ t('migrationReport.figures.caption') }}</caption>
          <thead>
            <tr>
              <th scope="col">{{ t('migrationReport.figures.what') }}</th>
              <th scope="col" class="text-end">{{ t('migrationReport.figures.before') }}</th>
              <th scope="col" class="text-end">{{ t('migrationReport.figures.after') }}</th>
              <th scope="col">{{ t('migrationReport.figures.result') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="figure in report.figures" :key="figure.key">
              <th scope="row">{{ text('figures.keys', figure.key) }}</th>
              <td class="text-end">{{ amount(figure, figure.before) }}</td>
              <td class="text-end">{{ amount(figure, figure.after) }}</td>
              <td :class="{ 'font-weight-bold': figure.result === 'different' }">{{ t(`migrationReport.figures.results.${figure.result}`) }}</td>
            </tr>
          </tbody>
        </v-table>
      </section>

      <section v-if="report.coreFiles.length > 0" class="mb-6" aria-labelledby="migration-core">
        <h2 id="migration-core" class="mb-3">{{ t('migrationReport.core.title') }}</h2>
        <p>{{ t('migrationReport.core.text') }}</p>
        <details>
          <summary>{{ t('migrationReport.core.files', { count: formatNumber(report.coreFiles.length, 0) }, report.coreFiles.length) }}</summary>
          <ul class="names"><li v-for="file in report.coreFiles" :key="file"><code>{{ file }}</code></li></ul>
        </details>
      </section>

      <section class="mb-6" aria-labelledby="migration-open">
        <h2 id="migration-open" class="mb-3">{{ t('migrationReport.open') }}</h2>
        <p v-if="openFindings.length === 0 && report.notes.length === 0">{{ t('migrationReport.nothingOpen') }}</p>
        <ul class="rows">
          <li v-for="finding in openFindings" :key="finding.code">
            <v-icon :icon="mdiInformationOutline" role="img" :aria-label="t('migrationReport.hint')" />
            <div class="rows__text">
              {{ text('finding', finding.code) }}
              <ul class="names"><li v-for="name in finding.names" :key="name"><code>{{ name }}</code></li></ul>
            </div>
          </li>
        </ul>
        <template v-if="report.notes.length > 0">
          <h3 class="mt-4 mb-2">{{ t('migrationReport.notes') }}</h3>
          <ul class="names" lang="de"><li v-for="note in report.notes" :key="note">{{ note }}</li></ul>
        </template>
      </section>

      <section aria-labelledby="migration-next">
        <h2 id="migration-next" class="mb-3">{{ t('migrationReport.next.title') }}</h2>
        <ul class="rows">
          <li v-for="page in next" :key="page.key">
            <div class="rows__text">{{ t(`migrationReport.next.${page.key}`) }}</div>
            <v-btn size="small" variant="text" :to="page.to">{{ t(`migrationReport.page.${page.key}`) }}</v-btn>
          </li>
        </ul>
      </section>
    </template>
  </div>
</template>

<style scoped>
.page {
  max-width: 860px;
}
.rows {
  list-style: none;
  padding: 0;
}
.rows > li {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 8px 12px;
  padding: 10px 0;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.rows__text {
  flex: 1 1 200px;
  min-width: 0;
  overflow-wrap: anywhere;
}
.names {
  padding-inline-start: 1.25rem;
  overflow-wrap: anywhere;
}
</style>
