<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Warm-up of the finished pages (HTTP cache): which pages, how many at once, whether the cache is emptied before.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { MaintenanceEntry, MaintenanceRun, PageKind, PageKindList } from '../../api/types/maintenance-runs';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { pageCount, SPEEDS, startRights } from './maintenance';
import RunCard from './RunCard.vue';

defineProps<{ entry: MaintenanceEntry }>();
const emit = defineEmits<{ changed: [run: MaintenanceRun | null] }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();

const shopId = ref<number | null>(null);
const kinds = ref<PageKind[]>([]);
const selected = ref<string[]>([]);
const cacheActive = ref(true);
const clearFirst = ref(false);
const speed = ref<number>(2);
const loading = ref(false);
const failed = ref(false);
const saving = ref(false);
const saved = ref<'success' | 'error' | null>(null);
let turn = 0;

const total = computed(() => pageCount(kinds.value, selected.value));
const speeds = computed(() => SPEEDS.map((value) => ({ value, title: t(`maintenance.speed.${value}`) })));
const allowed = computed(() => session.canAny(startRights('http-warmup')));

function kindName(kind: string): string {
  return te(`maintenance.page.${kind}`) ? t(`maintenance.page.${kind}`) : kind;
}

async function load(): Promise<void> {
  if (!allowed.value) {
    return;
  }
  const current = ++turn;
  loading.value = true;
  failed.value = false;
  try {
    const answer = await session.api().get<PageKindList>(`/maintenance-runs/page-kinds${shopId.value === null ? '' : `?shopId=${shopId.value}`}`);
    if (current !== turn) {
      return;
    }
    // Another shop changes the numbers, not the choice
    if (kinds.value.length === 0) {
      selected.value = answer.data.filter((entry) => entry.selected).map((entry) => entry.kind);
    }
    kinds.value = answer.data;
    cacheActive.value = answer.cacheActive;
  } catch {
    failed.value = current === turn;
  } finally {
    if (current === turn) {
      loading.value = false;
    }
  }
}
watch(shopId, load, { immediate: true });

watch(selected, () => {
  saved.value = null;
});

async function save(): Promise<void> {
  saving.value = true;
  saved.value = null;
  try {
    await session.api().put('/maintenance-runs/page-kinds', { kinds: selected.value });
    saved.value = 'success';
  } catch {
    saved.value = 'error';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <RunCard
    v-model:shop-id="shopId"
    kind="http-warmup"
    :entry="entry"
    :options="{ kinds: selected, clearFirst, concurrency: speed }"
    :disabled="selected.length === 0 || loading"
    :question="{ text: t(clearFirst ? 'maintenance.pages.confirmClear' : 'maintenance.pages.confirm', { count: formatNumber(total, 0, locale) }) }"
    @changed="(run) => emit('changed', run)"
  >
    <v-alert v-if="!cacheActive" type="warning" variant="tonal" density="compact" class="mb-3">
      {{ t('maintenance.pages.inactive') }}
      <router-link :to="{ name: 'caches' }">{{ t('maintenance.pages.toCaches') }}</router-link>
    </v-alert>
    <v-alert v-if="failed" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">
      {{ t('maintenance.loadFailed') }}
      <v-btn size="small" variant="text" @click="load">{{ t('maintenance.retry') }}</v-btn>
    </v-alert>
    <v-progress-linear v-if="loading" indeterminate class="mb-2" :aria-label="t('maintenance.loading')" />
    <fieldset v-if="kinds.length > 0" class="kinds mb-3">
      <legend class="font-weight-medium mb-1">{{ t('maintenance.pages.legend') }}</legend>
      <div class="grid">
        <v-checkbox v-for="entryKind in kinds" :key="entryKind.kind" v-model="selected" :value="entryKind.kind" :label="t('maintenance.pages.option', { name: kindName(entryKind.kind), count: formatNumber(entryKind.count, 0, locale) })" density="compact" hide-details />
      </div>
      <p class="text-body-2 mt-2" role="status">{{ t('maintenance.pages.total', { count: formatNumber(total, 0, locale) }) }}</p>
      <div class="d-flex flex-wrap align-center ga-2">
        <v-btn size="small" variant="text" :loading="saving" :disabled="selected.length === 0" @click="save">{{ t('maintenance.pages.remember') }}</v-btn>
        <span v-if="saved" :role="saved === 'success' ? 'status' : 'alert'" class="text-body-2">{{ t(saved === 'success' ? 'maintenance.pages.remembered' : 'save.failed') }}</span>
      </div>
    </fieldset>
    <v-checkbox v-model="clearFirst" :label="t('maintenance.pages.clearFirst')" :hint="t('maintenance.pages.clearFirstHint')" persistent-hint density="compact" class="mb-4" />
    <v-select v-model="speed" :items="speeds" :label="t('maintenance.pages.speed')" :hint="t('maintenance.pages.speedHint')" persistent-hint class="speed mb-4" />
  </RunCard>
</template>

<style scoped>
.kinds {
  padding: 0;
  border: 0;
}
.grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
}
.speed {
  max-width: 420px;
}
</style>
