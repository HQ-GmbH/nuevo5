<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// "Startseite anpassen": choose and sort the tiles, only for the own account
import { mdiRestore } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { DashboardTile } from '../../api/types/dashboard';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import SortableList from '../../components/SortableList.vue';
import { problemKey, type SaveMessage } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { useSessionStore } from '../../stores/session';
import { arrangeTiles, type ChosenTile, loadTiles, settingsOf, tileError, useHomeSettings } from './dashboard';

const { t } = useI18n();
const session = useSessionStore();
const settings = useHomeSettings();

const tiles = ref<ChosenTile[]>([]);
const defaults = ref<DashboardTile[]>([]);
const loading = ref(true);
const loadError = ref<string | null>(null);
const saving = ref(false);
const message = ref<SaveMessage | null>(null);
/** Spoken after a click, as the preview changes elsewhere on the page */
const announcement = ref('');

const shown = computed(() => tiles.value.filter((tile) => tile.shown));
const state = (list: readonly ChosenTile[]): string => JSON.stringify(list.map(({ name, shown: visible }) => [name, visible]));
const saved = ref('');
const dirty = computed(() => state(tiles.value) !== saved.value);
useUnsavedChanges(() => dirty.value);

function label(tile: DashboardTile): string {
  return tile.label ?? t(`dashboard.tile.${tile.name}`);
}

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    defaults.value = await loadTiles(session.api(), settings);
    // the default must not be saved over a choice that could not be read
    if (!settings.loaded.value) {
      loadError.value = 'dashboard.error.failed';
      return;
    }
    tiles.value = arrangeTiles(defaults.value, settings.value.value);
    saved.value = state(tiles.value);
  } catch (error) {
    loadError.value = tileError(error);
  } finally {
    loading.value = false;
  }
}
onMounted(load);

function toggle(tile: ChosenTile, visible: boolean | null): void {
  tiles.value = tiles.value.map((entry) => (entry.name === tile.name ? { ...entry, shown: visible === true } : entry));
  message.value = null;
  announcement.value = t(visible === true ? 'dashboard.settings.shown' : 'dashboard.settings.hidden', { name: label(tile) });
}

function reset(): void {
  tiles.value = arrangeTiles(defaults.value, { tiles: [] });
  message.value = null;
  announcement.value = t('dashboard.settings.restored');
}

async function save(): Promise<void> {
  if (saving.value) {
    return;
  }
  if (shown.value.length === 0) {
    message.value = { type: 'error', text: t('dashboard.settings.none') };
    return;
  }
  saving.value = true;
  message.value = null;
  const sent = state(tiles.value);
  try {
    const chosen = tiles.value;
    await settings.saveNow((current) => settingsOf(chosen, current));
    saved.value = sent;
    message.value = { type: 'success', text: t('save.saved') };
  } catch (error) {
    message.value = { type: 'error', text: t(error instanceof ApiError ? problemKey(error.problem) : 'save.failed') };
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <PageHeader :title="t('dashboard.customize')" :subtitle="t('dashboard.settings.intro')">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'home' }" :active="false">{{ t('dashboard.settings.toHome') }}</v-btn>
      <v-btn variant="text" :prepend-icon="mdiRestore" :disabled="loading || loadError !== null" @click="reset">{{ t('dashboard.settings.reset') }}</v-btn>
      <v-btn color="primary" variant="flat" :loading="saving" :disabled="loading || loadError !== null || !dirty" @click="save">{{ t('dashboard.settings.save') }}</v-btn>
    </template>
  </PageHeader>

  <SaveMessages :message="message" :conflict="false" />
  <div class="d-sr-only" aria-live="polite">{{ announcement }}</div>

  <v-progress-linear v-if="loading" indeterminate :aria-label="t('dashboard.loading')" />
  <v-alert v-else-if="loadError" type="error" variant="tonal" role="alert">
    {{ t(loadError) }}
    <v-btn size="small" variant="text" @click="load">{{ t('dashboard.retry') }}</v-btn>
  </v-alert>
  <p v-else-if="tiles.length === 0" class="my-0">{{ t('dashboard.noRights') }}</p>
  <div v-else class="columns">
    <v-card variant="outlined" tag="section">
      <v-card-title tag="h2">{{ t('dashboard.settings.tiles') }}</v-card-title>
      <v-card-text>
        <SortableList v-model:items="tiles" item-key="name" :item-label="label" :label="t('dashboard.settings.tiles')" @reorder="message = null">
          <template #item="{ item }">
            <v-checkbox
              :model-value="item.shown"
              :label="label(item)"
              :messages="item.hint ?? (item.plugin === null ? t(`dashboard.tileHint.${item.name}`) : t('dashboard.settings.fromPlugin', { name: item.plugin }))"
              density="compact"
              @update:model-value="toggle(item, $event)"
            />
          </template>
          <template #actions="{ item }">
            <v-chip v-if="item.plugin !== null" size="x-small" label class="ms-2">{{ t('dashboard.plugin') }}</v-chip>
          </template>
        </SortableList>
        <p class="text-body-2 text-medium-emphasis mt-3 mb-0">{{ t('dashboard.settings.rights') }}</p>
      </v-card-text>
    </v-card>
    <v-card variant="outlined" tag="section">
      <v-card-title tag="h2">{{ t('dashboard.settings.preview') }}</v-card-title>
      <v-card-text>
        <p v-if="shown.length === 0" class="my-0">{{ t('dashboard.settings.none') }}</p>
        <ol v-else class="preview my-0">
          <li v-for="tile in shown" :key="tile.name" :class="{ 'preview__wide': tile.wide }">{{ label(tile) }}</li>
        </ol>
      </v-card-text>
    </v-card>
  </div>
</template>

<style scoped>
.columns {
  display: grid;
  gap: 16px;
  align-items: start;
  grid-template-columns: minmax(0, 1fr);
}
@media (min-width: 1280px) {
  .columns {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
.preview {
  display: grid;
  gap: 8px;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  list-style: none;
  padding: 0;
}
.preview li {
  padding: 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  overflow-wrap: anywhere;
}
.preview__wide {
  grid-column: span 2;
}
</style>
