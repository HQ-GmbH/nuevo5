<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Asks before a cancelled order becomes a regular one.
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { CancelledOrderDetail } from '../../api/types/cancelled-orders';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import { useSessionStore } from '../../stores/session';
import { convertError } from './cancelledOrders';

const props = defineProps<{ order: CancelledOrderDetail }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ converted: [result: { id: number; number: string }]; gone: [] }>();
const { t } = useI18n();
const session = useSessionStore();

const refreshInStock = ref(true);
const busy = ref(false);
const problem = ref<string | null>(null);
watch(open, () => {
  problem.value = null;
});

async function convert(): Promise<void> {
  busy.value = true;
  problem.value = null;
  try {
    const result = await session.api().post<{ id: number; number: string }>(`/orders/cancelled/${props.order.id}/convert`, { refreshInStock: refreshInStock.value });
    open.value = false;
    emit('converted', result);
  } catch (error) {
    const failure = convertError(error instanceof ApiError ? error.problem : null);
    problem.value = t(failure.key, failure.params);
    if (error instanceof ApiError && error.status === 404) {
      open.value = false;
      emit('gone');
    }
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <ConfirmDialog
    v-model:open="open"
    :title="t('cancelledOrders.confirmTitle')"
    :text="t('cancelledOrders.confirmText')"
    :warning="order.running ? t('cancelledOrders.running') : undefined"
    :confirm-label="t('cancelledOrders.convert')"
    :busy="busy"
    @confirm="convert"
  >
    <p class="mt-3">{{ t(order.transactionId ? 'cancelledOrders.transactionWarning' : 'cancelledOrders.noPayment') }}</p>
    <v-checkbox v-model="refreshInStock" :label="t('cancelledOrders.refreshInStock')" :disabled="busy" hide-details density="compact" class="mt-2" />
    <v-alert v-if="problem" type="error" variant="tonal" density="compact" class="mt-3" role="alert">{{ problem }}</v-alert>
  </ConfirmDialog>
</template>
