<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Whether mails are logged, which ones, and when they are deleted again.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { MailLogSettings } from '../../api/types/mail-log';
import SaveMessages from '../../components/SaveMessages.vue';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatDate, formatDateTime, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { MAX_AGE, type MailLogSettingsBody, sameSettings, settingsBody, settingsState } from './mailLog';

const props = defineProps<{ data: MailLogSettings }>();
const emit = defineEmits<{ saved: [data: MailLogSettings]; reload: [] }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();

const edit = ref(settingsState(props.data));
watch(() => props.data, (data) => { edit.value = settingsState(data); });
const dirty = computed(() => !sameSettings(edit.value, settingsState(props.data)));
useUnsavedChanges(() => dirty.value);

const { saving, conflict, message, save, fieldErrors, clear } = useSave<MailLogSettingsBody, MailLogSettings>({
  path: () => '/mail-log/settings',
  changed: () => props.data.changed,
  done: (answer) => emit('saved', answer),
  problemKey: (problem) => (problem.code === 'running' ? 'mailLog.settings.running' : null),
});

/** Kinds of the shop have a text, those of plugins only their name. */
function kindText(kind: string, part: 'label' | 'hint'): string | undefined {
  const key = `mailLog.kind.${kind}.${part}`;

  return /^\w+$/.test(kind) && te(key) ? t(key) : part === 'label' ? kind : undefined;
}

function reload(): void {
  clear();
  emit('reload');
}
</script>

<template>
  <SaveMessages :message="message" :conflict="conflict" @reload="reload" @force="save(settingsBody(data, edit), true)" />
  <v-form @submit.prevent="save(settingsBody(data, edit))">
    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('mailLog.settings.log') }}</v-card-title>
      <v-card-text>
        <v-switch v-model="edit.active" color="primary" :label="t('mailLog.settings.active')" :hint="t('mailLog.settings.activeHint')" persistent-hint class="mb-4" :error-messages="fieldErrors('active')" />
        <h3>{{ t('mailLog.settings.kinds') }}</h3>
        <p class="mb-2">{{ t('mailLog.settings.kindsText') }}</p>
        <v-checkbox v-for="kind in data.kinds" :key="kind" v-model="edit.logged" :value="kind" :label="kindText(kind, 'label')" :hint="kindText(kind, 'hint')" persistent-hint density="compact" :disabled="!edit.active" />
        <p v-if="fieldErrors('skipped').length > 0" role="alert" class="text-error">{{ fieldErrors('skipped').join(' ') }}</p>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('mailLog.settings.cleanup') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('mailLog.settings.cleanupText') }}</p>
        <p class="mb-3">
          {{ data.oldest === null ? t('mailLog.settings.none') : t('mailLog.settings.stock', { count: formatNumber(data.entries, 0, locale), oldest: formatDate(data.oldest, locale) }) }}
        </p>
        <template v-if="data.cleanup">
          <v-switch v-model="edit.cleanupActive" color="primary" :label="t('mailLog.settings.cleanupActive')" :hint="t(edit.cleanupActive ? 'mailLog.settings.cleanupOn' : 'mailLog.settings.cleanupOff')" persistent-hint class="mb-3" :error-messages="fieldErrors('cleanupActive')" />
          <v-alert v-if="data.cleanup.active && ['stuck', 'unclear', 'failed'].includes(data.cleanup.state)" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('mailLog.settings.cleanupProblem') }}</v-alert>
          <p class="mb-3 text-body-2">
            {{ data.cleanup.lastRun === null ? t('mailLog.settings.neverRun') : t('mailLog.settings.lastRun', { date: formatDateTime(data.cleanup.lastRun, locale) }) }}
            <router-link v-if="session.can('config', 'read')" :to="{ name: 'cronjob', params: { id: String(data.cleanup.id) } }">{{ t('mailLog.settings.cronjob') }}</router-link>
          </p>
        </template>
        <v-alert v-else type="warning" variant="tonal" density="compact" class="mb-3">{{ t('mailLog.settings.noCronjob') }}</v-alert>
        <v-text-field v-model="edit.age" type="number" min="1" :max="MAX_AGE" required aria-required="true" :label="t('mailLog.settings.age')" :hint="t('mailLog.settings.ageHint')" persistent-hint :suffix="t('mailLog.settings.days')" :error-messages="fieldErrors('maximumAgeInDays')" />
      </v-card-text>
    </v-card>

    <div class="save-row">
      <v-btn type="submit" color="primary" variant="flat" :loading="saving" :disabled="!dirty">{{ t('mailLog.settings.save') }}</v-btn>
    </div>
  </v-form>
</template>
