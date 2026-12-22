<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Emergency page: opens without the menu and without GET /me, because a plugin can stop every other request. Only uses
// /plugin-rescue, which the server answers without the code of third-party plugins (docs/backend/plugin-management.md).
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { RescuePlugin } from '../../api/types/plugins';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';

const COMMAND = 'php bin/console nuevo5:plugin:rescue';

const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const ask = useConfirm();

const plugins = ref<RescuePlugin[] | null>(null);
const error = ref<string | null>(null);
const signedOut = ref(false);
const message = ref<string | null>(null);
const busy = ref<string | null>(null);
/** Whether the shop answers normal requests */
const works = ref<boolean | null>(null);
const running = computed(() => (plugins.value ?? []).filter((plugin) => plugin.active || plugin.filesPresent));

onMounted(load);

function text(problem: unknown): string {
  if (problem instanceof ApiError && problem.problem.code === 'not_writable') {
    return t('pluginProblem.not_writable');
  }

  return t(problem instanceof ApiError ? problemKey(problem.problem) : 'save.failed');
}

async function load(): Promise<void> {
  try {
    const answer = await session.api().get<{ csrfToken: string | null; plugins: RescuePlugin[] }>('/plugin-rescue');
    session.api().setCsrfToken(answer.csrfToken);
    plugins.value = answer.plugins;
    works.value = await session.api().get('/me').then(() => true, () => false);
    error.value = null;
  } catch (problem) {
    signedOut.value = problem instanceof ApiError && problem.status === 401;
    error.value = signedOut.value ? t('pluginRescue.signedOut') : problem instanceof ApiError && problem.status >= 500 ? t('pluginRescue.serverError') : text(problem);
  }
}

async function act(plugin: RescuePlugin, action: 'deactivate' | 'withdraw'): Promise<void> {
  if (action === 'withdraw' && !await ask({
    title: t('pluginRescue.withdrawTitle', { label: plugin.label }),
    text: plugin.previousVersion !== null ? t('pluginRescue.restoreText', { version: plugin.previousVersion || '–' }) : t('pluginRescue.moveText'),
    confirmLabel: t('pluginRescue.withdraw'),
    danger: true,
  })) {
    return;
  }
  busy.value = `${action}-${plugin.name}`;
  message.value = null;
  try {
    const { result } = await session.api().post<{ result: 'deactivated' | 'restored' | 'moved' }>(`/plugin-rescue/${encodeURIComponent(plugin.name)}/${action}`);
    await load();
    message.value = t(`pluginRescue.result.${result}`, { label: plugin.label });
  } catch (problem) {
    error.value = text(problem);
  } finally {
    busy.value = null;
  }
}

/** The menu and the rights of the user have to be loaded from the start. */
function leave(): void {
  window.location.assign(router.resolve({ name: 'plugins' }).href);
}
</script>

<template>
  <v-main id="main">
    <v-container class="page">
      <h1 class="text-h5 mb-2">{{ t('pluginRescue.title') }}</h1>
      <p class="mb-4">{{ t('pluginRescue.intro') }}</p>
      <v-alert v-if="error" type="error" variant="tonal" class="mb-4" role="alert">
        <p>{{ error }}</p>
        <v-btn v-if="signedOut" class="mt-2" size="small" variant="tonal" :to="{ name: 'login' }">{{ t('pluginRescue.signIn') }}</v-btn>
      </v-alert>
      <v-alert v-if="message" type="success" variant="tonal" class="mb-4" role="status">{{ message }}</v-alert>
      <v-alert v-if="works !== null" :type="works ? 'success' : 'warning'" variant="tonal" class="mb-4">
        <p>{{ t(works ? 'pluginRescue.works' : 'pluginRescue.broken') }}</p>
        <v-btn v-if="works" class="mt-2" size="small" color="primary" variant="flat" @click="leave">{{ t('pluginRescue.leave') }}</v-btn>
      </v-alert>

      <v-card v-if="plugins" tag="section" class="mb-4">
        <v-card-title tag="h2" class="text-wrap">{{ t('pluginRescue.list') }}</v-card-title>
        <v-card-text>
          <p>{{ t('pluginRescue.steps') }}</p>
          <p v-if="running.length === 0" class="mt-3">{{ t('pluginRescue.none') }}</p>
          <ul class="plugins">
            <li v-for="plugin in running" :key="plugin.name" class="py-3">
              <h3 class="text-subtitle-1">{{ plugin.label }}</h3>
              <p class="text-body-2">
                {{ t(plugin.active ? 'plugins.active' : plugin.installed ? 'plugins.inactive' : 'plugins.notInstalled') }}
                · {{ plugin.name }}<template v-if="plugin.version">{{ ' ' }}{{ plugin.version }}</template>
                <template v-if="plugin.changedAt">{{ ' ' }}· {{ t('pluginRescue.changedAt', { date: formatDateTime(plugin.changedAt, locale) }) }}</template>
              </p>
              <div class="d-flex flex-wrap ga-2 mt-2">
                <v-btn v-if="plugin.active" size="small" color="primary" variant="flat" :loading="busy === `deactivate-${plugin.name}`" :disabled="busy !== null" :aria-label="t('pluginRescue.switchOffName', { name: plugin.label })" @click="act(plugin, 'deactivate')">{{ t('pluginManage.action.deactivate') }}</v-btn>
                <v-btn v-if="plugin.filesPresent && plugin.writable" size="small" variant="tonal" color="error" :loading="busy === `withdraw-${plugin.name}`" :disabled="busy !== null" :aria-label="t('pluginRescue.withdrawName', { name: plugin.label })" @click="act(plugin, 'withdraw')">{{ t('pluginRescue.withdraw') }}</v-btn>
              </div>
            </li>
          </ul>
        </v-card-text>
      </v-card>

      <v-card tag="section" variant="outlined">
        <v-card-title tag="h2" class="text-wrap">{{ t('pluginRescue.consoleTitle') }}</v-card-title>
        <v-card-text>
          <p>{{ t('pluginRescue.consoleText') }}</p>
          <pre class="mt-2"><code>{{ COMMAND }}
{{ COMMAND }} --help</code></pre>
        </v-card-text>
      </v-card>
    </v-container>
  </v-main>
</template>

<style scoped>
.page {
  max-width: 960px;
}
.plugins {
  list-style: none;
  padding: 0;
}
.plugins li + li {
  border-top: 1px solid rgba(0, 0, 0, 0.12);
}
pre {
  white-space: pre-wrap;
}
</style>
