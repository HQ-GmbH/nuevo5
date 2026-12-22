<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Start page "Heute": the tiles the user has chosen. Every tile loads its data itself, so a slow or broken one does not
// hold up the others.
import { mdiTuneVariant } from '@mdi/js';
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useDisplay } from 'vuetify';
import PageHeader from '../../components/PageHeader.vue';
import { useSessionStore } from '../../stores/session';
import { ossColor, ossNeedsHint, type DatevOss } from '../datev/datev';
import { arrangeTiles, type ChosenTile, loadTiles, tileError, useHomeSettings } from './dashboard';
import DashboardTile from './DashboardTile.vue';

// Only for users who may see it
const SystemCheckHint = defineAsyncComponent(() => import('../system-check/SystemCheckHint.vue'));

/** Figures of a page that was left open are renewed when it is shown again. */
const REFRESH_AFTER = 5 * 60 * 1000;

const { t, locale } = useI18n();
const session = useSessionStore();
const settings = useHomeSettings();
const { xs } = useDisplay();

const tiles = ref<ChosenTile[] | null>(null);
const error = ref<string | null>(null);
const oss = ref<DatevOss | null>(null);
const refresh = ref(0);
const now = ref(new Date());

const today = computed(() => new Intl.DateTimeFormat(locale.value, { weekday: 'long', day: 'numeric', month: 'long' }).format(now.value));
/** On phones the figures of the day come first, as a short band. */
const shown = computed(() => {
  const list = (tiles.value ?? []).filter((tile) => tile.shown);
  return xs.value ? [...list.filter(({ name }) => name === 'sales'), ...list.filter(({ name }) => name !== 'sales')] : list;
});

async function load(): Promise<void> {
  error.value = null;
  try {
    tiles.value = arrangeTiles(await loadTiles(session.api(), settings), settings.value.value);
    void warnOss();
  } catch (reason) {
    error.value = tileError(reason);
  }
}

/** The threshold has consequences for the taxes: the warning appears although the user has hidden the tile. */
async function warnOss(): Promise<void> {
  const tile = tiles.value?.find(({ name }) => name === 'oss');
  if (tile === undefined || tile.shown) {
    return;
  }
  try {
    const { data } = await session.api().get<{ data: { active: boolean; oss: DatevOss } }>('/dashboard/tiles/oss');
    oss.value = data.active && ossNeedsHint(data.oss.status) ? data.oss : null;
  } catch {
    oss.value = null;
  }
}

function onVisible(): void {
  if (document.visibilityState === 'visible' && Date.now() - now.value.getTime() > REFRESH_AFTER) {
    now.value = new Date();
    refresh.value += 1;
  }
}
onMounted(() => {
  document.addEventListener('visibilitychange', onVisible);
  void load();
});
onBeforeUnmount(() => document.removeEventListener('visibilitychange', onVisible));
</script>

<template>
  <PageHeader :title="t('dashboard.title')" :subtitle="today">
    <template #actions>
      <v-btn variant="outlined" :prepend-icon="mdiTuneVariant" :to="{ name: 'home-settings' }">{{ t('dashboard.customize') }}</v-btn>
    </template>
  </PageHeader>

  <SystemCheckHint v-if="session.can('systeminfo', 'read')" />
  <v-alert v-if="oss" :type="ossColor(oss.status)" variant="tonal" class="mb-4" role="status">
    {{ t('datev.oss.homeHint', { text: t(`datev.oss.status.${oss.status}`, { percent: oss.percent }) }) }} {{ t('datev.oss.action') }}
    <router-link :to="{ name: 'datev-export' }" class="text-primary">{{ t('datev.toExport') }}</router-link>
  </v-alert>

  <v-alert v-if="error" type="error" variant="tonal" role="alert">
    {{ t(error) }}
    <v-btn size="small" variant="text" @click="load">{{ t('dashboard.retry') }}</v-btn>
  </v-alert>
  <v-progress-linear v-else-if="tiles === null" indeterminate :aria-label="t('dashboard.loading')" />
  <p v-else-if="tiles.length === 0" class="my-0">{{ t('dashboard.noRights') }}</p>
  <p v-else-if="shown.length === 0" class="my-0">{{ t('dashboard.allHidden') }}</p>
  <div v-else class="tiles">
    <DashboardTile v-for="tile in shown" :key="tile.name" :tile="tile" :refresh="refresh" :class="{ 'tiles__wide': tile.wide }" />
  </div>
</template>

<style scoped>
.tiles {
  display: grid;
  gap: 16px;
  grid-template-columns: minmax(0, 1fr);
}
@media (min-width: 960px) {
  .tiles {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .tiles__wide {
    grid-column: span 2;
  }
}
@media (min-width: 1280px) {
  .tiles {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}
</style>
