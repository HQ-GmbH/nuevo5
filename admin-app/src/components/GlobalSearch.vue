<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Global search over pages, functions, orders, articles, customers, settings and what plugins add. To be used through
// globalSearch.ts, which loads the texts. Input with a list of suggestions (combobox): the focus stays in the input.
import { mdiClose, mdiMagnify } from '@mdi/js';
import { computed, nextTick, onBeforeUnmount, ref, useId, type VNode, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { useDisplay } from 'vuetify';
import type { SearchGroup } from '../api/types/dashboard';
import { askToClearCaches, CLEAR_RIGHTS } from '../clearCaches';
import { returnFocus } from '../focus';
import { buildNavigation } from '../navigation';
import { functionText, type HitGroup, matchTexts, MIN_LENGTH, mustWait, orderGroups, type SearchFunction, type SearchHit, type SearchNavEntry, searchPages, serverHits } from '../search';
import { useSessionStore } from '../stores/session';

const DELAY = 250;

const props = defineProps<{
  /** Main menu as the layout shows it */
  entries?: readonly SearchNavEntry[];
}>();
const open = defineModel<boolean>('open', { required: true });
const { t, locale } = useI18n();
const { xs } = useDisplay();
const session = useSessionStore();
const router = useRouter();
const id = useId();
returnFocus(open);

const term = ref('');
const input = ref<{ focus: () => void } | null>(null);
const list = ref<HTMLElement | null>(null);
/** Answer of the server and the text it belongs to */
const answer = ref<{ term: string; groups: SearchGroup[]; failed: boolean }>({ term: '', groups: [], failed: false });
const active = ref(0);
const trimmed = computed(() => (term.value ?? '').trim().slice(0, 100));
const loading = computed(() => trimmed.value.length >= MIN_LENGTH && answer.value.term !== trimmed.value);

const pages = computed(() => {
  const entries = props.entries ?? (() => {
    const { entries: main, others } = buildNavigation(session.menu, t, { admin: session.session?.user.role?.admin === true });
    return [...main, ...others];
  })();
  return searchPages(entries, session.menu, t('shell.help'));
});
const functions = computed(() => {
  const entry = (name: string, rights: SearchFunction['rights'], target: Pick<SearchHit, 'to' | 'run' | 'before'>): SearchFunction => {
    const label = t(`search.functions.${name}.label`);
    return { key: `function-${name}`, label, place: t(`search.functions.${name}.place`), rights, text: functionText(label, t(`search.functions.${name}.words`)), ...target };
  };
  return [
    entry('clearCaches', CLEAR_RIGHTS, { run: () => void askToClearCaches(), before: t('search.functions.clearCaches.before') }),
    entry('newArticle', [['article', 'save']], { to: { name: 'article-new' } }),
    entry('newCustomer', [['customer', 'create']], { to: { name: 'customer-new' } }),
    entry('customizeHome', [], { to: { name: 'home-settings' } }),
  ].filter(({ rights }) => rights.length === 0 || session.canAny(rights));
});

const groups = computed((): HitGroup[] => {
  const text = trimmed.value;
  if (text.length < MIN_LENGTH) {
    return [];
  }
  const context = { t, locale: locale.value, menu: session.menu, hasRoute: (name: string) => router.hasRoute(name) };
  // Hits of the previous text stay until the new ones arrive, so the list does not flicker while typing
  const server = answer.value.groups.map((group): HitGroup => ({ name: group.name, hits: serverHits(group, context), failed: group.failed }));

  return orderGroups([
    { name: 'pages', hits: matchTexts(pages.value, text), failed: false },
    { name: 'functions', hits: matchTexts(functions.value, text), failed: false },
    ...server,
  ], text);
});
const hits = computed(() => groups.value.flatMap((group) => group.hits));
const current = computed(() => hits.value[active.value] ?? null);
const status = computed(() => {
  if (trimmed.value.length < MIN_LENGTH) {
    return '';
  }
  return loading.value ? t('search.loading') : hits.value.length === 0 ? t('search.empty') : t('search.count', { n: hits.value.length }, hits.value.length);
});

function groupTitle(group: HitGroup): string {
  const plugin = answer.value.groups.find(({ name }) => name === group.name)?.plugin;
  return plugin ? t('search.group.plugin', { name: plugin }) : t(`search.group.${group.name}`);
}
function kind(group: HitGroup): string {
  return answer.value.groups.some(({ name, plugin }) => name === group.name && plugin !== null) ? t('search.plugin') : t(`search.kind.${group.name}`);
}
const optionId = (hit: SearchHit): string => `${id}-${hit.key.replace(/\s/g, '_')}`;

/** Vuetify would also give a "role" to the frame around the input, which has no other attributes of a combobox. */
function markCombobox({ el }: VNode): void {
  (el as HTMLElement | null)?.querySelector('input')?.setAttribute('role', 'combobox');
}

let timer: ReturnType<typeof setTimeout> | undefined;
let request = 0;
/** Enter was pressed before the answer to the present text arrived */
let openFirst = false;

async function ask(text: string): Promise<void> {
  const own = ++request;
  try {
    const { groups: found } = await session.api().get<{ groups: SearchGroup[] }>(`/search?q=${encodeURIComponent(text)}`);
    if (own === request) {
      answer.value = { term: text, groups: found, failed: false };
    }
  } catch {
    if (own === request) {
      answer.value = { term: text, groups: [], failed: true };
    }
  }
}

watch(trimmed, (text) => {
  clearTimeout(timer);
  active.value = 0;
  openFirst = false;
  // Answers of earlier requests are dropped
  request += 1;
  if (text.length < MIN_LENGTH) {
    answer.value = { term: '', groups: [], failed: false };
    return;
  }
  timer = setTimeout(() => void ask(text), DELAY);
});
// The choice stays on the same hit when further groups arrive
watch(hits, (value, before) => {
  const key = before[active.value]?.key;
  const index = active.value === 0 ? 0 : value.findIndex((hit) => hit.key === key);
  active.value = Math.max(0, index);
});
watch(open, (value) => {
  if (value) {
    term.value = '';
  } else {
    clearTimeout(timer);
    openFirst = false;
    request += 1;
  }
});
onBeforeUnmount(() => clearTimeout(timer));

watch(loading, (value) => {
  if (!value && openFirst) {
    openFirst = false;
    choose(current.value);
  }
}, { flush: 'post' });

function move(step: number): void {
  openFirst = false;
  if (hits.value.length === 0) {
    return;
  }
  active.value = (active.value + step + hits.value.length) % hits.value.length;
  void nextTick(() => list.value?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' }));
}

function choose(hit: SearchHit | null): void {
  if (hit === null) {
    return;
  }
  open.value = false;
  if (hit.run) {
    hit.run();
  } else if (hit.to) {
    void router.push(hit.to);
  }
}

function onEnter(event: KeyboardEvent): void {
  // Enter that finishes a composed character, e.g. an accent
  if (!event.isComposing) {
    event.preventDefault();
    if (loading.value && mustWait(current.value, trimmed.value)) {
      openFirst = true;
      return;
    }
    choose(current.value);
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="720" scrollable :fullscreen="xs" :aria-label="t('search.title')" @after-enter="input?.focus()">
    <v-card>
      <div class="d-flex align-center ga-2 pa-3">
        <v-text-field
          ref="input"
          v-model="term"
          :label="t('search.label')"
          :prepend-inner-icon="mdiMagnify"
          :loading="loading"
          type="search"
          maxlength="100"
          autocomplete="off"
          autofocus
          hide-details
          aria-autocomplete="list"
          aria-haspopup="listbox"
          :aria-expanded="hits.length > 0"
          :aria-controls="`${id}-list`"
          :aria-activedescendant="current ? optionId(current) : undefined"
          @vue:mounted="markCombobox"
          @keydown.down.prevent="move(1)"
          @keydown.up.prevent="move(-1)"
          @keydown.enter="onEnter"
        />
        <v-btn :icon="mdiClose" variant="text" :aria-label="t('search.close')" :title="t('search.close')" @click="open = false" />
      </div>
      <v-divider />
      <v-card-text class="results">
        <div class="d-sr-only" role="status">{{ status }}</div>
        <p v-if="trimmed.length < MIN_LENGTH" class="text-medium-emphasis my-0">{{ t('search.hint') }}</p>
        <p v-else-if="hits.length === 0 && !loading && !answer.failed" class="my-0">{{ t('search.empty') }}</p>
        <v-alert v-if="answer.failed && trimmed.length >= MIN_LENGTH" type="warning" variant="tonal" density="compact" class="mb-2" role="alert">{{ t('search.unavailable') }}</v-alert>
        <div v-show="hits.length > 0" :id="`${id}-list`" ref="list" role="listbox" :aria-label="t('search.results')">
          <div v-for="group in groups.filter((entry) => entry.hits.length > 0)" :key="group.name" role="group" :aria-label="groupTitle(group)">
            <div class="text-caption text-medium-emphasis mt-2" aria-hidden="true">{{ groupTitle(group) }}</div>
            <!-- The keys go to the input; a click with the mouse must not take the focus from it -->
            <div
              v-for="hit in group.hits"
              :id="optionId(hit)"
              :key="hit.key"
              role="option"
              class="hit"
              :class="{ 'hit--active': hit === current }"
              :aria-selected="hit === current"
              @mousedown.prevent
              @click="choose(hit)"
            >
              <div class="hit__text">
                <span class="font-weight-medium">{{ hit.label }}</span>
                <v-chip v-if="hit.plugin" size="x-small" label class="ms-2" :title="hit.plugin">{{ t('search.plugin') }}</v-chip>
                <div v-if="hit.place" class="text-body-2 text-medium-emphasis">{{ hit.place }}</div>
                <div v-if="hit.before" class="text-caption text-medium-emphasis">{{ t('search.before', { path: hit.before }) }}</div>
              </div>
              <kbd v-if="hit.shortcut" class="text-caption">{{ hit.shortcut }}</kbd>
              <span class="text-caption text-medium-emphasis">{{ kind(group) }}</span>
            </div>
          </div>
        </div>
        <p v-for="group in groups.filter((entry) => entry.failed)" :key="`failed-${group.name}`" class="text-body-2 mt-2 mb-0" role="alert">
          {{ groupTitle(group) }}: {{ t('search.failed') }}
        </p>
      </v-card-text>
      <v-divider />
      <p class="text-caption text-medium-emphasis pa-3 my-0">{{ t('search.footer') }}</p>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.results {
  min-height: 120px;
  max-height: 60vh;
}
.hit {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 44px;
  padding: 6px 8px;
  border-radius: 4px;
  border-inline-start: 3px solid transparent;
  cursor: pointer;
}
.hit:hover {
  background: rgba(var(--v-theme-on-surface), 0.04);
}
/* The bar marks the choice also without colour */
.hit--active {
  background: rgba(var(--v-theme-primary), 0.12);
  border-inline-start-color: rgb(var(--v-theme-primary));
}
.hit__text {
  flex: 1 1 auto;
  min-width: 0;
  overflow-wrap: anywhere;
}
</style>
