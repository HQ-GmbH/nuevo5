<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Entries of the DATEV protocol: changed settings, final exports, downloads, reversals, confirmations of the import.
import { useI18n } from 'vue-i18n';
import { type DatevLogEntry, messageText, userLabel } from './datev';
import { formatDateTime } from '../../format';

defineProps<{
  entries: DatevLogEntry[];
  /** Link to the proof of the export */
  links?: boolean;
}>();

const { t, te, locale } = useI18n();
</script>

<template>
  <p class="text-body-2">{{ t('datev.proof.logHelp') }}</p>
  <p v-if="entries.length === 0">{{ t('datev.proof.logEmpty') }}</p>
  <v-table v-else density="compact">
    <thead>
      <tr>
        <th scope="col">{{ t('datev.proof.time') }}</th>
        <th scope="col">{{ t('datev.proof.action') }}</th>
        <th scope="col">{{ t('datev.proof.details') }}</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="entry in entries" :key="entry.id">
        <td>{{ formatDateTime(entry.createdAt, locale) }}<br /><span class="text-caption">{{ userLabel(entry.userName, t) }}</span></td>
        <td>
          {{ te(`datev.proof.actions.${entry.action}`) ? t(`datev.proof.actions.${entry.action}`) : entry.action }}
          <router-link v-if="links && entry.exportId" :to="{ name: 'datev-export-detail', params: { id: entry.exportId } }">#{{ entry.exportId }}</router-link>
        </td>
        <td class="text-caption details">{{ messageText(entry.message, entry.details, locale, t, te) }}</td>
      </tr>
    </tbody>
  </v-table>
</template>

<style scoped>
.details {
  min-width: 200px;
  overflow-wrap: anywhere;
  white-space: pre-line;
}
</style>
