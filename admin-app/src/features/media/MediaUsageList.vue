<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Places in which a medium is used, by kind, with a few names.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Usage } from '../../api/types/common';
import { formatNumber } from '../../format';
import { usageName } from './media';

const props = defineProps<{ usages: readonly Usage[] }>();
const { t, te, locale } = useI18n();

const places = computed(() => props.usages.map((usage) => ({
  type: usage.type,
  title: `${usageName(usage, t, te)}: ${formatNumber(usage.count, undefined, locale.value)}`,
  names: usage.examples.map((example) => (example.description ? `${example.label} (${example.description})` : example.label)).join(', '),
  more: usage.examples.length > 0 ? Math.max(0, usage.count - usage.examples.length) : 0,
})));
</script>

<template>
  <ul class="ps-5 text-body-2">
    <li v-for="place in places" :key="place.type">
      <span class="font-weight-medium">{{ place.title }}</span><template v-if="place.names"> – {{ place.names }}</template><template v-if="place.more > 0"> {{ t('usage.more', { n: place.more }) }}</template>
    </li>
  </ul>
</template>
