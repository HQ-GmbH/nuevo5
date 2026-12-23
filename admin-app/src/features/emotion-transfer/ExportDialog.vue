<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Download of a shopping world as a ZIP file. Missing pictures are named before a file without them is made.
import { ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { exportFileName, missingMedia, saveFile, transferProblem } from './transfer';

const props = defineProps<{ emotionId: number; name: string; /** The file contains the saved state only */ dirty?: boolean }>();
const open = defineModel<boolean>('open', { required: true });
returnFocus(open);
const { t } = useI18n();
const session = useSessionStore();
const id = useId();

const busy = ref(false);
const problem = ref<string | null>(null);
const missing = ref<{ paths: string[]; count: number } | null>(null);

watch(open, (value) => {
  if (value) {
    problem.value = null;
    missing.value = null;
  }
});

async function download(): Promise<void> {
  if (busy.value) {
    return;
  }
  busy.value = true;
  problem.value = null;
  try {
    const file = await session.api().download('POST', `/emotions/${props.emotionId}/export`, missing.value === null ? {} : { skipMissing: true });
    saveFile(file, exportFileName(props.name));
    open.value = false;
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    missing.value = missingMedia(error.problem);
    problem.value = missing.value === null ? t(...transferProblem(error.problem)) : null;
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="560" scrollable persistent :aria-labelledby="`${id}-title`" @keydown.esc="busy || (open = false)">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('emotionTransfer.export.title', { name }) }}</v-card-title>
      <v-card-text>
        <p>{{ t('emotionTransfer.export.text') }}</p>
        <p v-if="dirty" class="mt-3">{{ t('emotionTransfer.export.dirty') }}</p>
        <v-alert v-if="missing" type="warning" variant="tonal" density="compact" class="mt-4" role="alert" :title="t('emotionTransfer.export.missing', { n: missing.count }, missing.count)">
          <ul class="ps-5 export-missing">
            <li v-for="path in missing.paths.slice(0, 10)" :key="path">{{ path }}</li>
          </ul>
          <p v-if="missing.count > 10">{{ t('usage.more', { n: missing.count - 10 }) }}</p>
          <p class="mt-2">{{ t('emotionTransfer.export.missingText') }}</p>
        </v-alert>
        <v-alert v-if="problem" type="error" variant="tonal" density="compact" class="mt-4" role="alert">{{ problem }}</v-alert>
      </v-card-text>
      <v-card-actions class="flex-wrap">
        <v-spacer />
        <v-btn variant="text" :disabled="busy" autofocus @click="open = false">{{ t('confirm.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" :loading="busy" @click="download">{{ t(missing ? 'emotionTransfer.export.anyway' : 'emotionTransfer.export.download') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.export-missing {
  overflow-wrap: anywhere;
}
</style>
