<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Numbers of a released or sent newsletter.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Newsletter } from '../../api/types/newsletters';
import InfoHint from '../../components/InfoHint.vue';
import { formatDate, formatMoney, formatNumber, formatPercent } from '../../format';
import { share } from './newsletters';

const props = defineProps<{ newsletter: Newsletter; currency: string | null }>();
const { t, locale } = useI18n();

const rows = computed(() => {
  const { recipients, deliveries, read, clicked, tracking, orders, revenue } = props.newsletter.statistics;
  const number = (value: number): string => formatNumber(value, 0, locale.value);
  const withShare = (value: number): string => {
    const percent = share(value, deliveries?.sent ?? recipients);
    return percent === null ? number(value) : `${number(value)} (${formatPercent(percent, locale.value)})`;
  };

  return [
    { key: 'recipients', value: number(recipients) },
    ...(deliveries === null ? [] : [
      { key: 'sent', value: number(deliveries.sent) },
      { key: 'failed', value: number(deliveries.failed) },
      { key: 'skipped', value: number(deliveries.skipped) },
      { key: 'unclear', value: number(deliveries.unclear) },
    ].filter((item) => item.key === 'sent' || item.value !== number(0))),
    // Counted before it was switched off: the numbers stay
    ...(tracking || read + clicked + orders > 0 ? [
      { key: 'read', value: withShare(read) },
      { key: 'clicked', value: withShare(clicked) },
      { key: 'orders', value: number(orders) },
      { key: 'revenue', value: formatMoney(revenue, props.currency, locale.value) },
    ] : []),
  ];
});
</script>

<template>
  <v-card tag="section" class="mb-4">
    <v-card-title tag="h2">{{ t('newsletters.result.title') }}</v-card-title>
    <v-card-text>
      <dl class="numbers">
        <div v-for="row in rows" :key="row.key">
          <dt class="text-body-2 d-flex align-center">
            {{ t(`newsletters.result.${row.key}`) }}
            <InfoHint :id="`newsletter-result-${row.key}`" :label="t(`newsletters.result.${row.key}`)" :text="t(`newsletters.result.${row.key}Hint`)" />
          </dt>
          <dd class="font-weight-medium">{{ row.value }}</dd>
        </div>
      </dl>
      <p v-if="newsletter.statistics.summedAt" class="text-body-2 mt-4">{{ t('newsletters.result.summed', { date: formatDate(newsletter.statistics.summedAt, locale) }) }}</p>
      <p v-if="!newsletter.statistics.tracking" class="text-body-2 mt-4">{{ t('newsletters.result.trackingOff') }}</p>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.numbers {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 12px 24px;
}
.numbers dd {
  margin: 0;
}
</style>
