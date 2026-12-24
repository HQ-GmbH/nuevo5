<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Import of a shopping world in four steps: file, result of the check, place and shops, progress and result.
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError, type Problem } from '../../api/client';
import type { EmotionImport, EmotionImportStart, RunningImport } from '../../api/types/emotion-transfer';
import PageHeader from '../../components/PageHeader.vue';
import RunProgress from '../../components/RunProgress.vue';
import { useConfirm } from '../../composables/confirm';
import { shopTitleOf, useShops } from '../../composables/useShops';
import { focusFirstError, focusIfLost } from '../../focus';
import { formatDateTime, formatFileSize } from '../../format';
import { recordFromQuery } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import TargetFields from './TargetFields.vue';
import { doubleShops, missingPlugins, suggestedShops, type Target, transferProblem } from './transfer';
import TransferWarnings from './TransferWarnings.vue';

const MAX_BYTES = 100 * 1024 * 1024;

const { t, locale } = useI18n();
useShops();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const ask = useConfirm();

const file = ref<File | null>(null);
const run = shallowRef<EmotionImport | null>(null);
const target = ref<Target>({ name: '', landingPage: false, categoryIds: [], shopIds: [] });
const chosen = ref<Record<string, number | null>>({});
const errors = ref<Partial<Record<keyof Target, string>>>({});
const problem = ref<string | null>(null);
const busy = ref<'check' | 'start' | 'other' | null>(null);

const resultHeading = ref<{ $el: HTMLElement } | null>(null);
const form = ref<{ $el: HTMLElement } | null>(null);
const fileField = ref<{ $el: HTMLElement } | null>(null);
const progress = ref<{ reload: () => Promise<void> } | null>(null);

const canCreate = computed(() => session.can('emotion', 'create'));
const tooLarge = computed(() => file.value !== null && file.value.size > MAX_BYTES);
const double = computed(() => doubleShops(chosen.value));
const missing = computed(() => run.value?.warnings.some(({ code }) => code === 'asset_missing') === true);
const plugins = computed(() => missingPlugins(run.value?.plugins ?? []));
const shopItems = computed(() => [{ value: null, title: t('emotionTransfer.import.skip') }, ...(run.value?.shops ?? []).map(({ id, name, locale: language }) => ({ value: id, title: shopTitleOf({ id, name: `${name} (${language})` }) }))]);

async function attempt(kind: 'check' | 'start' | 'other', action: () => Promise<void>): Promise<void> {
  if (busy.value !== null) {
    return;
  }
  busy.value = kind;
  problem.value = null;
  try {
    await action();
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    showProblem(error.problem);
  } finally {
    busy.value = null;
  }
}

function showProblem(failure: Problem): void {
  const own = Object.fromEntries((failure.errors ?? []).filter(({ field }) => /^(name|categoryIds|shopIds)/.test(field)).map(({ field, code }) => [field.split('.')[0], t(code === 'characters' ? 'form.error.characters' : 'emotionTransfer.target.invalid')]));
  errors.value = own;
  problem.value = t(...transferProblem(failure));
  if (Object.keys(own).length > 0) {
    void focusFirstError(() => form.value?.$el ?? null);
  }
}

async function show(next: EmotionImport): Promise<void> {
  const other = run.value?.id !== next.id;
  run.value = next;
  if (other) {
    target.value = { name: next.name, landingPage: next.landingPage ?? false, categoryIds: [], shopIds: [] };
    chosen.value = suggestedShops(next);
    errors.value = {};
    // after a reload of the page the import is still there
    await router.replace({ query: { id: String(next.id) } });
  }
}

// Own imports in the background, e.g. after leaving the page

const running = shallowRef<RunningImport[]>([]);
async function loadRunning(): Promise<void> {
  try {
    running.value = (await session.api().get<{ data: RunningImport[] }>('/emotion-imports')).data;
  } catch (error) {
    // only a shortcut: a new file can be imported without it
    if (!(error instanceof ApiError)) {
      throw error;
    }
  }
}
async function showRunning(id: number): Promise<void> {
  await attempt('other', async () => show(await session.api().get<EmotionImport>(`/emotion-imports/${id}`)));
}

onMounted(async () => {
  const id = recordFromQuery(route.query.id);
  if (id !== null && canCreate.value) {
    await showRunning(id);
  }
  if (canCreate.value && run.value === null) {
    await loadRunning();
  }
});

/** A checked file nobody imports; the server deletes it after a day anyway */
async function discard(): Promise<void> {
  const current = run.value;
  run.value = null;
  if (current?.status === 'checked') {
    await session.api().delete(`/emotion-imports/${current.id}`).catch(() => undefined);
  }
}
onBeforeUnmount(() => {
  if (busy.value === null) {
    void discard();
  }
});

async function check(): Promise<void> {
  const selected = file.value;
  if (selected === null || tooLarge.value) {
    return;
  }
  await attempt('check', async () => {
    await discard();
    const body = new FormData();
    body.append('file', selected);
    await show(await session.api().post<EmotionImport>('/emotion-imports', body));
  });
  // the form is gone, the result is below it
  if (run.value !== null) {
    await focusIfLost(() => resultHeading.value?.$el);
  }
}

async function another(): Promise<void> {
  await discard();
  file.value = null;
  problem.value = null;
  await router.replace({ query: {} });
  await loadRunning();
  await focusIfLost(() => fileField.value?.$el.querySelector<HTMLElement>('input'));
}

async function start(): Promise<void> {
  const current = run.value;
  if (current === null || current.startable !== true || double.value.length > 0) {
    return;
  }
  errors.value = target.value.name.trim() === '' ? { name: t('emotionTransfer.target.nameRequired') } : {};
  if (errors.value.name !== undefined) {
    void focusFirstError(() => form.value?.$el ?? null);
    return;
  }
  const { landingPage, categoryIds, shopIds } = target.value;
  const body: EmotionImportStart = { name: target.value.name.trim(), translationShops: chosen.value, landingPage, categoryIds: landingPage ? [] : categoryIds, shopIds: landingPage ? shopIds : [] };
  await attempt('start', async () => finished(await session.api().post<EmotionImport>(`/emotion-imports/${current.id}/start`, body)));
}

/** Without anything to read the page goes on to the designer by itself. */
async function finished(next: EmotionImport): Promise<void> {
  await show(next);
  if (next.status === 'done' && next.warnings.length === 0) {
    await toDesigner();
  }
}

async function refresh(): Promise<void> {
  const id = run.value?.id;
  await attempt('other', async () => finished(await session.api().get<EmotionImport>(`/emotion-imports/${id}`)));
}

async function toDesigner(): Promise<void> {
  if (run.value?.emotionId) {
    await router.push({ name: 'emotion-designer', params: { id: run.value.emotionId } });
  }
}

async function cancel(): Promise<void> {
  const current = run.value;
  if (current === null) {
    return;
  }
  if (!(await ask({ title: t('emotionTransfer.import.cancelTitle'), text: t('emotionTransfer.import.cancelText'), confirmLabel: t('emotionTransfer.import.cancel'), cancelLabel: t('emotionTransfer.import.goOn'), danger: true }))) {
    // shows "stop" again
    await progress.value?.reload();
    return;
  }
  await attempt('other', async () => {
    // it may be finished by now: then the shopping world is there, and nothing was cancelled
    const now = await session.api().get<EmotionImport>(`/emotion-imports/${current.id}`);
    if (now.status !== 'running') {
      await finished(now);
      return;
    }
    await session.api().delete(`/emotion-imports/${current.id}`);
    run.value = null;
    file.value = null;
    await router.replace({ query: {} });
    await loadRunning();
  });
  if (run.value?.status === 'running') {
    // refused: the import goes on, "stop" is possible again
    await progress.value?.reload();
  }
}
</script>

<template>
  <PageHeader :title="t('emotionTransfer.import.title')" :subtitle="t('emotionTransfer.import.intro')" preview :preview-label="t('page.newView')">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'emotions' }">{{ t('emotionTransfer.all') }}</v-btn>
    </template>
  </PageHeader>
  <div class="import-page">
    <v-alert v-if="!canCreate" type="info" color="primary" variant="tonal">{{ t('emotionTransfer.import.forbidden') }}</v-alert>
    <template v-else>
      <v-alert v-if="problem" type="error" variant="tonal" density="compact" class="mb-4" role="alert">{{ problem }}</v-alert>

      <v-card v-if="run === null && running.length > 0" tag="section" class="mb-4">
        <v-card-title tag="h2" class="text-wrap">{{ t('emotionTransfer.import.ownRunning') }}</v-card-title>
        <v-card-text>
          <ul class="import-running">
            <li v-for="item in running" :key="item.id">
              <span class="import-running__name">{{ item.name || item.fileName }}<span class="d-block text-body-2 text-medium-emphasis">{{ t('emotionTransfer.import.started', { time: formatDateTime(item.createdAt, locale), done: item.done, total: item.total }) }}</span></span>
              <v-btn variant="outlined" :disabled="busy !== null" :aria-label="t('emotionTransfer.import.showOne', { name: item.name || item.fileName })" @click="showRunning(item.id)">{{ t('emotionTransfer.import.show') }}</v-btn>
            </li>
          </ul>
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2" class="text-wrap">{{ t('emotionTransfer.import.step1') }}</v-card-title>
        <v-card-text>
          <template v-if="run">
            <p>{{ run.fileName }}</p>
            <v-btn v-if="run.status !== 'running'" class="mt-3" variant="outlined" :disabled="busy !== null" @click="another">{{ t('emotionTransfer.import.another') }}</v-btn>
          </template>
          <v-form v-else @submit.prevent="check">
            <v-file-input
              ref="fileField"
              v-model="file"
              accept=".zip,application/zip"
              prepend-icon=""
              :label="t('emotionTransfer.import.file')"
              :hint="t('emotionTransfer.import.fileHint', { size: formatFileSize(MAX_BYTES) })"
              persistent-hint
              :disabled="busy !== null"
              :error-messages="tooLarge ? [t('emotionTransfer.problem.size')] : []"
            />
            <v-btn type="submit" class="mt-4" color="primary" variant="flat" :disabled="file === null || tooLarge" :loading="busy === 'check'">{{ t('emotionTransfer.import.check') }}</v-btn>
          </v-form>
        </v-card-text>
      </v-card>

      <v-card v-if="run && run.status === 'checked'" tag="section" class="mb-4">
        <v-card-title ref="resultHeading" tag="h2" tabindex="-1" class="text-wrap">{{ t('emotionTransfer.import.step2') }}</v-card-title>
        <v-card-text>
          <v-table density="compact" class="import-table">
            <thead>
              <tr><th scope="col">{{ t('emotionTransfer.import.checked') }}</th><th scope="col">{{ t('emotionTransfer.import.result') }}</th></tr>
            </thead>
            <tbody>
              <tr><th scope="row">{{ t('emotionTransfer.import.fileRow') }}</th><td>{{ t('emotionTransfer.import.readable', { n: run.elementCount }, run.elementCount) }}</td></tr>
              <tr><th scope="row">{{ t('emotionTransfer.import.pictures') }}</th><td><p>{{ t('emotionTransfer.import.pictureCount', { n: run.assetCount ?? 0 }, run.assetCount ?? 0) }}</p><p v-if="missing">{{ t('emotionTransfer.import.pictureMissing') }}</p></td></tr>
              <tr>
                <th scope="row">{{ t('emotionTransfer.import.plugins') }}</th>
                <td>
                  <p v-if="plugins.length === 0 && (run.components?.missing.length ?? 0) === 0">{{ t('emotionTransfer.import.pluginsOk') }}</p>
                  <p v-for="plugin in plugins" :key="plugin.name">{{ t(`emotionTransfer.plugin.${plugin.status}`, { name: plugin.label, version: plugin.version ?? '' }) }}</p>
                  <p v-if="run.components && run.components.missing.length > 0">{{ t('emotionTransfer.import.components', { names: run.components.missing.join(', ') }) }}</p>
                </td>
              </tr>
            </tbody>
          </v-table>
          <v-alert v-if="!run.startable" type="error" variant="tonal" density="compact" class="mt-4">{{ t('emotionTransfer.import.blocked') }}</v-alert>
          <v-alert v-if="run.warnings.length > 0" type="warning" variant="tonal" density="compact" class="mt-4" :title="t('emotionTransfer.import.warnings')">
            <TransferWarnings :warnings="run.warnings" />
          </v-alert>
        </v-card-text>
      </v-card>

      <v-card v-if="run && run.status === 'checked' && run.startable" ref="form" tag="form" novalidate class="mb-4" @submit.prevent="start">
        <v-card-title tag="h2" class="text-wrap">{{ t(run.translations?.length ? 'emotionTransfer.import.step3' : 'emotionTransfer.import.step3Target') }}</v-card-title>
        <v-card-text>
          <TargetFields v-model="target" :errors="errors" :disabled="busy !== null" :category-hint="t('emotionTransfer.import.categoryHint')" />
          <template v-if="run.translations && run.translations.length > 0">
            <p class="mt-6 mb-3">{{ t('emotionTransfer.import.translations') }}</p>
            <v-select
              v-for="translation in run.translations"
              :key="translation.key"
              v-model="chosen[translation.key]"
              :items="shopItems"
              :label="t('emotionTransfer.import.translation', { shop: translation.shopName, locale: translation.locale })"
              :disabled="busy !== null"
              :error-messages="double.includes(translation.key) ? [t('emotionTransfer.import.double')] : []"
              class="mb-2"
            />
          </template>
          <p class="mt-2">{{ t('emotionTransfer.import.inactive') }}</p>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" :disabled="busy !== null" @click="another">{{ t('confirm.cancel') }}</v-btn>
          <v-btn type="submit" color="primary" variant="flat" :loading="busy === 'start'" :disabled="double.length > 0">{{ t('emotionTransfer.import.start') }}</v-btn>
        </v-card-actions>
      </v-card>

      <v-card v-if="run && run.status !== 'checked'" tag="section">
        <v-card-title tag="h2" class="text-wrap">{{ t('emotionTransfer.import.step4') }}</v-card-title>
        <v-card-text>
          <RunProgress v-if="run.status === 'running'" ref="progress" run-type="emotion_import" :run-id="run.id" :title="t('emotionTransfer.import.running')" stoppable @stop="cancel" @finished="refresh">
            <template #default="{ run: state }">
              <p>{{ state.done < run.elementCount ? t('emotionTransfer.import.element', { number: state.done + 1, count: run.elementCount }) : t('emotionTransfer.import.last') }}</p>
            </template>
          </RunProgress>
          <template v-else-if="run.status === 'done'">
            <v-alert type="success" variant="tonal" density="compact" role="status">{{ t('emotionTransfer.import.done', { name: run.name }) }}</v-alert>
            <v-alert v-if="run.warnings.length > 0" type="warning" variant="tonal" density="compact" class="mt-4" :title="t('emotionTransfer.import.warnings')">
              <TransferWarnings :warnings="run.warnings" />
            </v-alert>
            <v-btn class="mt-4" color="primary" variant="flat" @click="toDesigner">{{ t('emotionTransfer.toDesigner') }}</v-btn>
          </template>
          <v-alert v-else type="error" variant="tonal" density="compact" role="alert" :title="t('emotionTransfer.import.failed')">
            <p>{{ t(run.backgroundError === 'plugins_missing' ? 'emotionTransfer.import.blocked' : 'emotionTransfer.import.failedText') }}</p>
            <p v-if="run.mediaCount > 0">{{ t('emotionTransfer.import.failedMedia', { n: run.mediaCount }, run.mediaCount) }}</p>
          </v-alert>
        </v-card-text>
      </v-card>
    </template>
  </div>
</template>

<style scoped>
.import-page {
  max-width: 760px;
}
.import-running {
  display: grid;
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.import-running li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
}
.import-running__name {
  min-width: 0;
  overflow-wrap: anywhere;
}
.import-table th[scope='row'] {
  width: 120px;
  font-weight: 500;
  vertical-align: top;
}
.import-table :is(th, td) {
  height: auto !important;
  padding-block: 8px !important;
  vertical-align: top;
}
.import-table p {
  margin: 0;
}
</style>
