<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Results of the checks before an update, problems first.
import { mdiAlert, mdiCheckCircleOutline, mdiCloseCircleOutline, mdiHelpCircleOutline } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { UpdateCheck } from '../../api/types/software-updates';
import { formatFileSize, formatNumber } from '../../format';

const props = defineProps<{ checks: readonly UpdateCheck[] }>();
const { t, locale } = useI18n();

const STATUS = {
  error: { icon: mdiCloseCircleOutline, color: 'error' },
  warning: { icon: mdiAlert, color: 'warning' },
  unknown: { icon: mdiHelpCircleOutline, color: undefined },
  ok: { icon: mdiCheckCircleOutline, color: 'success' },
} as const;
const ORDER = Object.keys(STATUS);

const rows = computed(() => [...props.checks].sort((a, b) => ORDER.indexOf(a.status) - ORDER.indexOf(b.status)).map((check) => ({
  ...check,
  ...STATUS[check.status],
  text: t(`softwareUpdates.checks.${check.key}.${check.status}`, {
    ...check.params,
    ...(check.key === 'space' ? { found: formatFileSize(Number(check.params.found ?? 0), locale.value), needed: formatFileSize(Number(check.params.needed ?? 0), locale.value) } : {}),
  }, Number(check.params.count ?? 0)),
})));
</script>

<template>
  <ul class="checks" :aria-label="t('softwareUpdates.checks.title')">
    <li v-for="row in rows" :key="row.key">
      <v-icon :icon="row.icon" :color="row.color" aria-hidden="true" />
      <div>
        <strong>{{ t(`softwareUpdates.checks.${row.key}.title`) }}</strong>
        <span class="d-sr-only">: {{ t(`softwareUpdates.checks.status.${row.status}`) }}</span>
        <p class="my-0">{{ row.text }}</p>
        <ul v-if="row.items.length > 0" class="checks__items text-body-2">
          <li v-for="item in row.items" :key="item">{{ item }}</li>
          <li v-if="row.more > 0">{{ t('softwareUpdates.checks.more', { count: formatNumber(row.more, 0, locale) }, row.more) }}</li>
        </ul>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.checks {
  list-style: none;
  padding: 0;
}
.checks > li {
  display: flex;
  gap: 12px;
  padding: 8px 0;
}
.checks__items {
  padding-inline-start: 1.25rem;
  overflow-wrap: anywhere;
}
</style>
