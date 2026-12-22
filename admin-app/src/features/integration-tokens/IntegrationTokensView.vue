<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Access tokens of integrations (C1d): list, create (token shown once), revoke.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { BackendRole, CreatedIntegrationToken, IntegrationToken } from '../../api/types/integration-tokens';
import { dateAfter, formatDateTime, tokenStatus } from './integrationTokens';
import { useSessionStore } from '../../stores/session';

const { t, locale } = useI18n();
const session = useSessionStore();

const tokens = ref<IntegrationToken[]>([]);
const roles = ref<BackendRole[]>([]);
const loading = ref(true);
const loadError = ref<string | null>(null);

const name = ref('');
const roleId = ref<number | null>(null);
const withExpiry = ref(true);
const expiresAt = ref(dateAfter(365));
const busy = ref(false);
const formError = ref<string | null>(null);

const created = ref<CreatedIntegrationToken | null>(null);
const copied = ref(false);
const revoking = ref<IntegrationToken | null>(null);

const roleItems = computed(() => roles.value.filter((role) => role.enabled).map((role) => ({ title: role.name, value: role.id, props: { disabled: role.editable === false, subtitle: role.editable === false ? t('tokens.roleExceeds') : undefined } })));
const selectedRoleIsAdmin = computed(() => roles.value.find((role) => role.id === roleId.value)?.admin === true);

function message(error: unknown): string {
  if (error instanceof ApiError && error.problem.code === 'password_cancelled') {
    return t('save.passwordCancelled');
  }
  if (error instanceof ApiError && error.problem.code === 'role_exceeds') {
    return t('tokens.roleExceeds');
  }
  if (error instanceof ApiError && error.problem.status === 403) {
    return t('tokens.forbidden');
  }

  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    const [tokenList, roleList] = await Promise.all([
      session.api().get<{ items: IntegrationToken[] }>('/integration-tokens'),
      session.api().get<{ items: BackendRole[] }>('/roles'),
    ]);
    tokens.value = tokenList.items;
    roles.value = roleList.items;
  } catch (error) {
    loadError.value = message(error);
  } finally {
    loading.value = false;
  }
}

async function create(): Promise<void> {
  formError.value = null;
  if (name.value.trim() === '' || roleId.value === null) {
    formError.value = t('tokens.required');
    return;
  }
  busy.value = true;
  try {
    created.value = await session.api().post<CreatedIntegrationToken>('/integration-tokens', {
      name: name.value.trim(),
      roleId: roleId.value,
      expiresAt: withExpiry.value ? expiresAt.value : null,
    });
    copied.value = false;
    name.value = '';
    await load();
  } catch (error) {
    formError.value = message(error);
  } finally {
    busy.value = false;
  }
}

async function copy(): Promise<void> {
  if (created.value !== null) {
    await navigator.clipboard.writeText(created.value.token).then(() => { copied.value = true; }, () => undefined);
  }
}

async function revoke(): Promise<void> {
  const token = revoking.value;
  revoking.value = null;
  if (token === null) {
    return;
  }
  try {
    await session.api().delete(`/integration-tokens/${token.id}`);
  } catch (error) {
    loadError.value = message(error);
  }
  await load();
}

onMounted(load);
</script>

<template>
  <h1 class="text-h4 mb-2">{{ t('tokens.title') }}</h1>
  <p class="mb-4">{{ t('tokens.intro') }}</p>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>

  <template v-if="!loadError || tokens.length > 0">
    <v-card class="mb-6" variant="outlined">
      <v-card-title><h2 class="text-h6">{{ t('tokens.create') }}</h2></v-card-title>
      <v-form @submit.prevent="create">
        <v-card-text>
          <v-alert v-if="formError" type="error" variant="tonal" class="mb-4" role="alert">{{ formError }}</v-alert>
          <v-text-field v-model="name" :label="t('tokens.name')" :hint="t('tokens.nameHint')" maxlength="100" required />
          <v-select v-model="roleId" :items="roleItems" :label="t('tokens.role')" required />
          <v-alert v-if="selectedRoleIsAdmin" type="warning" variant="tonal" class="mb-4">{{ t('tokens.adminWarning') }}</v-alert>
          <v-checkbox v-model="withExpiry" :label="t('tokens.withExpiry')" hide-details class="mb-2" />
          <v-text-field v-if="withExpiry" v-model="expiresAt" type="date" :label="t('tokens.expiresAt')" :min="dateAfter(1)" :max="dateAfter(731)" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn type="submit" color="primary" variant="flat" :loading="busy">{{ t('tokens.createButton') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>

    <v-progress-linear v-if="loading" indeterminate class="mb-2" />
    <v-table v-if="tokens.length > 0">
      <caption class="sr-only">{{ t('tokens.title') }}</caption>
      <thead>
        <tr>
          <th scope="col">{{ t('tokens.name') }}</th>
          <th scope="col">{{ t('tokens.prefix') }}</th>
          <th scope="col">{{ t('tokens.role') }}</th>
          <th scope="col">{{ t('tokens.expiresAt') }}</th>
          <th scope="col">{{ t('tokens.lastUsed') }}</th>
          <th scope="col">{{ t('tokens.status') }}</th>
          <th scope="col"><span class="sr-only">{{ t('tokens.actions') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="token in tokens" :key="token.id">
          <td>{{ token.name }}</td>
          <td><code>{{ token.prefix }}…</code></td>
          <td>{{ token.role.name ?? token.role.id }}</td>
          <td>{{ token.expiresAt ? formatDateTime(token.expiresAt, locale) : t('tokens.never') }}</td>
          <td>{{ formatDateTime(token.lastUsedAt, locale) }}</td>
          <td>{{ t(`tokens.state.${tokenStatus(token)}`) }}</td>
          <td class="text-right">
            <v-btn v-if="tokenStatus(token) !== 'revoked'" variant="text" color="error" size="small" @click="revoking = token">
              {{ t('tokens.revoke') }}
            </v-btn>
          </td>
        </tr>
      </tbody>
    </v-table>
    <p v-else-if="!loading">{{ t('tokens.empty') }}</p>
  </template>

  <v-dialog :model-value="created !== null" max-width="640" persistent>
    <v-card v-if="created">
      <v-card-title><h2 class="text-h6">{{ t('tokens.createdTitle') }}</h2></v-card-title>
      <v-card-text>
        <v-alert type="warning" variant="tonal" class="mb-4">{{ t('tokens.onlyOnce') }}</v-alert>
        <v-text-field :model-value="created.token" :label="t('tokens.token')" readonly class="token-field" @focus="($event.target as HTMLInputElement).select()" />
        <p class="text-body-2">{{ t('tokens.usage') }} <code>Authorization: Bearer …</code></p>
      </v-card-text>
      <v-card-actions>
        <v-btn variant="text" @click="copy">{{ copied ? t('tokens.copied') : t('tokens.copy') }}</v-btn>
        <v-spacer />
        <v-btn color="primary" variant="flat" @click="created = null">{{ t('tokens.done') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <v-dialog :model-value="revoking !== null" max-width="480" @update:model-value="revoking = null">
    <v-card v-if="revoking">
      <v-card-title><h2 class="text-h6">{{ t('tokens.revokeTitle') }}</h2></v-card-title>
      <v-card-text>{{ t('tokens.revokeText', { name: revoking.name }) }}</v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="revoking = null">{{ t('tokens.cancel') }}</v-btn>
        <v-btn color="error" variant="flat" @click="revoke">{{ t('tokens.revoke') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  white-space: nowrap;
}
.token-field :deep(input) {
  font-family: monospace;
}
</style>
