<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Result of an action on a plugin. If the plugin ended the request, it can be switched off right here.
import { useI18n } from 'vue-i18n';
import { useSessionStore } from '../../stores/session';
import type { PluginMessage } from './management';

defineProps<{ message: PluginMessage | null; busy?: boolean }>();
defineEmits<{ switchOff: [name: string] }>();
const { t } = useI18n();
const session = useSessionStore();
</script>

<template>
  <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-4" :role="message.type === 'success' ? 'status' : 'alert'">
    <p>{{ message.text }}</p>
    <template v-if="message.detail">
      <p class="mt-2 font-weight-medium">{{ t('pluginManage.messageOfPlugin') }}</p>
      <p class="detail">{{ message.detail }}</p>
    </template>
    <p v-if="message.themes" class="mt-2">
      {{ t(`pluginManage.themes.${message.themes}`) }}
      <router-link v-if="message.themes !== 'after_activation' && session.can('theme', 'read')" :to="{ name: 'shop-themes' }">{{ t('pluginManage.themes.open') }}</router-link>
    </p>
    <p v-if="message.untested" class="mt-2">{{ t('pluginManage.untested') }}</p>
    <div v-if="message.rescue || message.rescuePage" class="d-flex flex-wrap ga-2 mt-3">
      <v-btn v-if="message.rescue" color="error" variant="flat" size="small" :loading="busy" @click="$emit('switchOff', message.rescue)">{{ t('pluginRescue.switchOffName', { name: message.rescue }) }}</v-btn>
      <v-btn variant="text" size="small" :to="{ name: 'plugin-rescue' }">{{ t('pluginRescue.open') }}</v-btn>
    </div>
    <slot />
  </v-alert>
</template>

<style scoped>
.detail {
  white-space: pre-line;
  overflow-wrap: anywhere;
}
</style>
