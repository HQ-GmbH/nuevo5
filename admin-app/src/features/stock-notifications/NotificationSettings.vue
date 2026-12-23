<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// How long registrations are kept after the mail, and what the notifications need to work.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { StockNotificationOverview } from '../../api/types/stock-notifications';
import SaveMessages from '../../components/SaveMessages.vue';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { MAX_RETENTION, retentionDays } from './stockNotifications';

const props = defineProps<{ data: StockNotificationOverview }>();
const emit = defineEmits<{ saved: [data: StockNotificationOverview]; reload: [] }>();
const { t, locale } = useI18n();
const session = useSessionStore();

function state(data: StockNotificationOverview): { active: boolean; days: string | null } {
  // 30 days as a suggestion when it is switched on
  return { active: data.retentionDays > 0, days: String(data.retentionDays > 0 ? data.retentionDays : 30) };
}
const edit = ref(state(props.data));
watch(() => props.data, (data) => { edit.value = state(data); });
const days = computed(() => retentionDays(edit.value));
const dirty = computed(() => days.value !== props.data.retentionDays);
useUnsavedChanges(() => dirty.value);
const readonly = computed(() => !session.can('notification', 'delete'));

const { saving, conflict, message, save, fieldErrors, clear } = useSave<{ retentionDays: number | null }, StockNotificationOverview>({
  path: () => '/stock-notifications/settings',
  changed: () => props.data.changed,
  done: (answer) => emit('saved', answer),
});

function reload(): void {
  clear();
  emit('reload');
}
</script>

<template>
  <SaveMessages :message="message" :conflict="conflict" @reload="reload" @force="save({ retentionDays: days }, true)" />
  <v-form :readonly="readonly" @submit.prevent="save({ retentionDays: days })">
    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('stockNotifications.settings.retention') }}</v-card-title>
      <v-card-text>
        <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-3">{{ t('stockNotifications.settings.readOnly') }}</v-alert>
        <p class="mb-3">{{ t('stockNotifications.settings.retentionText') }}</p>
        <v-switch v-model="edit.active" color="primary" :label="t('stockNotifications.settings.active')" :hint="t(edit.active ? 'stockNotifications.settings.activeOn' : 'stockNotifications.settings.activeOff')" persistent-hint class="mb-3" />
        <v-text-field v-if="edit.active" v-model="edit.days" type="number" min="1" :max="MAX_RETENTION" required aria-required="true" :label="t('stockNotifications.settings.days')" :hint="t('stockNotifications.settings.daysHint')" persistent-hint :suffix="t('stockNotifications.settings.unit')" :error-messages="fieldErrors('retentionDays')" />
      </v-card-text>
    </v-card>
    <div v-if="!readonly" class="save-row mb-4">
      <v-btn type="submit" color="primary" variant="flat" :loading="saving" :disabled="!dirty">{{ t('stockNotifications.settings.save') }}</v-btn>
    </div>
  </v-form>
  <v-card tag="section">
    <v-card-title tag="h2">{{ t('stockNotifications.settings.how') }}</v-card-title>
    <v-card-text>
      <ol class="steps">
        <li v-for="step in (['register', 'confirm', 'send'] as const)" :key="step">{{ t(`stockNotifications.settings.step.${step}`) }}</li>
      </ol>
      <p v-if="data.cronjob" class="mt-3 mb-0">
        {{ data.cronjob.lastRun === null ? t('stockNotifications.settings.neverRun') : t('stockNotifications.settings.lastRun', { date: formatDateTime(data.cronjob.lastRun, locale) }) }}
        <router-link v-if="session.can('config', 'read')" :to="{ name: 'cronjob', params: { id: String(data.cronjob.id) } }">{{ t('stockNotifications.cronjob.open') }}</router-link>
      </p>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.steps {
  padding-inline-start: 1.25rem;
}
</style>
