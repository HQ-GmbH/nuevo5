<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Withdrawals of an order received through the withdrawal function of the storefront (R1, § 356a BGB). Shown only
// if there are any.
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { OrderWithdrawal } from '../../api/types/orders';
import { useSessionStore } from '../../stores/session';
import { withdrawalExtent } from './withdrawals';

const props = defineProps<{ orderId: number }>();
const { t, locale } = useI18n();
const session = useSessionStore();

const items = ref<OrderWithdrawal[]>([]);
const message = ref<string | null>(null);

function formatTime(value: string | null): string {
  if (value === null) {
    return '–';
  }
  const date = new Date(value.replace(' ', 'T'));
  return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'medium' }).format(date);
}

onMounted(async () => {
  try {
    items.value = (await session.api().get<{ items: OrderWithdrawal[] }>(`/orders/${props.orderId}/withdrawals`)).items;
  } catch (error) {
    message.value = error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
  }
});
</script>

<template>
  <v-alert v-if="message" type="error" variant="tonal" density="compact" class="mb-4">{{ message }}</v-alert>
  <v-card v-if="items.length > 0" :title="t('withdrawal.title')" class="mb-4">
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
        </dl>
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
