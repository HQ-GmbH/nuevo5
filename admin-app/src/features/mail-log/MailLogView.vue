<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Mails the shop has sent, and the settings of the log (docs/backend/mail-log.md).
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { MailLogSettings } from '../../api/types/mail-log';
import PageHeader from '../../components/PageHeader.vue';
import { problemKey } from '../../composables/useSave';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useTabs } from '../system-info/tabs';
import MailLogList from './MailLogList.vue';
import MailLogSettingsForm from './MailLogSettingsForm.vue';

type Tab = 'mails' | 'settings';

const { t } = useI18n();
const session = useSessionStore();
const canManage = computed(() => session.can('maillog', 'manage'));
const tabs = computed<Tab[]>(() => ['mails', ...(canManage.value ? ['settings' as const] : [])]);
const { tab, select } = useTabs(() => tabs.value);
const classicModule = computed(() => findMenuItemByController(session.menu, 'MailLog'));

const settings = ref<MailLogSettings | null>(null);
const error = ref<string | null>(null);
async function load(): Promise<void> {
  error.value = null;
  try {
    settings.value = await session.api().get<MailLogSettings>('/mail-log/settings');
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    error.value = t(problemKey(e.problem));
  }
}
onMounted(() => {
  if (canManage.value) {
    void load();
  }
});
</script>

<template>
  <PageHeader
    :title="t('mailLog.title')"
    :subtitle="t('mailLog.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  />
  <v-alert v-if="error" type="warning" variant="tonal" class="mb-4" role="alert">{{ error }}</v-alert>
  <template v-if="tab === 'mails' && settings">
    <v-alert v-if="!settings.active" type="info" variant="tonal" class="mb-4">
      {{ t(settings.entries > 0 ? 'mailLog.offWithEntries' : 'mailLog.off') }}
      <v-btn size="small" variant="text" @click="select('settings')">{{ t('mailLog.toSettings') }}</v-btn>
    </v-alert>
    <v-alert v-else-if="settings.cleanup !== null && !settings.cleanup.active" type="warning" variant="tonal" class="mb-4">
      {{ t('mailLog.neverDeleted') }}
      <v-btn size="small" variant="text" @click="select('settings')">{{ t('mailLog.toSettings') }}</v-btn>
    </v-alert>
  </template>
  <v-tabs v-if="tabs.length > 1" :model-value="tab" class="mb-4" show-arrows :aria-label="t('mailLog.title')" @update:model-value="select">
    <v-tab v-for="name in tabs" :key="name" :value="name">{{ t(`mailLog.tab.${name}`) }}</v-tab>
  </v-tabs>
  <MailLogList v-if="tab === 'mails'" />
  <MailLogSettingsForm v-else-if="settings" :data="settings" @saved="settings = $event" @reload="load" />
</template>
