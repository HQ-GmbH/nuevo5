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
import { isPluginCheck } from '../../usages';
import { usageName } from './media';

const props = defineProps<{ usages: readonly Usage[] }>();
const { t, te, locale } = useI18n();

/** " – A, B und 3 weitere"; empty if the user may not see the names */
function names({ count, examples }: Usage): string {
  if (examples.length === 0) {
    return '';
  }
  const list = examples.map((example) => (example.description ? `${example.label} (${example.description})` : example.label)).join(', ');

  return ` – ${list}${count > examples.length ? ` ${t('usage.more', { n: count - examples.length })}` : ''}`;
}

const places = computed(() => props.usages.map((usage) => ({
  type: usage.type,
  title: isPluginCheck(usage) ? usage.label : `${usageName(usage, t, te)}: ${formatNumber(usage.count, undefined, locale.value)}`,
  names: names(usage),
})));
</script>

<template>
  <ul class="ps-5 text-body-2">
    <li v-for="place in places" :key="place.type">
      <span class="font-weight-medium">{{ place.title }}</span>{{ place.names }}
    </li>
  </ul>
</template>
