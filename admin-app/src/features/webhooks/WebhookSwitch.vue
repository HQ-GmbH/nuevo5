<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Whether the shop sends webhooks at all. Before switching on it says which data leave the shop.
import { mdiCheckCircleOutline, mdiPowerOff } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { WebhookSettings } from '../../api/types/webhooks';
import BackgroundRunsHint from '../../components/BackgroundRunsHint.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useSave } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{ settings: WebhookSettings }>();
const emit = defineEmits<{ saved: [settings: WebhookSettings]; reload: [] }>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const canUpdate = computed(() => session.can('webhooks', 'update'));

const { saving, conflict, message, save, clear } = useSave<{ enabled: boolean }, WebhookSettings>({
  path: () => '/webhooks/settings',
  changed: () => props.settings.changed,
  done: (answer) => emit('saved', answer),
  problemKey: (problem) => (problem.code === 'blocked' ? 'webhooks.switch.blocked' : null),
});
/** What the user wanted, for "save anyway" after a conflict */
let wanted = false;

async function change(): Promise<void> {
  wanted = !props.settings.enabled;
  if (await ask(wanted
    ? { title: t('webhooks.switch.onTitle'), text: t('webhooks.switch.onText'), warning: t('webhooks.switch.privacy'), confirmLabel: t('webhooks.switch.turnOn') }
    : { title: t('webhooks.switch.offTitle'), text: t('webhooks.switch.offText'), confirmLabel: t('webhooks.switch.turnOff'), danger: true })) {
    await save({ enabled: wanted });
  }
}

function reload(): void {
  clear();
  emit('reload');
}
</script>

<template>
  <v-card tag="section" class="mb-4">
    <v-card-title tag="h2">{{ t('webhooks.switch.title') }}</v-card-title>
    <v-card-text>
      <SaveMessages :message="message" :conflict="conflict" @reload="reload" @force="save({ enabled: wanted }, true)" />
      <div class="d-flex flex-wrap align-center ga-3">
        <v-chip size="small" variant="tonal" :color="settings.enabled ? 'success' : undefined" :prepend-icon="settings.enabled ? mdiCheckCircleOutline : mdiPowerOff">{{ t(settings.enabled ? 'webhooks.switch.isOn' : 'webhooks.switch.isOff') }}</v-chip>
        <span class="switch__text">{{ t(!settings.allowed ? 'webhooks.switch.blocked' : settings.enabled ? 'webhooks.switch.onHint' : 'webhooks.switch.offHint') }}</span>
        <v-btn v-if="canUpdate && settings.allowed" :variant="settings.enabled ? 'outlined' : 'flat'" :color="settings.enabled ? undefined : 'primary'" :loading="saving" @click="change">{{ t(settings.enabled ? 'webhooks.switch.turnOff' : 'webhooks.switch.turnOn') }}</v-btn>
      </div>
      <!-- messages wait for the background processing -->
      <BackgroundRunsHint :run="settings.enabled ? { background: true, backgroundError: null } : null" />
    </v-card-text>
  </v-card>
</template>

<style scoped>
.switch__text {
  flex: 1 1 280px;
  max-width: 80ch;
}
</style>
