<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Frame of a tile: heading, link, loading and errors. The content is a component below tiles/, for a plugin
// PluginTile.vue or its own display (sdk.tiles), which PluginTile.vue replaces if it fails.
import { type Component, computed, onMounted, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import type { DashboardTile, PluginTileData } from '../../api/types/dashboard';
import { linkTarget } from '../../backendLink';
import ExtensionBoundary from '../../extensions/ExtensionBoundary.vue';
import { tileFor } from '../../extensions/registry';
import { useSessionStore } from '../../stores/session';
import { tileError, tileLink } from './dashboard';
import DemandTile from './tiles/DemandTile.vue';
import LastOrdersTile from './tiles/LastOrdersTile.vue';
import NewsTile from './tiles/NewsTile.vue';
import NoteTile from './tiles/NoteTile.vue';
import OnlineTile from './tiles/OnlineTile.vue';
import OssTile from './tiles/OssTile.vue';
import PluginTile from './tiles/PluginTile.vue';
import ReviewsTile from './tiles/ReviewsTile.vue';
import SalesTile from './tiles/SalesTile.vue';
import SetupTile from './tiles/SetupTile.vue';
import TodoTile from './tiles/TodoTile.vue';

const TILES: Readonly<Record<string, Component>> = {
  setup: SetupTile,
  todo: TodoTile,
  sales: SalesTile,
  last: LastOrdersTile,
  note: NoteTile,
  online: OnlineTile,
  reviews: ReviewsTile,
  demand: DemandTile,
  oss: OssTile,
  news: NewsTile,
};

const props = defineProps<{
  tile: DashboardTile;
  /** Loads the data again when it changes */
  refresh: number;
}>();
const { t } = useI18n();
const session = useSessionStore();
const router = useRouter();
const id = useId();

const data = ref<Record<string, unknown> | null>(null);
const error = ref<string | null>(null);
const loading = ref(false);

const content = computed(() => (props.tile.plugin === null ? TILES[props.tile.name] ?? PluginTile : PluginTile));
/** Only of the plugin the tile belongs to */
const own = computed(() => {
  const found = props.tile.plugin === null ? null : tileFor(props.tile.name);

  return found?.owner.plugin === props.tile.plugin ? found : null;
});
const heading = computed(() => props.tile.label ?? t(`dashboard.tile.${props.tile.name}`));
const link = computed(() => {
  if (props.tile.plugin === null) {
    const found = tileLink(props.tile.name, session.menu, session.can);
    return found && { label: t(found.label), to: found.to };
  }
  const { link: target = null, linkLabel = null } = (data.value ?? {}) as Partial<PluginTileData>;
  const to = linkTarget(target, session.menu, (name) => router.hasRoute(name));

  return to !== null && linkLabel !== null ? { label: linkLabel, to } : null;
});

async function load(): Promise<void> {
  if (loading.value) {
    return;
  }
  loading.value = true;
  try {
    data.value = (await session.api().get<{ data: Record<string, unknown> }>(`/dashboard/tiles/${encodeURIComponent(props.tile.name)}`)).data;
    error.value = null;
  } catch (reason) {
    // Old figures are not shown as current ones
    data.value = null;
    error.value = tileError(reason);
  } finally {
    loading.value = false;
  }
}
onMounted(load);
// The note is input of the user, not a figure that gets old
watch(() => props.refresh, () => {
  if (props.tile.name !== 'note') {
    void load();
  }
});
</script>

<template>
  <v-card variant="outlined" tag="section" :aria-labelledby="id" :aria-busy="loading">
    <div class="d-flex flex-wrap align-center ga-2 px-4 pt-3">
      <h2 :id="id">{{ heading }}</h2>
      <v-chip v-if="tile.plugin !== null" size="x-small" label :title="tile.plugin">{{ t('dashboard.plugin') }}</v-chip>
      <v-spacer />
      <router-link v-if="link" :to="link.to" class="text-body-2 text-primary">{{ link.label }}</router-link>
    </div>
    <v-card-text>
      <div v-if="error" role="alert">
        <p class="my-0">{{ t(error) }}</p>
        <v-btn size="small" variant="tonal" class="mt-2" :aria-label="t('dashboard.retryTile', { name: heading })" @click="load">{{ t('dashboard.retry') }}</v-btn>
      </div>
      <v-progress-linear v-else-if="data === null" indeterminate :aria-label="t('dashboard.loadingTile', { name: heading })" />
      <ExtensionBoundary v-else-if="own" :component="own.component" :plugin="own.owner.label" :data="data">
        <PluginTile :data="data as unknown as PluginTileData" />
      </ExtensionBoundary>
      <component :is="content" v-else :data="data" />
    </v-card-text>
  </v-card>
</template>
