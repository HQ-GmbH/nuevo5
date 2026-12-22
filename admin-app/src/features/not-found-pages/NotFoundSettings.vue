<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Whether addresses are collected, for how long, and what is never stored.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { NotFoundOverview } from '../../api/types/not-found-pages';
import SaveMessages from '../../components/SaveMessages.vue';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { useSessionStore } from '../../stores/session';
import { MAX_DAYS, wholeNumber } from './notFoundPages';

const props = defineProps<{ data: NotFoundOverview }>();
const emit = defineEmits<{ saved: [data: NotFoundOverview]; reload: [] }>();
const { t } = useI18n();
const session = useSessionStore();

function state(data: NotFoundOverview): { active: boolean; days: string | null } {
  return { active: data.active, days: String(data.retentionDays) };
}
const edit = ref(state(props.data));
watch(() => props.data, (data) => { edit.value = state(data); });
const body = computed(() => ({ active: edit.value.active, retentionDays: wholeNumber(edit.value.days) }));
const dirty = computed(() => body.value.active !== props.data.active || body.value.retentionDays !== props.data.retentionDays);
useUnsavedChanges(() => dirty.value);
const readonly = computed(() => !session.can('systeminfo', 'update'));

const { saving, conflict, message, save, fieldErrors, clear } = useSave<{ active: boolean; retentionDays: number | null }, NotFoundOverview>({
  path: () => '/not-found-pages/settings',
  changed: () => props.data.changed,
  done: (answer) => emit('saved', answer),
});

function reload(): void {
  clear();
  emit('reload');
}
</script>

<template>
  <SaveMessages :message="message" :conflict="conflict" @reload="reload" @force="save(body, true)" />
  <v-form :readonly="readonly" @submit.prevent="save(body)">
    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('notFoundPages.settings.title') }}</v-card-title>
      <v-card-text>
        <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-3">{{ t('notFoundPages.settings.readOnly') }}</v-alert>
        <v-switch v-model="edit.active" color="primary" :label="t('notFoundPages.settings.active')" :hint="t('notFoundPages.settings.activeHint')" persistent-hint class="mb-3" />
        <v-text-field v-model="edit.days" type="number" min="1" :max="MAX_DAYS" required aria-required="true" :label="t('notFoundPages.settings.days')" :hint="t('notFoundPages.settings.daysHint')" persistent-hint :suffix="t('notFoundPages.settings.unit')" :error-messages="fieldErrors('retentionDays')" />
      </v-card-text>
    </v-card>
    <div v-if="!readonly" class="save-row mb-4">
      <v-btn type="submit" color="primary" variant="flat" :loading="saving" :disabled="!dirty">{{ t('notFoundPages.settings.save') }}</v-btn>
    </div>
  </v-form>
  <v-card tag="section">
    <v-card-title tag="h2" class="text-wrap">{{ t('notFoundPages.settings.privacy') }}</v-card-title>
    <v-card-text>
      <ul class="points">
        <li v-for="point in (['stored', 'removed', 'names', 'limits'] as const)" :key="point">{{ t(`notFoundPages.settings.point.${point}`) }}</li>
      </ul>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.points {
  padding-inline-start: 1.25rem;
}
</style>
