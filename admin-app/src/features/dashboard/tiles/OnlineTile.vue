<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { OnlineData } from '../../../api/types/dashboard';
import { formatMoney, formatNumber } from '../../../format';
import { useSessionStore } from '../../../stores/session';

defineProps<{ data: OnlineData }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const canOpen = computed(() => session.can('customer', 'read'));
</script>

<template>
  <p class="my-0">{{ t('dashboard.online.visitors', { n: formatNumber(data.visitors, 0, locale) }, data.visitors) }}</p>
  <template v-if="data.customers.length > 0">
    <h3 class="text-body-2 font-weight-medium mt-3 mb-0">{{ t('dashboard.online.customers') }}</h3>
    <ul class="ps-5 my-0">
      <li v-for="customer in data.customers" :key="customer.id">
        <router-link v-if="canOpen" :to="{ name: 'customer', params: { id: String(customer.id) } }" class="text-primary">{{ customer.name || customer.id }}</router-link>
        <template v-else>{{ customer.name || customer.id }}</template>
        <span v-if="customer.basket !== null">{{ t('dashboard.online.basket', { amount: formatMoney(customer.basket, data.currency, locale) }) }}</span>
      </li>
    </ul>
  </template>
  <p class="text-caption text-medium-emphasis mt-2 mb-0">{{ t('dashboard.online.hint') }}</p>
</template>
