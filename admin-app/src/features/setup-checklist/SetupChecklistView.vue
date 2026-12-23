<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// What is still missing after the installation or the change to nuevo5 (docs/backend/setup-checklist.md). The state comes
// from the data of the shop, so the page has nothing to save but the items marked as not needed.
import { mdiAlertCircleOutline, mdiCheckCircle, mdiCircleOutline, mdiMinusCircleOutline } from '@mdi/js';
import { computed, nextTick, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { SetupChecklist, SetupFinding, SetupItem } from '../../api/types/setup-checklist';
import PageHeader from '../../components/PageHeader.vue';
import { problemKey } from '../../composables/useSave';
import { formatDateTime, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { itemPages, morePages, progress } from './setup';
import SkipDialog from './SkipDialog.vue';

const DEMO_COMMAND = 'php bin/console nuevo5:demodata:install';

const { t, te } = useI18n();
const session = useSessionStore();

const list = ref<SetupChecklist | null>(null);
const loading = ref(false);
const busy = ref(false);
const error = ref<string | null>(null);
const message = ref<string | null>(null);
const heading = ref<HTMLElement | null>(null);

const chosen = ref<SetupItem | null>(null);
const dialog = ref(false);
const dialogError = ref<string | null>(null);

const bar = computed(() => (list.value ? progress(list.value.counts) : null));
const open = computed(() => (list.value?.items ?? []).filter(({ status }) => status === 'open' || status === 'unknown'));
const done = computed(() => (list.value?.items ?? []).filter(({ status }) => status === 'done'));
const skipped = computed(() => (list.value?.items ?? []).filter(({ status }) => status === 'skipped'));
const more = computed(() => morePages(session.can));

function title(key: string): string {
  const name = `setupChecklist.items.${key}.title`;

  return te(name) ? t(name) : key;
}

function finding(item: SetupItem, { code, count }: SetupFinding): string {
  const name = `setupChecklist.items.${item.key}.finding.${code}`;

  return te(name) ? t(name, { count: formatNumber(count, 0) }, count) : code;
}

function enumerate(names: string[], total: number): string {
  const rest = total - names.length;

  return [names.join(', '), ...(rest > 0 ? [t('setupChecklist.moreFacts', { count: formatNumber(rest, 0) }, rest)] : [])].join(' ');
}

const facts = (item: SetupItem): string => enumerate(item.facts, item.factCount);
const affected = ({ shops, count }: SetupFinding): string => t('setupChecklist.affected', { shops: enumerate(shops, count) }, count);

const canSkip = (item: SetupItem): boolean => !item.restricted && session.can('config', 'update');

async function load(announce = false): Promise<void> {
  if (loading.value) {
    return;
  }
  loading.value = true;
  message.value = null;
  try {
    list.value = await session.api().get<SetupChecklist>('/setup-checklist');
    error.value = null;
    message.value = announce ? t('setupChecklist.refreshed') : null;
  } catch (e) {
    error.value = t(e instanceof ApiError ? problemKey(e.problem) : 'setupChecklist.loadFailed');
  } finally {
    loading.value = false;
  }
}

function ask(item: SetupItem): void {
  chosen.value = item;
  dialogError.value = null;
  dialog.value = true;
}

/** The button that was used is gone afterwards. */
function changed(answer: SetupChecklist, text: string): void {
  list.value = answer;
  error.value = null;
  message.value = text;
  void nextTick(() => heading.value?.focus());
}

async function skip(reason: string): Promise<void> {
  const item = chosen.value;
  if (item === null) {
    return;
  }
  busy.value = true;
  dialogError.value = null;
  try {
    const answer = await session.api().post<SetupChecklist>(`/setup-checklist/items/${item.key}/skip`, { reason });
    dialog.value = false;
    changed(answer, t('setupChecklist.skipDone', { name: title(item.key) }));
  } catch (e) {
    const code = e instanceof ApiError ? e.problem.errors?.find(({ field }) => field === 'reason')?.code : undefined;
    dialogError.value = code !== undefined && te(`form.error.${code}`) ? t(`form.error.${code}`) : t(e instanceof ApiError ? problemKey(e.problem) : 'save.failed');
  } finally {
    busy.value = false;
  }
}

async function restore(item: SetupItem): Promise<void> {
  busy.value = true;
  message.value = null;
  try {
    changed(await session.api().post<SetupChecklist>(`/setup-checklist/items/${item.key}/skip/delete`, {}), t('setupChecklist.restoreDone', { name: title(item.key) }));
  } catch (e) {
    error.value = t(e instanceof ApiError ? problemKey(e.problem) : 'save.failed');
  } finally {
    busy.value = false;
  }
}

onMounted(() => load());
</script>

<template>
  <PageHeader :title="t('setupChecklist.title')" :subtitle="t('setupChecklist.subtitle')">
    <template #actions>
      <v-btn variant="tonal" :loading="loading" @click="load(true)">{{ t('setupChecklist.refresh') }}</v-btn>
    </template>
  </PageHeader>
  <div class="page">
    <v-progress-linear v-if="loading && list === null" indeterminate class="mb-4" :aria-label="t('setupChecklist.loading')" />
    <v-alert v-if="error" type="error" variant="tonal" role="alert" class="mb-4">
      {{ error }}
      <v-btn size="small" variant="text" @click="load()">{{ t('setupChecklist.retry') }}</v-btn>
    </v-alert>
    <v-alert v-if="message" type="success" variant="tonal" density="compact" role="status" class="mb-4">{{ message }}</v-alert>

    <template v-if="list && bar">
      <section class="mb-6" :aria-busy="loading">
        <h2 ref="heading" tabindex="-1" class="progress-title mb-3">{{ t('setupChecklist.progress', { finished: formatNumber(bar.finished, 0), total: formatNumber(bar.total, 0) }) }}</h2>
        <v-progress-linear :model-value="bar.percent" :color="list.complete ? 'success' : 'primary'" height="8" rounded :aria-label="t('setupChecklist.title')" />
        <p v-if="list.complete" class="mt-3 mb-0">{{ t('setupChecklist.complete') }}</p>
        <p class="mt-3 mb-0 text-body-2">{{ t('setupChecklist.note') }}</p>
      </section>

      <section v-if="open.length > 0" class="mb-6" aria-labelledby="setup-open">
        <h2 id="setup-open" class="mb-3">{{ t('setupChecklist.open') }}</h2>
        <v-card v-for="item in open" :key="item.key" variant="outlined" class="mb-3">
          <v-card-title tag="h3" class="d-flex align-center text-wrap">
            <v-icon :icon="item.status === 'unknown' ? mdiAlertCircleOutline : mdiCircleOutline" class="me-2" aria-hidden="true" />
            {{ title(item.key) }}
          </v-card-title>
          <v-card-text>
            <p class="mb-2">{{ t(`setupChecklist.items.${item.key}.why`) }}</p>
            <p v-if="item.restricted" class="mb-0">{{ t('setupChecklist.restricted') }}</p>
            <p v-else-if="item.status === 'unknown'" class="mb-0">{{ t('setupChecklist.unknown') }}</p>
            <ul v-else class="findings">
              <li v-for="entry in item.findings" :key="entry.code">{{ finding(item, entry) }}<div v-if="entry.shops.length > 0" class="text-body-2">{{ affected(entry) }}</div></li>
            </ul>
          </v-card-text>
          <v-card-actions v-if="!item.restricted" class="flex-wrap px-4 pb-4 pt-0">
            <v-btn v-for="(page, index) in itemPages(item, session.can)" :key="page.page" :variant="index === 0 ? 'flat' : 'tonal'" :color="index === 0 ? 'primary' : undefined" :to="page.to">{{ t(`setupChecklist.page.${page.page}`) }}</v-btn>
            <v-btn v-if="canSkip(item)" variant="text" :disabled="busy" :aria-label="t('setupChecklist.skipItem', { name: title(item.key) })" @click="ask(item)">{{ t('setupChecklist.skip') }}</v-btn>
          </v-card-actions>
        </v-card>
      </section>

      <section v-if="skipped.length > 0" class="mb-6" aria-labelledby="setup-skipped">
        <h2 id="setup-skipped" class="mb-3">{{ t('setupChecklist.skipped') }}</h2>
        <ul class="rows">
          <li v-for="item in skipped" :key="item.key">
            <v-icon :icon="mdiMinusCircleOutline" aria-hidden="true" />
            <div class="rows__text">
              <strong>{{ title(item.key) }}</strong>
              <template v-if="item.skipped">
                <div class="reason">{{ item.skipped.reason }}</div>
                <div class="text-body-2">{{ item.skipped.user !== null ? t('setupChecklist.skippedBy', { user: item.skipped.user, date: formatDateTime(item.skipped.createdAt) }) : formatDateTime(item.skipped.createdAt) }}</div>
              </template>
              <div v-else class="text-body-2">{{ t('setupChecklist.restricted') }}</div>
            </div>
            <v-btn v-if="canSkip(item)" size="small" variant="tonal" :disabled="busy" :aria-label="t('setupChecklist.restoreItem', { name: title(item.key) })" @click="restore(item)">{{ t('setupChecklist.restore') }}</v-btn>
          </li>
        </ul>
      </section>

      <section v-if="done.length > 0" class="mb-6" aria-labelledby="setup-done">
        <h2 id="setup-done" class="mb-3">{{ t('setupChecklist.done') }}</h2>
        <ul class="rows">
          <li v-for="item in done" :key="item.key">
            <v-icon :icon="mdiCheckCircle" color="success" aria-hidden="true" />
            <div class="rows__text">
              <strong>{{ title(item.key) }}</strong>
              <div v-if="item.facts.length > 0" class="text-body-2">{{ facts(item) }}</div>
            </div>
            <v-btn v-for="page in itemPages(item, session.can)" :key="page.page" size="small" variant="text" :to="page.to">{{ t(`setupChecklist.page.${page.page}`) }}</v-btn>
          </li>
        </ul>
      </section>

      <section aria-labelledby="setup-more">
        <h2 id="setup-more" class="mb-3">{{ t('setupChecklist.more.title') }}</h2>
        <ul class="rows">
          <li v-for="page in more" :key="page.page">
            <div class="rows__text">{{ t(`setupChecklist.more.${page.page}`) }}</div>
            <v-btn size="small" variant="text" :to="page.to">{{ t(`setupChecklist.page.${page.page}`) }}</v-btn>
          </li>
          <li>
            <div class="rows__text">
              <strong>{{ t('setupChecklist.more.demoTitle') }}</strong>
              <div>{{ t('setupChecklist.more.demoText') }}</div>
              <code class="command">{{ DEMO_COMMAND }}</code>
            </div>
          </li>
        </ul>
      </section>
    </template>
  </div>
  <SkipDialog v-model:open="dialog" :name="chosen ? title(chosen.key) : ''" :busy="busy" :error="dialogError" @confirm="skip" />
</template>

<style scoped>
.page {
  max-width: 860px;
}
.progress-title:focus {
  outline: none;
}
.progress-title:focus-visible {
  outline: 2px solid currentColor;
  outline-offset: 2px;
}
.findings {
  padding-inline-start: 1.25rem;
}
.rows {
  list-style: none;
  padding: 0;
}
.rows li {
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
.reason {
  white-space: pre-line;
}
.command {
  display: inline-block;
  margin-top: 4px;
  overflow-wrap: anywhere;
}
</style>
