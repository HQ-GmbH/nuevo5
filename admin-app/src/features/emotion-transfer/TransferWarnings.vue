<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// What a shopping world from a preset or file lacks in this shop, grouped by kind.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { TransferWarning } from '../../api/types/emotion-transfer';
import { warningGroups } from './transfer';

const props = defineProps<{ warnings: TransferWarning[] }>();
const { t } = useI18n();
const groups = computed(() => warningGroups(props.warnings, (key, values) => t(key, values ?? {})));
</script>

<template>
  <ul v-if="groups.length > 0" class="ps-5">
    <li v-for="group in groups" :key="group.code">
      {{ t(`emotionTransfer.warning.${group.code}`) }}
      <ul v-if="group.items.length > 0" class="ps-5">
        <li v-for="item in group.items" :key="item">{{ item }}</li>
      </ul>
    </li>
  </ul>
</template>
