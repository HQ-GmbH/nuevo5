<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Presets of the shopping worlds as cards: own ones, then those of plugins (docs/backend/emotion-transfer.md)
import { mdiImageOffOutline, mdiMagnify } from '@mdi/js';
import { computed, inject, onMounted, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { EmotionPreset } from '../../api/types/emotion-transfer';
import PageHeader from '../../components/PageHeader.vue';
import { useDelete } from '../../composables/useDelete';
import type { AdminConfig } from '../../config';
import { focusHeading, useRemovalFocus } from '../../focus';
import { findMenuItemByController } from '../../legacy';
import { imageSrc } from '../../media';
import { useSessionStore } from '../../stores/session';
import SavePresetDialog from './SavePresetDialog.vue';
import { loadProblem, missingPlugins } from './transfer';
import UsePresetDialog from './UsePresetDialog.vue';

const { t } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;

const presets = shallowRef<EmotionPreset[] | null>(null);
const search = ref('');
const problem = ref<string | null>(null);
const forbidden = ref(false);
const notice = ref('');
const chosen = shallowRef<EmotionPreset | null>(null);
const useOpen = ref(false);
const editOpen = ref(false);
/** Presets whose picture could not be loaded */
const failed = ref<number[]>([]);

const classicTo = computed(() => {
  const item = findMenuItemByController(session.menu, 'Emotion');
  return item === null ? null : { name: 'legacy', params: { id: item.id } };
});
const canCreate = computed(() => session.can('emotion', 'create'));
const canEdit = computed(() => session.can('emotion', 'update'));
const canDelete = computed(() => session.can('emotion', 'delete'));
const canSeePlugins = computed(() => session.can('pluginmanager', 'read'));

const found = computed(() => {
  const term = search.value.trim().toLocaleLowerCase();
  return (presets.value ?? []).filter(({ label, description }) => term === '' || `${label}\n${description}`.toLocaleLowerCase().includes(term));
});
const sections = computed(() => [
  { name: 'own', items: found.value.filter(({ custom }) => custom) },
  { name: 'supplied', items: found.value.filter(({ custom }) => !custom) },
].filter(({ items }) => items.length > 0));

function pictureOf(preset: EmotionPreset): string | null {
  return failed.value.includes(preset.id) ? null : imageSrc(config.baseUrl, preset.thumbnail);
}

async function load(): Promise<void> {
  problem.value = null;
  try {
    presets.value = (await session.api().get<{ data: EmotionPreset[] }>('/emotion-presets')).data;
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    forbidden.value = error.status === 403;
    problem.value = t(...loadProblem(error.problem));
  }
}
onMounted(load);

const cards = ref<HTMLElement | null>(null);
const { remember, restore } = useRemovalFocus(() => cards.value);

const { remove, busy: deleting, error: deleteError } = useDelete({
  type: 'emotion-preset',
  path: (id) => `/emotion-presets/${id}`,
  done: (id) => {
    presets.value = (presets.value ?? []).filter((preset) => preset.id !== id);
    notice.value = t('emotionTransfer.presets.deleted');
    // after the last one there is no button left to go to
    void restore().then(focusHeading);
  },
  text: () => t('emotionTransfer.presets.deleteText'),
  problemKey: (failure) => (failure.code === 'protected' ? 'emotionTransfer.problem.protected' : null),
});

function use(preset: EmotionPreset): void {
  chosen.value = preset;
  useOpen.value = true;
}

function edit(preset: EmotionPreset): void {
  chosen.value = preset;
  editOpen.value = true;
}

async function saved(): Promise<void> {
  notice.value = t('save.saved');
  await load();
}
</script>

<template>
  <PageHeader :title="t('emotionTransfer.presets.title')" :subtitle="t('emotionTransfer.presets.intro')" preview :preview-label="t('page.newView')" :classic-to="classicTo">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'emotions' }">{{ t('emotionTransfer.all') }}</v-btn>
      <v-btn v-if="canCreate" variant="outlined" :to="{ name: 'emotion-import' }">{{ t('emotionTransfer.presets.import') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="problem ?? deleteError" type="error" variant="tonal" density="compact" class="mb-4" role="alert">
    {{ problem ?? deleteError }}
    <v-btn v-if="problem && !forbidden" class="ms-2" size="small" variant="outlined" @click="load">{{ t('emotionTransfer.retry') }}</v-btn>
  </v-alert>
  <p class="mb-2" role="status">{{ notice }}</p>

  <v-progress-linear v-if="presets === null && !problem" indeterminate :aria-label="t('emotionTransfer.presets.loading')" />
  <div v-else-if="presets" ref="cards">
    <v-text-field v-if="presets.length > 0" v-model="search" type="search" :label="t('emotionTransfer.presets.search')" :prepend-inner-icon="mdiMagnify" clearable hide-details class="presets-search" @click:clear="search = ''" />
    <p v-if="presets.length === 0">{{ t('emotionTransfer.presets.none') }}</p>
    <p v-else-if="found.length === 0" role="status">{{ t('emotionTransfer.presets.notFound') }}</p>

    <section v-for="section in sections" :key="section.name" class="presets-section" :aria-labelledby="`presets-${section.name}`">
      <h2 :id="`presets-${section.name}`" class="mb-3">{{ t(`emotionTransfer.presets.${section.name}`) }}</h2>
      <ul class="presets-grid">
        <li v-for="preset in section.items" :key="preset.id">
          <v-card class="presets-card" variant="outlined">
            <!-- decoration: the name is below -->
            <img v-if="pictureOf(preset)" :src="pictureOf(preset)!" alt="" class="presets-picture" loading="lazy" @error="failed = [...failed, preset.id]">
            <div v-else class="presets-picture presets-picture--none" aria-hidden="true"><v-icon :icon="mdiImageOffOutline" size="32" /></div>
            <v-card-title tag="h3" class="text-wrap">{{ preset.label }}</v-card-title>
            <v-card-text class="flex-grow-1">
              <p v-if="preset.description">{{ preset.description }}</p>
              <p v-for="plugin in missingPlugins(preset.requiredPlugins)" :key="plugin.name" class="mt-2">
                {{ t(`emotionTransfer.plugin.${plugin.status}`, { name: plugin.label, version: plugin.version ?? '' }) }}
                <router-link v-if="canSeePlugins && plugin.status !== 'missing'" :to="{ name: 'plugin', params: { name: plugin.name } }">{{ t('emotionTransfer.plugin.open') }}</router-link>
              </p>
            </v-card-text>
            <v-card-actions v-if="(canCreate && preset.usable) || (preset.editable && (canEdit || canDelete))" class="flex-wrap">
              <v-btn v-if="canCreate && preset.usable" color="primary" variant="flat" :aria-label="t('emotionTransfer.presets.useOne', { name: preset.label })" @click="use(preset)">{{ t('emotionTransfer.presets.use') }}</v-btn>
              <v-btn v-if="canEdit && preset.editable" variant="text" :aria-label="t('emotionTransfer.presets.editOne', { name: preset.label })" @click="edit(preset)">{{ t('emotionTransfer.presets.edit') }}</v-btn>
              <v-btn v-if="canDelete && preset.editable" data-action="remove" variant="text" color="error" :disabled="deleting" :aria-label="t('emotionTransfer.presets.deleteOne', { name: preset.label })" @click="(event: MouseEvent) => { remember(event); void remove(preset.id, preset.label); }">{{ t('confirm.delete') }}</v-btn>
            </v-card-actions>
          </v-card>
        </li>
      </ul>
    </section>
  </div>

  <UsePresetDialog v-model:open="useOpen" :preset="chosen" />
  <SavePresetDialog v-model:open="editOpen" :preset="chosen" @saved="saved" />
</template>

<style scoped>
.presets-search {
  max-width: 420px;
}
.presets-section {
  margin-top: 24px;
}
.presets-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr));
  gap: 16px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.presets-card {
  display: flex;
  flex-direction: column;
  height: 100%;
}
.presets-picture {
  display: block;
  width: 100%;
  height: 160px;
  object-fit: cover;
}
.presets-picture--none {
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(var(--v-theme-on-surface), 0.06);
}
@media (pointer: coarse) {
  .presets-card :deep(.v-btn) {
    min-height: 44px;
  }
}
</style>
