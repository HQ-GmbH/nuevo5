<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// All settings on one page: the pages of the menu and the forms of the classic basic settings in groups, with a search
// over their fields. The search is in the address, so "back" from a form returns to the results.
import { mdiMagnify } from '@mdi/js';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { SettingsTree } from '../../api/types/settings';
import PageHeader from '../../components/PageHeader.vue';
import { useNavigation } from '../../composables/useNavigation';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { overviewGroups } from './overview';

const WAIT_MS = 300;
const SHOWN_MATCHES = 5;

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();

const fromAddress = (): string => (typeof route.query.q === 'string' ? route.query.q : '');
const search = ref(fromAddress());
const navigation = useNavigation();
const tree = ref<SettingsTree['data']>([]);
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
const groups = computed(() => overviewGroups(navigation.value.areas, tree.value, shownSearch.value, t('settings.title')));
const count = computed(() => groups.value.reduce((sum, group) => sum + group.items.length, 0));

async function load(): Promise<void> {
  const current = ++latest;
  const text = search.value.trim().slice(0, 100);
  loading.value = true;
  try {
    const { data } = await session.api().get<SettingsTree>(`/settings/forms${text !== '' ? `?q=${encodeURIComponent(text)}` : ''}`);
    if (current === latest) {
      tree.value = data;
      shownSearch.value = text;
      error.value = null;
      loaded.value = true;
    }
  } catch (failure) {
    if (current === latest) {
      // without the right for the basic settings the pages of the menu are left
      error.value = failure instanceof ApiError && failure.problem.status === 403 ? null : t('settings.loadFailed');
      tree.value = [];
      shownSearch.value = text;
      loaded.value = true;
    }
  } finally {
    if (current === latest) {
      loading.value = false;
    }
  }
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
  <PageHeader :title="t('settings.heading')" :subtitle="t('settings.intro')" :classic-to="classicTo" preview />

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

  <nav :aria-label="t('settings.heading')">
    <section v-for="group in groups" :key="group.id" class="group" :aria-labelledby="`settings-${group.id}`">
      <h2 :id="`settings-${group.id}`">{{ t(`settings.group.${group.id}.title`) }}</h2>
      <p class="group__text">{{ t(`settings.group.${group.id}.text`) }}</p>
      <ul class="entries">
        <li v-for="item in group.items" :key="item.key" class="entry">
          <router-link :to="item.to" class="entry__link">{{ item.label }}</router-link>
          <v-chip v-if="item.plugin" size="x-small" label class="ms-2">{{ t('settings.pluginBadge') }}</v-chip>
          <span v-if="item.hint" class="entry__hint">{{ item.hint }}</span>
          <span v-if="item.was" class="entry__was">{{ t('nav.was', { place: item.was }) }}</span>
          <span v-if="item.matches.length > 0" class="entry__matches">
            {{ t('settings.found') }}
            <template v-for="(match, index) in item.matches.slice(0, SHOWN_MATCHES)" :key="index">
              <template v-if="index > 0">, </template><router-link :to="match.to">{{ match.label }}</router-link>
            </template>
            <template v-if="item.matches.length > SHOWN_MATCHES"> {{ t('settings.more', { n: item.matches.length - SHOWN_MATCHES }) }}</template>
          </span>
        </li>
      </ul>
    </section>
  </nav>
</template>

<style scoped>
.search {
  max-width: 560px;
}
.group {
  margin-bottom: 28px;
}
.group__text {
  margin: 2px 0 10px;
  color: rgb(var(--v-theme-muted));
}
.entries {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr));
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.entry {
  position: relative;
  padding: 12px 16px;
  border: 1px solid rgb(var(--v-border-color));
  border-radius: 12px;
}
.entry:hover {
  border-color: rgb(var(--v-theme-primary));
}
.entry a {
  color: rgb(var(--v-theme-primary));
}
.entry__link {
  font-weight: 600;
  text-decoration: none;
}
/* the whole card opens the page, the links to fields stay above */
.entry__link::after {
  content: '';
  position: absolute;
  inset: 0;
}
.entry__matches {
  position: relative;
  margin-top: 6px;
}
.entry__hint,
.entry__was,
.entry__matches {
  display: block;
}
.entry__hint {
  margin-top: 2px;
  color: rgb(var(--v-theme-muted));
}
.entry__was {
  font-size: 0.75rem;
  line-height: 1rem;
  color: rgb(var(--v-theme-primary));
}
</style>
