<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Reason why the shop does not need an item. Texts: i18n.ts and i18n/shared.ts.
import { ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import InfoHint from '../../components/InfoHint.vue';

const props = defineProps<{ name: string; busy: boolean; error: string | null }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ confirm: [reason: string] }>();
const { t } = useI18n();
const id = useId();
const reason = ref('');
const missing = ref(false);

watch(open, (value) => {
  if (value) {
    reason.value = '';
    missing.value = false;
  }
});
watch(reason, () => { missing.value = false; });

function confirm(): void {
  missing.value = reason.value.trim() === '';
  if (!missing.value) {
    emit('confirm', reason.value.trim());
  }
}
</script>

<template>
  <ConfirmDialog v-model:open="open" :title="t('setupChecklist.dialog.title', { name: props.name })" :text="t('setupChecklist.dialog.text')" :confirm-label="t('setupChecklist.dialog.confirm')" :busy="busy" @confirm="confirm">
    <div class="d-flex align-start mt-4">
      <v-textarea
        v-model="reason"
        :label="t('setupChecklist.dialog.reason')"
        :aria-describedby="`${id}-reason`"
        aria-required="true"
        :error-messages="missing ? t('form.error.required') : error ?? []"
        :disabled="busy"
        maxlength="500"
        counter="500"
        rows="2"
        auto-grow
      />
      <InfoHint :id="`${id}-reason`" :label="t('setupChecklist.dialog.reason')" :text="t('setupChecklist.dialog.reasonHint')" />
    </div>
  </ConfirmDialog>
</template>
