<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Asks for the name of the copy and duplicates a product stream.
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { ProductStream } from '../../api/types/product-streams';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';

/** null: closed */
const props = defineProps<{ stream: { id: number; name: string } | null; unsaved?: boolean }>();
const emit = defineEmits<{ close: []; done: [copy: ProductStream] }>();
const { t, te } = useI18n();
const session = useSessionStore();

const open = ref(false);
returnFocus(open);
const name = ref('');
const busy = ref(false);
const nameError = ref<string[]>([]);
const error = ref<string | null>(null);

watch(() => props.stream, (stream) => {
  open.value = stream !== null;
  if (stream) {
    name.value = t('productStreams.copyOf', { name: stream.name }).slice(0, 255);
    nameError.value = [];
    error.value = null;
  }
}, { immediate: true });

async function duplicate(): Promise<void> {
  if (!props.stream || busy.value) {
    return;
  }
  busy.value = true;
  nameError.value = [];
  error.value = null;
  try {
    emit('done', await session.api().post<ProductStream>(`/product-streams/${props.stream.id}/duplicate`, { name: name.value }));
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    const code = e.problem.errors?.find((item) => item.field === 'name')?.code;
    if (code === undefined) {
      error.value = t(problemKey(e.problem));
    } else {
      nameError.value = [code === 'html' ? t('productStreams.html') : t(te(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid')];
    }
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="520" :persistent="busy" aria-labelledby="duplicate-title" @update:model-value="$event || emit('close')">
    <v-card>
      <v-card-title tag="h2" id="duplicate-title">{{ t('productStreams.duplicateTitle') }}</v-card-title>
      <v-form @submit.prevent="duplicate">
        <v-card-text>
          <p class="mt-0 mb-2">{{ t('productStreams.duplicateText') }}</p>
          <v-alert v-if="unsaved" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('productStreams.duplicateUnsaved') }}</v-alert>
          <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
          <v-text-field v-model="name" :label="t('productStreams.duplicateName')" maxlength="255" autofocus :error-messages="nameError" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="busy" @click="emit('close')">{{ t('productStreams.cancel') }}</v-btn>
          <v-btn type="submit" color="primary" variant="flat" :loading="busy">{{ t('productStreams.duplicate') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
