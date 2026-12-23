<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useDisplay } from 'vuetify';
import type { LastOrdersData } from '../../../api/types/dashboard';
import { formatDateTime, formatMoney } from '../../../format';
import { useSessionStore } from '../../../stores/session';
import { daysAgo } from '../dashboard';

const props = defineProps<{ data: LastOrdersData }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const { xs } = useDisplay();
/** Phones have room for number, customer, value and time */
const showsShop = computed(() => props.data.shops > 1 && !xs.value);
const canOpen = computed(() => session.can('order', 'read'));

/** Only the time for orders of today */
function time(value: string): string {
  const at = new Date(value.replace(' ', 'T'));
  if (daysAgo(value) === 0) return new Intl.DateTimeFormat(locale.value, { timeStyle: 'short' }).format(at);
  if (!xs.value) return formatDateTime(value, locale.value);
  // The year only costs the customer name its room on a phone
  return new Intl.DateTimeFormat(locale.value, { day: 'numeric', month: 'numeric', hour: '2-digit', minute: '2-digit' }).format(at);
}
</script>

<template>
  <p v-if="data.orders.length === 0" class="my-0">{{ t('dashboard.last.empty') }}</p>
  <v-table v-else density="compact" :class="{ phone: xs }">
    <thead>
      <tr>
        <th scope="col">{{ t('dashboard.last.time') }}</th>
        <th scope="col">{{ t('dashboard.last.number') }}</th>
        <th scope="col">{{ t('dashboard.last.customer') }}</th>
        <th v-if="showsShop" scope="col">{{ t('dashboard.last.shop') }}</th>
        <th scope="col" class="text-end">{{ t('dashboard.last.amount') }}</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="order in data.orders" :key="order.id">
        <td>{{ time(order.orderTime) }}</td>
        <td>
          <router-link v-if="canOpen" :to="{ name: 'order', params: { id: String(order.id) } }" class="text-primary">{{ order.number }}</router-link>
          <template v-else>{{ order.number }}</template>
        </td>
        <td>{{ order.customer || '–' }}</td>
        <td v-if="showsShop">{{ order.shop ?? '–' }}</td>
        <td class="text-end">{{ formatMoney(order.amount, order.currency, locale) }}</td>
      </tr>
    </tbody>
  </v-table>
</template>

<style scoped>
.phone :is(th, td) {
  padding-inline: 6px;
}
.phone td:nth-child(3) {
  overflow-wrap: anywhere;
  hyphens: auto;
}
.phone td:last-child {
  white-space: nowrap;
}
</style>
