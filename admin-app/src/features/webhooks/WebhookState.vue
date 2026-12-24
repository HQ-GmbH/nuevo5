<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// State of a webhook as symbol and text, never by the color alone.
import { mdiAlertCircleOutline, mdiAlertOutline, mdiCheckCircleOutline, mdiPauseCircleOutline, mdiPowerOff } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Webhook } from '../../api/types/webhooks';
import { webhookState } from './webhooks';

const props = defineProps<{ webhook: Pick<Webhook, 'active' | 'disabledReason' | 'pausedUntil' | 'failures'> }>();
const { t } = useI18n();

const LOOKS = {
  on: { icon: mdiCheckCircleOutline, color: 'success' },
  failing: { icon: mdiAlertOutline, color: 'warning' },
  paused: { icon: mdiPauseCircleOutline, color: 'warning' },
  off: { icon: mdiPowerOff, color: undefined },
  disabled: { icon: mdiAlertCircleOutline, color: 'error' },
} as const;
const state = computed(() => webhookState(props.webhook));
</script>

<template>
  <v-chip size="small" variant="tonal" :color="LOOKS[state].color" :prepend-icon="LOOKS[state].icon">{{ t(`webhooks.state.${state}`) }}</v-chip>
</template>
