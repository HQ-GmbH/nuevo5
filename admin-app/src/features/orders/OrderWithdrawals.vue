<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Withdrawals of an order received through the withdrawal function of the storefront (R1, § 356a BGB). Shown only
// if there are any. Each can be marked as processed and opened again; the order itself stays as it is. The assignment
// of one that was assigned by hand (UnassignedWithdrawalsView.vue) can be undone.
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { OrderWithdrawal } from '../../api/types/orders';
import { useConfirm } from '../../composables/confirm';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { withdrawalExtent, withdrawalState } from './withdrawals';

const props = defineProps<{ orderId: number; statusId: number; paymentStatusId: number; canUpdate: boolean }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const items = ref<OrderWithdrawal[]>([]);
const message = ref<string | null>(null);
const saving = ref<number | null>(null);

function formatTime(value: string | null): string {
  return formatDateTime(value, locale.value, 'medium');
}

function problemText(error: unknown): string {
  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

function stateText(item: OrderWithdrawal): string {
  const state = withdrawalState(item, props);
  if (state !== 'processed') {
    return t(`withdrawal.${state}`);
  }

  return t(item.processedBy ? 'withdrawal.processedBy' : 'withdrawal.processed', { date: formatDateTime(item.processedAt, locale.value), user: item.processedBy ?? '' });
}

async function mark(item: OrderWithdrawal): Promise<void> {
  saving.value = item.id;
  message.value = null;
  try {
    const saved = await session.api().put<OrderWithdrawal>(`/orders/${props.orderId}/withdrawals/${item.id}`, { processed: item.processedAt === null });
    items.value = items.value.map((entry) => (entry.id === saved.id ? saved : entry));
  } catch (error) {
    message.value = problemText(error);
  } finally {
    saving.value = null;
  }
}

async function unassign(item: OrderWithdrawal): Promise<void> {
  if (!(await ask({ title: t('withdrawal.unassignTitle'), text: t('withdrawal.unassignText'), confirmLabel: t('withdrawal.unassign') }))) {
    return;
  }
  saving.value = item.id;
  message.value = null;
  try {
    await session.api().post(`/orders/${props.orderId}/withdrawals/${item.id}/unassign`);
    items.value = items.value.filter((entry) => entry.id !== item.id);
  } catch (error) {
    message.value = problemText(error);
  } finally {
    saving.value = null;
  }
}

onMounted(async () => {
  try {
    items.value = (await session.api().get<{ items: OrderWithdrawal[] }>(`/orders/${props.orderId}/withdrawals`)).items;
  } catch (error) {
    message.value = problemText(error);
  }
});
</script>

<template>
  <v-alert v-if="message" type="error" variant="tonal" density="compact" class="mb-4">{{ message }}</v-alert>
  <v-card v-if="items.length > 0" class="mb-4">
    <v-card-title tag="h2">{{ t('withdrawal.title') }}</v-card-title>
    <v-card-text>
      <section v-for="item in items" :key="item.id" class="withdrawal">
        <dl class="facts">
          <dt>{{ t('withdrawal.receivedAt') }}</dt>
          <dd>{{ formatTime(item.receivedAt) }}</dd>
          <dt>{{ t('withdrawal.name') }}</dt>
          <dd>{{ item.name }}</dd>
          <dt>{{ t('withdrawal.email') }}</dt>
          <dd class="break">{{ item.email }}</dd>
          <dt>{{ t('withdrawal.extent') }}</dt>
          <dd>
            <template v-if="withdrawalExtent(item).length > 0">
              <span v-for="(line, index) in withdrawalExtent(item)" :key="index" class="d-block">{{ line }}</span>
            </template>
            <template v-else>{{ t('withdrawal.wholeOrder') }}</template>
          </dd>
          <dt>{{ t('withdrawal.receipt') }}</dt>
          <dd>{{ item.receiptSentAt ? formatTime(item.receiptSentAt) : t('withdrawal.receiptMissing') }}</dd>
          <template v-if="item.assignedAt">
            <dt>{{ t('withdrawal.assignment') }}</dt>
            <dd>{{ t(item.assignedBy ? 'withdrawal.assignedBy' : 'withdrawal.assigned', { date: formatDateTime(item.assignedAt, locale), user: item.assignedBy ?? '' }) }}</dd>
          </template>
          <dt>{{ t('withdrawal.state') }}</dt>
          <dd><span role="status">{{ stateText(item) }}</span></dd>
        </dl>
        <v-btn
          v-if="canUpdate"
          variant="tonal"
          size="small"
          class="mt-2"
          :loading="saving === item.id"
          :aria-label="t('withdrawal.named', { action: t(item.processedAt ? 'withdrawal.reopen' : 'withdrawal.process'), date: formatTime(item.receivedAt) })"
          @click="mark(item)"
        >{{ t(item.processedAt ? 'withdrawal.reopen' : 'withdrawal.process') }}</v-btn>
        <v-btn
          v-if="canUpdate && item.assignedAt"
          variant="text"
          size="small"
          class="mt-2 ms-2"
          :disabled="saving === item.id"
          :aria-label="t('withdrawal.named', { action: t('withdrawal.unassign'), date: formatTime(item.receivedAt) })"
          @click="unassign(item)"
        >{{ t('withdrawal.unassign') }}</v-btn>
      </section>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.withdrawal + .withdrawal {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  margin-top: 12px;
  padding-top: 12px;
}
.facts {
  display: grid;
  gap: 4px 16px;
  grid-template-columns: max-content 1fr;
}
.facts dt {
  font-weight: 500;
}
.break {
  overflow-wrap: anywhere;
}
</style>
