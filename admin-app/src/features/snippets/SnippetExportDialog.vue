<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Choices for the export file; the browser downloads it.
import { mdiDownload } from '@mdi/js';
import { computed, inject, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SnippetSet } from '../../api/types/snippets';
import { type AdminConfig, apiUrl } from '../../config';
import { returnFocus } from '../../focus';
import { exportPath, setKey, setTitle } from './snippets';

const props = defineProps<{ sets: SnippetSet[]; area: { namespace: string; name: string } | null }>();
const open = defineModel<boolean>('open', { required: true });
const { t } = useI18n();
const config = inject<AdminConfig>('config');
returnFocus(open);

const format = ref<'csv' | 'xlsx'>('xlsx');
const chosen = ref<string[]>([]);
const onlyArea = ref(false);
const customized = ref(false);
watch(open, () => {
  onlyArea.value = props.area !== null;
});

const choices = computed(() => props.sets.map((set) => ({ value: setKey(set), title: setTitle(set) })));
const href = computed(() => (config === undefined ? '' : apiUrl(config, exportPath({
  format: format.value,
  sets: chosen.value,
  namespace: onlyArea.value ? props.area?.namespace ?? null : null,
  customized: customized.value,
}))));
</script>

<template>
  <v-dialog v-model="open" max-width="600" scrollable aria-labelledby="snippet-export-title">
    <v-card>
      <v-card-title id="snippet-export-title" tag="h2" class="text-wrap">{{ t('snippets.file.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-4">{{ t('snippets.file.intro') }}</p>
        <v-radio-group v-model="format" :label="t('snippets.file.format')" hide-details class="mb-4">
          <v-radio value="xlsx" :label="t('snippets.file.xlsx')" />
          <v-radio value="csv" :label="t('snippets.file.csv')" />
        </v-radio-group>
        <v-select v-model="chosen" :items="choices" :label="t('snippets.file.sets')" :hint="t('snippets.file.setsHint')" persistent-hint multiple chips closable-chips class="mb-2" />
        <v-checkbox v-if="area" v-model="onlyArea" :label="t('snippets.file.area', { area: area.name })" density="compact" hide-details />
        <v-checkbox v-model="customized" :label="t('snippets.file.customized')" density="compact" hide-details />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('snippets.close') }}</v-btn>
        <v-btn color="primary" variant="flat" :href="href" :prepend-icon="mdiDownload" @click="open = false">{{ t('snippets.file.download') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
