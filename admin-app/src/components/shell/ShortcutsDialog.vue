<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Overview of the keyboard shortcuts: how lists and dialogs work, and the shortcuts of the pages this role sees.
import { useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { returnFocus } from '../../focus';

defineProps<{ pages: ReadonlyArray<{ keys: string; label: string }> }>();
const open = defineModel<boolean>('open', { required: true });
returnFocus(open);
const { t } = useI18n();
const id = useId();
const general = [
  { keys: ['control', 'K'], text: 'search' },
  { keys: ['tab'], text: 'next' },
  { keys: ['enter'], text: 'open' },
  { keys: ['space'], text: 'choose' },
  { keys: ['escape'], text: 'leave' },
];
const keyText = (keys: readonly string[]): string => keys.map((key) => (key.length === 1 ? key : t(`shortcuts.${key}`))).join(' + ');
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable :aria-labelledby="`${id}-title`">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2">{{ t('shortcuts.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-4">{{ t('shortcuts.intro') }}</p>
        <template v-for="group in [{ key: 'general', rows: general.map((row) => ({ keys: keyText(row.keys), label: t(`shortcuts.${row.text}`) })) }, { key: 'pages', rows: pages }]" :key="group.key">
          <h3 :id="`${id}-${group.key}`" class="mb-2">{{ t(`shortcuts.${group.key}`) }}</h3>
          <v-table density="compact" class="mb-6">
            <thead><tr><th scope="col">{{ t('shortcuts.key') }}</th><th scope="col">{{ t('shortcuts.does') }}</th></tr></thead>
            <tbody>
              <tr v-for="row in group.rows" :key="row.keys"><td class="text-no-wrap"><kbd>{{ row.keys }}</kbd></td><td>{{ row.label }}</td></tr>
            </tbody>
          </v-table>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="outlined" @click="open = false">{{ t('shortcuts.close') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
