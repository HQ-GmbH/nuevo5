<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Warning for active delivery countries and payment methods no active shipping method covers
// (GET /v1/shipping-methods/coverage).
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { ShippingCoverage } from '../../api/types/shipping-methods';
import { useSessionStore } from '../../stores/session';

/** Names shown at most, the rest as a number */
const MAX_NAMES = 12;

const { t } = useI18n();
const session = useSessionStore();
const coverage = ref<ShippingCoverage | null>(null);

const countries = computed(() => (coverage.value?.countries ?? []).map(({ name, everywhere, shops, customerGroups }) => {
  const limits = [
    ...(shops.length > 0 ? [t('shippingMethod.coverage.shops', { names: shops.join(', ') })] : []),
    ...(customerGroups.length > 0 ? [t('shippingMethod.coverage.groups', { names: customerGroups.join(', ') })] : []),
  ];

  return everywhere ? name : `${name} (${limits.length === 0 ? t('shippingMethod.coverage.partly') : limits.join(', ')})`;
}));
const payments = computed(() => (coverage.value?.payments ?? []).map(({ name }) => name));

function shorten(names: string[]): string {
  const rest = names.length - MAX_NAMES;

  return rest > 0 ? `${names.slice(0, MAX_NAMES).join(', ')} ${t('shippingMethod.coverage.more', { n: rest })}` : names.join(', ');
}

async function load(): Promise<void> {
  try {
    coverage.value = await session.api().get<ShippingCoverage>('/shipping-methods/coverage');
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    // Only a hint: the page works without it
    coverage.value = null;
  }
}
onMounted(load);
defineExpose({ load });
</script>

<template>
  <v-alert v-if="coverage && (countries.length > 0 || payments.length > 0)" :type="coverage.fallback ? 'info' : 'warning'" variant="tonal" class="mb-4" role="status" :title="t('shippingMethod.coverage.title')">
    <p v-if="countries.length > 0">{{ t('shippingMethod.coverage.countries') }} <strong>{{ shorten(countries) }}</strong></p>
    <p v-if="payments.length > 0">{{ t('shippingMethod.coverage.payments') }} <strong>{{ shorten(payments) }}</strong></p>
    <p>{{ coverage.fallback ? t('shippingMethod.coverage.fallback', { name: coverage.fallback.name }) : t('shippingMethod.coverage.noFallback') }}</p>
    <p class="text-body-2">{{ t('shippingMethod.coverage.note') }}</p>
  </v-alert>
</template>
