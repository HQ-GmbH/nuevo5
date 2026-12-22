<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// How CSS and JavaScript of all themes are generated: small files for the live shop, help for developers
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { ShopThemeSettings } from '../../api/types/shop-themes';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

type Values = Omit<ShopThemeSettings, 'changed'>;
const LIVE = ['compressCss', 'compressJs'] as const;
const DEVELOPMENT = ['forceCompile', 'createSourceMap', 'reloadSnippets'] as const;

const { t } = useI18n();
const session = useSessionStore();

const stored = ref<ShopThemeSettings | null>(null);
const edit = ref<Values | null>(null);
const loadError = ref<string | null>(null);
const saved = ref(false);
const classicModule = computed(() => findMenuItemByController(session.menu, 'Theme'));
const mayRun = computed(() => session.can('performance', 'read'));

function apply(answer: ShopThemeSettings): void {
  const { changed: _changed, ...values } = answer;
  stored.value = answer;
  edit.value = values;
}

const dirty = computed(() => edit.value !== null && [...LIVE, ...DEVELOPMENT].some((name) => edit.value?.[name] !== stored.value?.[name]));
const { saving, conflict, message, save, fieldErrors, clear } = useSave<Values, ShopThemeSettings>({
  path: () => '/shop-themes/settings',
  changed: () => stored.value?.changed ?? null,
  done: (answer) => {
    apply(answer);
    saved.value = true;
  },
});
useUnsavedChanges(() => dirty.value);

async function load(): Promise<void> {
  loadError.value = null;
  clear();
  try {
    apply(await session.api().get<ShopThemeSettings>('/shop-themes/settings'));
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  }
}
void load();

async function submit(force = false): Promise<void> {
  if (edit.value !== null) {
    saved.value = false;
    await save(edit.value, force);
  }
}
</script>

<template>
  <PageHeader :title="t('themes.settings.title')" :subtitle="t('themes.settings.intro')" :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null">
    <template #actions>
      <v-btn v-if="session.can('theme', 'read')" variant="text" :to="{ name: 'shop-themes' }">{{ t('themes.back') }}</v-btn>
      <v-btn color="primary" variant="flat" :loading="saving" :disabled="!dirty" @click="submit()">{{ t('themes.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">
    {{ loadError }}
    <v-btn size="small" variant="text" @click="load">{{ t('themes.retry') }}</v-btn>
  </v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
  <v-alert v-if="saved && !dirty" type="info" variant="tonal" class="mb-4" role="status">
    {{ t('themes.settings.next') }}
    <v-btn v-if="mayRun" size="small" variant="tonal" class="ml-2" :to="{ name: 'maintenance-runs' }">{{ t('themes.settings.toRuns') }}</v-btn>
  </v-alert>

  <v-form v-if="edit" @submit.prevent="submit()">
    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('themes.settings.live') }}</v-card-title>
      <v-card-text>
        <p class="mb-2">{{ t('themes.settings.liveText') }}</p>
        <v-switch v-for="name in LIVE" :key="name" v-model="edit[name]" color="primary" :label="t(`themes.settings.${name}`)" :hint="t(`themes.settings.${name}Hint`)" persistent-hint class="mb-3" :error-messages="fieldErrors(name)" />
      </v-card-text>
    </v-card>
    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('themes.settings.development') }}</v-card-title>
      <v-card-text>
        <p class="mb-2">{{ t('themes.settings.developmentText') }}</p>
        <v-switch v-for="name in DEVELOPMENT" :key="name" v-model="edit[name]" color="primary" :label="t(`themes.settings.${name}`)" :hint="t(`themes.settings.${name}Hint`)" persistent-hint class="mb-3" :error-messages="fieldErrors(name)" />
        <v-alert v-if="edit.forceCompile" type="warning" variant="tonal" density="compact" role="status">{{ t('themes.settings.forceCompileWarning') }}</v-alert>
      </v-card-text>
    </v-card>
  </v-form>
</template>
