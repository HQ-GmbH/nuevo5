<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Settings of a theme for one shop: colours with contrast, fonts, logos and switches, in the tabs of the theme
// (docs/backend/shop-themes.md).
import { mdiPaletteSwatchOutline, mdiRestore } from '@mdi/js';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError, type Problem } from '../../api/client';
import type { ShopThemeCompiled, ShopThemeConfig, ThemeColors, ThemeConfigSet, ThemeTab } from '../../api/types/shop-themes';
import PageHeader from '../../components/PageHeader.vue';
import SandboxPreview from '../../components/SandboxPreview.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import ThemeColorPreview from './ThemeColorPreview.vue';
import ThemeConfigSetDialog from './ThemeConfigSetDialog.vue';
import ThemeFieldInput from './ThemeFieldInput.vue';
import { allFields, changedValues, namedTabs, tabOf, themeProblem } from './themes';

const CHECK_MS = 400;
const INFO = ' info';

const props = defineProps<{ id: string }>();
const { t, te, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();

const data = ref<ShopThemeConfig | null>(null);
const edit = ref<Record<string, unknown>>({});
const colors = ref<ThemeColors>({ colors: {}, contrast: [] });
const loading = ref(false);
const loadError = ref<string | null>(null);
const tab = ref<string | null>(null);
const setsOpen = ref(false);
const notice = ref<string | null>(null);

const classicModule = computed(() => findMenuItemByController(session.menu, 'Theme'));
const tabs = computed(() => namedTabs(data.value?.tabs ?? [], (section, name) => {
  const key = `themes.${section}.${name}`;

  return te(key) ? t(key) : null;
}));
const fields = computed(() => allFields(tabs.value));
const changes = computed(() => changedValues(data.value?.values ?? {}, edit.value));
const dirty = computed(() => Object.keys(changes.value).length > 0);
const customized = computed(() => fields.value.filter((field) => (edit.value[field.name] ?? null) !== null).length);

function apply(answer: ShopThemeConfig): void {
  data.value = answer;
  edit.value = { ...answer.values };
  colors.value = { colors: answer.colors, contrast: answer.contrast };
  if (tab.value === null || !answer.tabs.some((item) => item.name === tab.value)) {
    tab.value = answer.tabs[0]?.name ?? (answer.info === null ? null : INFO);
  }
}

const shopId = ref<number | null>(null);
function queryShop(): number | null {
  const id = Number(route.query.shop);

  return Number.isInteger(id) && id > 0 ? id : null;
}
function path(suffix = ''): string {
  return `/shop-themes/${props.id}/config${suffix}${shopId.value === null ? '' : `?shopId=${shopId.value}`}`;
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<{ values: Record<string, unknown> }, ShopThemeConfig & ShopThemeCompiled>({
  path,
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    apply(answer);
    notice.value = [
      answer.compiledShopIds.length > 0 ? t('themes.config.compiled') : answer.usage === 'none' ? t('themes.config.notVisible') : null,
      answer.cachesCleared ? null : t('themes.cachesLeft'),
    ].filter(Boolean).join(' ') || null;
  },
  problemKey: (problem: Problem) => themeProblem(problem),
});
const { confirmLeave } = useUnsavedChanges(() => dirty.value);

let loads = 0;
async function load(): Promise<void> {
  const turn = ++loads;
  loading.value = true;
  loadError.value = null;
  notice.value = null;
  clear();
  try {
    const answer = await session.api().get<ShopThemeConfig>(path());
    if (turn === loads) {
      apply(answer);
      shopId.value = answer.shopId;
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (turn === loads) {
      data.value = null;
      const own = themeProblem(error.problem);
      loadError.value = own === null ? t(problemKey(error.problem)) : t(...own);
    }
  } finally {
    if (turn === loads) {
      loading.value = false;
    }
  }
}
watch(() => props.id, () => {
  shopId.value = queryShop();
  tab.value = null;
  data.value = null;
  void load();
}, { immediate: true });

function changeShop(id: number | number[] | null): void {
  if (typeof id === 'number' && id !== shopId.value) {
    shopId.value = id;
    void router.replace({ query: { ...route.query, shop: String(id) } });
    void load();
  }
}

// Colours of values not saved yet: calculated on the server, as only it knows the functions of the style sheet
let timer: ReturnType<typeof setTimeout> | undefined;
let checks = 0;
watch(changes, (values, before) => {
  if (JSON.stringify(values) === JSON.stringify(before)) {
    return;
  }
  clearTimeout(timer);
  const turn = ++checks;
  const relevant = Object.fromEntries(Object.entries(values).filter(([name]) => fields.value.find((field) => field.name === name)?.type === 'color'));
  if (Object.keys(relevant).length === 0) {
    // Other fields may still be changed, but the colours are the saved ones again
    if (data.value !== null) {
      colors.value = { colors: data.value.colors, contrast: data.value.contrast };
    }
    return;
  }
  timer = setTimeout(async () => {
    try {
      const answer = await session.api().post<ThemeColors>(path('/check'), { values: relevant });
      if (turn === checks) {
        colors.value = answer;
      }
    } catch (error) {
      // e.g. a colour not typed to the end; saving names the mistake
      if (!(error instanceof ApiError)) {
        throw error;
      }
    }
  }, CHECK_MS);
});
onBeforeUnmount(() => {
  clearTimeout(timer);
  loads++;
  checks++;
});

async function submit(force = false): Promise<void> {
  notice.value = null;
  const sent = changes.value;
  if (!(await save({ values: sent }, force)) && errors.value.length > 0 && data.value !== null) {
    // the wrong field may be in another tab
    const open = tabs.value.find((item) => item.name === tab.value);
    if (!open || !errors.value.some((error) => errorTab(error.field) === open.name)) {
      tab.value = errorTab(errors.value[0]?.field ?? '') ?? tab.value;
    }
  }
}

function errorTab(field: string): string | null {
  return tabOf(field, data.value?.tabs ?? []);
}

function tabErrors(item: ThemeTab): number {
  return errors.value.filter((error) => errorTab(error.field) === item.name).length;
}

function applySet(set: ThemeConfigSet, count: number): void {
  const known = new Set(fields.value.map((field) => field.name));
  edit.value = { ...edit.value, ...Object.fromEntries(Object.entries(set.values).filter(([name]) => known.has(name))) };
  notice.value = t('themes.sets.applied', { name: set.name, count });
}

async function resetAll(): Promise<void> {
  if (await ask({ title: t('themes.config.resetAllTitle'), text: t('themes.config.resetAllText', customized.value), confirmLabel: t('themes.config.resetAllConfirm'), danger: true })) {
    edit.value = Object.fromEntries(Object.keys(edit.value).map((name) => [name, null]));
    notice.value = t('themes.config.resetAllDone');
  }
}

/** Heading above several groups, shown once */
function sectionOf(item: ThemeTab, index: number): string | null {
  const section = item.groups[index]?.section ?? null;

  return section !== null && section !== item.groups[index - 1]?.section ? section : null;
}
</script>

<template>
  <PageHeader :title="data ? t('themes.config.titleFor', { theme: data.name }) : t('themes.config.title')" :subtitle="t('themes.config.intro')" :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'shop-themes' }">{{ t('themes.back') }}</v-btn>
      <v-btn v-if="data?.hasConfigSets" variant="tonal" :prepend-icon="mdiPaletteSwatchOutline" @click="setsOpen = true">{{ t('themes.sets.open') }}</v-btn>
      <v-btn variant="text" :prepend-icon="mdiRestore" :disabled="customized === 0 || saving" @click="resetAll">{{ t('themes.config.resetAll') }}</v-btn>
      <v-btn color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading" @click="submit()">{{ t('themes.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">
    {{ loadError }}
    <v-btn size="small" variant="text" @click="load">{{ t('themes.retry') }}</v-btn>
  </v-alert>
  <ShopSelect main-only :model-value="shopId" :label="t('themes.shop')" :hint="t('themes.config.shopHint')" :confirm-change="confirmLeave" :disabled="saving" class="shop mb-4" @update:model-value="changeShop" />
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
  <v-alert v-if="notice" type="info" variant="tonal" density="compact" class="mb-4" role="status">{{ notice }}</v-alert>
  <p v-if="saving" role="status">{{ t('themes.working') }}</p>
  <v-progress-linear v-if="loading" indeterminate class="mb-4" :aria-label="t('themes.config.title')" />

  <template v-if="data">
    <v-alert v-if="data.usage !== 'active'" type="info" variant="tonal" density="compact" class="mb-4">{{ t(`themes.config.usage.${data.usage}`) }}</v-alert>

    <v-tabs v-model="tab" show-arrows class="mb-4" :aria-label="t('themes.config.title')">
      <v-tab v-for="(item, index) in tabs" :id="`theme-tab-${index}`" :key="item.name" :value="item.name" :aria-controls="`theme-panel-${index}`">
        {{ item.title ?? t('themes.config.general') }}
        <v-chip v-if="tabErrors(item) > 0" color="error" size="x-small" class="ml-2">{{ t('themes.config.errors', tabErrors(item)) }}</v-chip>
      </v-tab>
      <v-tab v-if="data.info !== null" id="theme-tab-info" :value="INFO" aria-controls="theme-panel-info">{{ t('themes.config.info') }}</v-tab>
    </v-tabs>

    <v-form :disabled="saving" @submit.prevent="submit()">
      <div v-for="(item, position) in tabs" v-show="tab === item.name" :id="`theme-panel-${position}`" :key="item.name" role="tabpanel" :aria-labelledby="`theme-tab-${position}`">
        <v-card v-if="item.groups.some((group) => group.fields.some((field) => field.type === 'color'))" tag="section" class="mb-4">
          <v-card-title tag="h2">{{ t('themes.sketch.title') }}</v-card-title>
          <v-card-text class="d-flex flex-wrap ga-6">
            <ThemeColorPreview :colors="colors.colors" />
            <div class="legibility">
              <p>{{ t('themes.contrast.intro') }}</p>
              <v-alert :type="colors.contrast.length > 0 ? 'warning' : 'success'" variant="tonal" density="compact">{{ t('themes.contrast.count', colors.contrast.length) }}</v-alert>
              <p class="mt-3 mb-0">{{ t('themes.color.hint') }}</p>
            </div>
          </v-card-text>
        </v-card>
        <template v-for="(group, index) in item.groups" :key="group.name">
          <h2 v-if="sectionOf(item, index)" class="mt-6 mb-3">{{ sectionOf(item, index) }}</h2>
          <v-card tag="section" class="mb-4">
            <v-card-title v-if="group.title" :tag="group.section ? 'h3' : 'h2'" class="text-wrap">{{ group.title }}</v-card-title>
            <v-card-text class="fields">
              <ThemeFieldInput
                v-for="field in group.fields"
                :key="field.name"
                v-model="edit[field.name]"
                :field="field"
                :fields="fields"
                :color="colors.colors[field.name]"
                :contrast="colors.contrast"
                :error-messages="fieldErrors(field.name)"
                :class="{ wide: ['textarea', 'html'].includes(field.type) }"
              />
            </v-card-text>
          </v-card>
        </template>
      </div>
      <button type="submit" class="d-none" tabindex="-1" aria-hidden="true" />
    </v-form>
    <div v-if="data.info !== null" v-show="tab === INFO" id="theme-panel-info" role="tabpanel" aria-labelledby="theme-tab-info">
      <SandboxPreview v-if="tab === INFO" :key="locale" :html="data.info" :title="t('themes.config.info')" :devices="false" />
    </div>

    <ThemeConfigSetDialog v-model:open="setsOpen" :theme-id="data.id" :fields="fields" :values="edit" @chosen="applySet" />
  </template>
</template>

<style scoped>
.shop {
  max-width: 420px;
}
.legibility {
  flex: 1 1 280px;
  max-width: 560px;
}
.fields {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(320px, 100%), 1fr));
  gap: 24px;
}
.wide {
  grid-column: 1 / -1;
}
</style>
