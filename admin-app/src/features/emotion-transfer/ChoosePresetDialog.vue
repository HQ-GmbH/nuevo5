<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Choice of a preset for a shopping world that is still empty (designer).
import { ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EmotionPreset } from '../../api/types/emotion-transfer';
import { returnFocus } from '../../focus';
import PresetSelect from './PresetSelect.vue';

const open = defineModel<boolean>('open', { required: true });
returnFocus(open);
const emit = defineEmits<{ chosen: [id: number] }>();
const { t } = useI18n();
const id = useId();

const chosen = shallowRef<EmotionPreset | null>(null);
const error = ref('');

watch(open, () => {
  chosen.value = null;
  error.value = '';
});

function submit(): void {
  if (chosen.value === null) {
    error.value = t('emotionTransfer.save.chooseRequired');
    return;
  }
  emit('chosen', chosen.value.id);
  open.value = false;
}
</script>

<template>
  <v-dialog v-model="open" max-width="520" scrollable :aria-labelledby="`${id}-title`">
    <v-card tag="form" novalidate @submit.prevent="submit">
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('emotionTransfer.choose.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-4">{{ t('emotionTransfer.choose.text') }}</p>
        <PresetSelect v-model="chosen" :error="error" />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('confirm.cancel') }}</v-btn>
        <v-btn type="submit" color="primary" variant="flat">{{ t('emotionTransfer.choose.insert') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
