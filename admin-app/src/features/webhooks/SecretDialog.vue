<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// The secret of a webhook, right after it was made: no route gives it out a second time. Closes only with its button.
import { mdiContentCopy } from '@mdi/js';
import { computed, nextTick, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { returnFocus } from '../../focus';

const props = defineProps<{
  /** null: closed */
  secret: string | null;
  /** It replaces another one, which stays valid for a while */
  renewed: boolean;
}>();
const emit = defineEmits<{ close: [] }>();
const { t } = useI18n();
const id = useId();
const copied = ref<'yes' | 'no' | null>(null);
const field = ref<{ focus: () => void } | null>(null);

returnFocus(computed(() => props.secret !== null));
watch(() => props.secret, () => { copied.value = null; });

async function copy(): Promise<void> {
  // without a secure connection or permission there is no clipboard
  try {
    await navigator.clipboard.writeText(props.secret ?? '');
    copied.value = 'yes';
  } catch {
    copied.value = 'no';
    void nextTick(() => field.value?.focus());
  }
}
</script>

<template>
  <v-dialog :model-value="secret !== null" max-width="640" persistent scrollable :aria-labelledby="`${id}-title`" @after-enter="field?.focus()">
    <v-card v-if="secret !== null">
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t(renewed ? 'webhooks.secret.renewedTitle' : 'webhooks.secret.createdTitle') }}</v-card-title>
      <v-card-text>
        <v-alert type="warning" variant="tonal" class="mb-4">{{ t('webhooks.secret.onlyOnce') }}</v-alert>
        <v-text-field ref="field" :model-value="secret" class="secret" readonly autocomplete="off" :label="t('webhooks.secret.label')" @focus="($event.target as HTMLInputElement).select()" />
        <v-btn variant="tonal" size="small" :prepend-icon="mdiContentCopy" @click="copy">{{ t(copied === 'yes' ? 'webhooks.secret.copied' : 'webhooks.secret.copy') }}</v-btn>
        <p class="mt-2 mb-0" role="status">{{ copied === null ? '' : t(copied === 'yes' ? 'webhooks.secret.copiedText' : 'webhooks.secret.notCopied') }}</p>
        <p class="mt-4">{{ t('webhooks.secret.usage') }}</p>
        <p v-if="renewed">{{ t('webhooks.secret.overlap') }}</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn color="primary" variant="flat" @click="emit('close')">{{ t('webhooks.secret.done') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.secret :deep(input) {
  font-family: monospace;
}
</style>
