<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Setup checklist: how much is done, and the next items. The names are part of the texts of the start page, the others
// are only loaded with the page.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SetupTileData } from '../../../api/types/setup-checklist';
import { formatNumber } from '../../../format';
import { progress } from '../../setup-checklist/setup';

const props = defineProps<{ data: SetupTileData }>();
const { t, te } = useI18n();
const bar = computed(() => progress(props.data.counts));
const names = computed(() => props.data.next.map((key) => (te(`dashboard.setup.item.${key}`) ? t(`dashboard.setup.item.${key}`) : key)));
const rest = computed(() => props.data.counts.open - props.data.next.length);
const status = computed(() => t('dashboard.setup.progress', { finished: formatNumber(bar.value.finished, 0), total: formatNumber(bar.value.total, 0) }));
</script>

<template>
  <p class="mb-2 mt-0">{{ status }}</p>
  <v-progress-linear :model-value="bar.percent" :color="data.complete ? 'success' : 'primary'" height="8" rounded :aria-label="status" />
  <p v-if="names.length > 0" class="mt-3 mb-0">{{ t('dashboard.setup.next', { items: names.join(', ') }) }}<template v-if="rest > 0">{{ ' ' }}{{ t('dashboard.setup.more', { n: formatNumber(rest, 0) }, rest) }}</template></p>
</template>
