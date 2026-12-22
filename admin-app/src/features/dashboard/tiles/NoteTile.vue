<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Own note, the same as in the widget of the classic backend. Saved with the button, so that a note changed there in the
// meantime is not overwritten unnoticed.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { DashboardNote } from '../../../api/types/dashboard';
import SaveMessages from '../../../components/SaveMessages.vue';
import { useSave } from '../../../composables/useSave';
import { useUnsavedChanges } from '../../../composables/useUnsavedChanges';
import { useSessionStore } from '../../../stores/session';
import { tileError } from '../dashboard';

const props = defineProps<{ data: DashboardNote }>();
const { t } = useI18n();
const session = useSessionStore();

// eslint-disable-next-line vue/no-setup-props-reactivity-loss -- the note is loaded once
const stored = ref<DashboardNote>(props.data);
const text = ref(stored.value.text);
const loadError = ref<string | null>(null);
const dirty = computed(() => text.value !== stored.value.text);

const { saving, conflict, message, save, fieldErrors, clear } = useSave<{ text: string }, DashboardNote>({
  path: () => '/dashboard/note',
  changed: () => stored.value.changed,
  // Text typed while saving stays
  done: (answer) => (stored.value = answer),
});
useUnsavedChanges(() => dirty.value);

async function reload(): Promise<void> {
  try {
    stored.value = (await session.api().get<{ data: DashboardNote }>('/dashboard/tiles/note')).data;
    text.value = stored.value.text;
    loadError.value = null;
    clear();
  } catch (error) {
    loadError.value = tileError(error);
  }
}
</script>

<template>
  <SaveMessages :message="message" :conflict="conflict" @reload="reload" @force="save({ text }, true)" />
  <v-alert v-if="loadError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ t(loadError) }}</v-alert>
  <v-textarea v-model="text" :label="t('dashboard.note.label')" :error-messages="fieldErrors('text')" rows="4" auto-grow max-rows="14" />
  <div class="d-flex flex-wrap align-center ga-2">
    <span class="text-caption text-medium-emphasis">{{ t('dashboard.note.hint') }}</span>
    <v-spacer />
    <v-btn size="small" variant="tonal" color="primary" :loading="saving" :disabled="!dirty" @click="save({ text })">{{ t('dashboard.note.save') }}</v-btn>
  </div>
</template>
