<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Uploads a theme as ZIP file. A theme contains code that runs in the shop: the dialog says so, and an existing theme is
// only replaced after a question.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { ShopThemeUpload } from '../../api/types/shop-themes';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { type ThemeProblem, themeProblem } from './themes';

const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ uploaded: [answer: ShopThemeUpload] }>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
returnFocus(open);

const chosen = ref<File | File[] | null>(null);
const sending = ref(false);
const message = ref<string | null>(null);
const file = computed(() => (Array.isArray(chosen.value) ? chosen.value[0] : chosen.value) ?? null);

watch(open, (value) => {
  if (value) {
    chosen.value = null;
    message.value = null;
  }
});

async function submit(replace = false): Promise<void> {
  if (sending.value || file.value === null) {
    return;
  }
  sending.value = true;
  message.value = null;
  let exists = false;
  try {
    const form = new FormData();
    form.append('file', file.value);
    if (replace) {
      form.append('replace', '1');
    }
    const answer = await session.api().post<ShopThemeUpload>('/shop-themes/uploads', form);
    open.value = false;
    emit('uploaded', answer);
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    const problem = error.problem as ThemeProblem;
    exists = problem.code === 'theme_exists' && problem.replaceable === true && !replace;
    if (!exists) {
      const own = themeProblem(problem);
      message.value = own === null ? t(problemKey(problem)) : t(...own);
    }
  } finally {
    sending.value = false;
  }
  if (exists && await ask({ title: t('themes.upload.replaceTitle'), text: t('themes.upload.replaceText'), confirmLabel: t('themes.upload.replaceConfirm'), danger: true })) {
    await submit(true);
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="600" scrollable :persistent="sending || file !== null" aria-labelledby="theme-upload-title">
    <v-card>
      <v-card-title id="theme-upload-title" tag="h2" class="text-wrap">{{ t('themes.upload.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('themes.upload.intro') }}</p>
        <v-alert type="warning" variant="tonal" density="compact" class="mb-4">{{ t('themes.upload.warning') }}</v-alert>
        <v-alert v-if="message" type="error" variant="tonal" density="compact" class="mb-4 message" role="alert">{{ message }}</v-alert>
        <v-form @submit.prevent="submit()">
          <v-file-input v-model="chosen" accept=".zip,application/zip" :label="t('themes.upload.file')" :hint="t('themes.upload.fileHint')" persistent-hint :disabled="sending" />
        </v-form>
        <p v-if="sending" class="mt-3 mb-0" role="status">{{ t('themes.upload.working') }}</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="sending" @click="open = false">{{ t('themes.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" :loading="sending" :disabled="file === null" @click="submit()">{{ t('themes.upload.submit') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.message {
  overflow-wrap: anywhere;
}
</style>
