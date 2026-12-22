<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Change order and payment status (C3b3), from the order list and the order page. After saving, the draft of
// the status mail opens, as in the Ext JS order module; it can be changed, sent or skipped.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { OrderMailDraft, OrderStatusResult } from '../../api/types/orders';
import { statusChanges } from './orders';
import { useSessionStore } from '../../stores/session';
import OrderMailDialog from './OrderMailDialog.vue';

type State = { id: number; name: string };

const props = defineProps<{
  order: { id: number; number: string; changed: string | null; orderStatus: State; paymentStatus: State };
  orderStates: State[];
  paymentStates: State[];
}>();
const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ updated: [result: OrderStatusResult]; mailSent: [] }>();
const { t } = useI18n();
const session = useSessionStore();

const orderStatusId = ref(0);
const paymentStatusId = ref(0);
const saving = ref(false);
const conflict = ref(false);
const message = ref<string | null>(null);
const mailOpen = ref(false);
const draft = ref<OrderMailDraft | null>(null);
const notice = ref('');

const body = computed(() => statusChanges(props.order, orderStatusId.value, paymentStatusId.value));
const dirty = computed(() => Object.keys(body.value).length > 0);

watch(open, (value) => {
  if (value) {
    orderStatusId.value = props.order.orderStatus.id;
    paymentStatusId.value = props.order.paymentStatus.id;
    conflict.value = false;
    message.value = null;
  }
}, { immediate: true });

async function save(force = false): Promise<void> {
  saving.value = true;
  conflict.value = false;
  message.value = null;
  try {
    const result = await session.api().put<OrderStatusResult>(`/orders/${props.order.id}/status`, {
      ...body.value,
      changed: props.order.changed ?? null,
      ...(force ? { force: true } : {}),
    });
    open.value = false;
    emit('updated', result);
    if (result.mail) {
      draft.value = result.mail;
      notice.value = t('orderStatus.savedMail');
      mailOpen.value = true;
    } else if (result.mailError) {
      draft.value = null;
      notice.value = t('orderStatus.savedMailError');
      mailOpen.value = true;
    }
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 409) {
      conflict.value = true;
    } else if (error instanceof ApiError && error.problem.status === 403) {
      message.value = t('order.forbidden');
    } else if (error instanceof ApiError && error.problem.status === 404) {
      message.value = t('orderList.gone');
    } else {
      message.value = error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
    }
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="560">
    <v-card>
      <v-card-title tag="h2">{{ t('orderStatus.title', { number: order.number }) }}</v-card-title>
      <v-card-text>
        <v-alert v-if="message" type="warning" variant="tonal" density="compact" class="mb-4" role="alert">{{ message }}</v-alert>
        <v-alert v-if="conflict" type="warning" variant="tonal" density="compact" class="mb-4" role="alert">{{ t('orderStatus.conflict') }}</v-alert>
        <v-select v-model="orderStatusId" :items="orderStates" item-title="name" item-value="id" :label="t('orders.orderStatus')" />
        <v-select v-model="paymentStatusId" :items="paymentStates" item-title="name" item-value="id" :label="t('orders.paymentStatus')" />
        <p class="text-caption text-medium-emphasis">{{ t('orderStatus.mailNote') }}</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="saving" @click="open = false">{{ t('orderStatus.cancel') }}</v-btn>
        <v-btn v-if="conflict" variant="text" color="warning" :loading="saving" @click="save(true)">{{ t('order.overwrite') }}</v-btn>
        <v-btn v-else color="primary" variant="flat" :loading="saving" :disabled="!dirty" @click="save()">{{ t('order.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
  <OrderMailDialog v-model="mailOpen" :order-id="order.id" :draft="draft" :notice="notice" @sent="emit('mailSent')" />
</template>
