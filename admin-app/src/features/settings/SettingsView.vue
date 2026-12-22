<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Overview of the settings: all areas in groups, with a search over their fields. The search is in the address, so
// "back" from a form returns to the results.
import { mdiMagnify } from '@mdi/js';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { SettingsEntry, SettingsTree } from '../../api/types/settings';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { entryTarget, settingsRoute } from './settings';

const WAIT_MS = 300;
const SHOWN_MATCHES = 5;

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();

const fromAddress = (): string => (typeof route.query.q === 'string' ? route.query.q : '');
const search = ref(fromAddress());
const groups = ref<SettingsTree['data']>([]);
const loading = ref(false);
const loaded = ref(false);
const error = ref<string | null>(null);
/** Search text of the groups shown */
const shownSearch = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;
let latest = 0;

const classicTo = computed(() => {
  const entry = findMenuItemByController(session.menu, 'Config');
  return entry ? { name: 'legacy', params: { id: String(entry.id) } } : null;
});
const count = computed(() => groups.value.reduce((sum, group) => sum + group.items.length, 0));

async function load(): Promise<void> {
  const current = ++latest;
  const text = search.value.trim().slice(0, 100);
  loading.value = true;
  try {
    const { data } = await session.api().get<SettingsTree>(`/settings/forms${text !== '' ? `?q=${encodeURIComponent(text)}` : ''}`);
    if (current === latest) {
      groups.value = data;
      shownSearch.value = text;
      error.value = null;
      loaded.value = true;
    }
  } catch (failure) {
    if (current === latest) {
      error.value = failure instanceof ApiError && failure.problem.status === 403 ? t('settings.forbidden') : t('settings.loadFailed');
    }
  } finally {
    if (current === latest) {
      loading.value = false;
    }
  }
}

function isClassic(entry: SettingsEntry): boolean {
  return entry.kind === 'area' && settingsRoute(entry.name) === null;
}

watch(search, (value) => {
  clearTimeout(timer);
  timer = setTimeout(() => {
    void router.replace({ query: value.trim() !== '' ? { q: value.trim() } : {} });
    void load();
  }, WAIT_MS);
});
onMounted(load);
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
  <PageHeader :title="t('settings.title')" :subtitle="t('settings.intro')" :classic-to="classicTo" preview />

  <v-text-field
    :model-value="search"
    type="search"
    :label="t('settings.search')"
    :hint="t('settings.searchHint')"
    :prepend-inner-icon="mdiMagnify"
    :loading="loading"
    maxlength="100"
    persistent-hint
    clearable
    class="search mb-4"
    @update:model-value="(value: string | null) => { search = value ?? ''; }"
  />

  <v-alert v-if="error" type="error" variant="tonal" role="alert" class="mb-4">
    {{ error }}
    <v-btn size="small" variant="text" @click="load">{{ t('settings.retry') }}</v-btn>
  </v-alert>
  <p class="text-body-2 mb-2" role="status">{{ loaded && !error && shownSearch !== '' && count > 0 ? t('settings.results', count) : '' }}</p>
  <p v-if="loaded && !error && count === 0" role="status">{{ t('settings.empty') }}</p>

  <nav v-if="!error" :aria-label="t('settings.title')">
    <section v-for="group in groups" :key="group.name" class="mb-6" :aria-labelledby="`settings-${group.name}`">
      <h2 :id="`settings-${group.name}`" class="text-h6 mb-2">{{ group.label }}</h2>
      <ul class="entries">
        <li v-for="entry in group.items" :key="entry.name" class="entry">
          <router-link :to="entryTarget(entry)" class="entry__link">{{ entry.label }}</router-link>
          <v-chip v-if="isClassic(entry)" size="x-small" label class="ms-2">{{ t('settings.classicBadge') }}</v-chip>
          <v-chip v-else-if="entry.kind === 'plugin'" size="x-small" label class="ms-2">{{ t('settings.pluginBadge') }}</v-chip>
          <p v-if="entry.description" class="text-body-2 text-medium-emphasis mt-1 mb-0">{{ entry.description }}</p>
          <p v-if="entry.matches.length > 0" class="text-body-2 mt-1 mb-0">
            {{ t('settings.found') }}
            <template v-for="(match, index) in entry.matches.slice(0, SHOWN_MATCHES)" :key="match.name">
              <template v-if="index > 0">, </template><router-link :to="entryTarget(entry, match.name)">{{ match.label }}</router-link>
            </template>
            <template v-if="entry.matches.length > SHOWN_MATCHES"> {{ t('settings.more', { n: entry.matches.length - SHOWN_MATCHES }) }}</template>
          </p>
        </li>
      </ul>
    </section>
  </nav>
</template>

<style scoped>
.search {
  max-width: 560px;
}
.entries {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
  gap: 12px;
  padding: 0;
  list-style: none;
}
.entry {
  padding: 12px 16px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.entry a {
  color: rgb(var(--v-theme-primary));
}
.entry__link {
  font-weight: 500;
}
</style>
