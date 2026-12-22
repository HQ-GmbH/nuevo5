<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Name for the copy of a shipping method (POST /v1/shipping-methods/{id}/duplicate).
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ShippingMethod } from '../../api/types/shipping-methods';
import { useSave } from '../../composables/useSave';
import { LIMITS } from './shipping';

const props = defineProps<{ id: number; name: string; unsaved: boolean }>();
const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ created: [id: number] }>();
const { t } = useI18n();
const name = ref('');

const { saving, message, save, fieldErrors, clear } = useSave<{ name: string }, ShippingMethod>({
  method: 'post',
  path: () => `/shipping-methods/${props.id}/duplicate`,
  changed: () => null,
  done: (answer) => {
    open.value = false;
    emit('created', answer.id);
  },
});
watch(open, (value) => {
  if (value) {
    clear();
    name.value = t('shippingMethod.duplicateDialog.suggestion', { name: props.name }).slice(0, LIMITS.name);
  }
});
</script>

<template>
  <v-dialog v-model="open" max-width="560" :aria-label="t('shippingMethod.duplicateDialog.title')">
    <v-card>
      <v-card-title tag="h2" class="text-wrap">{{ t('shippingMethod.duplicateDialog.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('shippingMethod.duplicateDialog.text') }}</p>
        <v-alert v-if="unsaved" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('shippingMethod.duplicateDialog.unsaved') }}</v-alert>
        <v-alert v-if="message && message.type !== 'success'" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ message.text }}</v-alert>
        <v-text-field v-model="name" autofocus required aria-required="true" :maxlength="LIMITS.name" :label="t('shippingMethod.duplicateDialog.name')" :error-messages="fieldErrors('name')" @keydown.enter.prevent="save({ name: name.trim() })" />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('shippingMethod.duplicateDialog.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" :disabled="name.trim() === ''" @click="save({ name: name.trim() })">{{ t('shippingMethod.duplicateDialog.create') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
