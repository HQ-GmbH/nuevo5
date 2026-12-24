<!-- SPDX-License-Identifier: MIT-0 -->
<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useSdk } from './sdk';
import type { TableEntry } from './types';

const sdk = useSdk();
const { PageHeader, ErrorMessage } = sdk.ui;
const canUpdate = sdk.can('acme_size_advisor', 'update');
const tables = ref<TableEntry[] | null>(null);
const secret = ref('');
// apiUrl() starts with a slash, the other system needs the whole address
const hookUrl = new URL(sdk.apiUrl(`${sdk.apiBase}/hooks/tables`), window.location.href).href;
const error = ref<unknown>(null);

async function load(): Promise<void> {
  error.value = null;
  try {
    tables.value = (await sdk.api.get<{ data: TableEntry[] }>(`${sdk.apiBase}/tables`)).data;
  } catch (problem) {
    error.value = problem;
  }
}

/** The backend asks for the password first */
async function showSecret(): Promise<void> {
  error.value = null;
  try {
    secret.value = (await sdk.api.post<{ secret: string }>(`${sdk.apiBase}/secret`)).secret;
  } catch (problem) {
    error.value = problem;
  }
}

onMounted(load);
</script>

<template>
  <div>
    <PageHeader :title="sdk.t('title')" :subtitle="sdk.t('hint')">
      <template #actions>
        <v-btn v-if="canUpdate" color="primary" :to="sdk.pageLink('table-new')">{{ sdk.t('add') }}</v-btn>
      </template>
    </PageHeader>
    <ErrorMessage v-if="error" :error="error" @retry="load" />
    <v-card v-if="tables">
      <v-card-text v-if="tables.length === 0">{{ sdk.t('empty') }}</v-card-text>
      <v-table v-else>
        <thead>
          <tr>
            <th scope="col">{{ sdk.t('name') }}</th>
            <th scope="col" class="text-end">{{ sdk.t('rows') }}</th>
            <th scope="col" class="text-end">{{ sdk.t('articles') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="table in tables" :key="table.id">
            <td>
              <router-link v-if="canUpdate" :to="sdk.pageLink('table', { id: String(table.id) })">{{ table.name }}</router-link>
              <template v-else>{{ table.name }}</template>
            </td>
            <td class="text-end">{{ table.rows }}</td>
            <td class="text-end">{{ table.articles }}</td>
          </tr>
        </tbody>
      </v-table>
    </v-card>
    <div v-if="canUpdate" class="mt-4">
      <v-btn v-if="!secret" variant="text" @click="showSecret">{{ sdk.t('secret') }}</v-btn>
      <p v-else role="status">
        {{ sdk.t('secretText', { url: hookUrl }) }}
        <code class="acme-size-advisor-secret">{{ secret }}</code>
      </p>
    </div>
  </div>
</template>
