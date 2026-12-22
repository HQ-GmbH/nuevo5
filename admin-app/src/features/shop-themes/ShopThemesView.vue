<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Themes of the shops: which shop has which theme, assign, preview, settings, create, upload and delete
// (docs/backend/shop-themes.md).
import { mdiCheckCircle, mdiCogOutline, mdiDotsVertical, mdiEyeOffOutline, mdiEyeOutline, mdiMagnify, mdiPaletteOutline, mdiPlus, mdiRefresh, mdiUpload } from '@mdi/js';
import { computed, inject, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { ShopTheme, ShopThemeCompiled, ShopThemeList, ShopThemeShop, ShopThemeUpload } from '../../api/types/shop-themes';
import PageHeader from '../../components/PageHeader.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { type AdminConfig, apiUrl } from '../../config';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import ThemeCreateDialog from './ThemeCreateDialog.vue';
import ThemeInfoDialog from './ThemeInfoDialog.vue';
import { readPreviews, themeProblem, visibleThemes, writePreviews } from './themes';
import ThemeUploadDialog from './ThemeUploadDialog.vue';

const { t, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const config = inject<AdminConfig>('config');
const storage = typeof sessionStorage === 'undefined' ? undefined : sessionStorage;

const list = ref<ShopThemeList | null>(null);
const loading = ref(false);
const loadError = ref<string | null>(null);
const shopId = ref<number | null>(null);
const search = ref('');
/** Theme an action runs for; 0: an action of the page */
const busy = ref<number | null>(null);
const message = ref<{ type: 'success' | 'error' | 'warning'; text: string } | null>(null);
const previews = ref(readPreviews(storage));
const previewLink = ref<string | null>(null);
const creating = ref(false);
const uploading = ref(false);
const infoOpen = ref(false);
const infoTheme = ref<ShopTheme | null>(null);
/** Pictures that could not be loaded */
const broken = ref(new Set<number>());

const classicModule = computed(() => findMenuItemByController(session.menu, 'Theme'));
const shops = computed(() => list.value?.shops ?? []);
const shop = computed<ShopThemeShop | null>(() => shops.value.find((item) => item.id === shopId.value) ?? null);
const shopItems = computed(() => shops.value.map((item) => ({ value: item.id, title: item.active ? item.name : t('themes.shopInactive', { shop: item.name }) })));
const themes = computed(() => visibleThemes(list.value?.data ?? [], shop.value, search.value, locale.value));
const currentTheme = computed(() => list.value?.data.find((item) => item.id === shop.value?.themeId) ?? null);
const previewTheme = computed(() => list.value?.data.find((item) => item.id === previews.value[String(shopId.value)]) ?? null);
const missing = computed(() => (list.value?.data ?? []).filter((item) => !item.available && item.usedBy.length > 0));
const mayCreate = computed(() => session.can('theme', 'createTheme'));
const mayUpload = computed(() => session.can('theme', 'uploadTheme'));

function errorText(error: unknown): string {
  if (!(error instanceof ApiError)) {
    throw error;
  }
  const own = themeProblem(error.problem);

  return own === null ? t(problemKey(error.problem)) : t(...own);
}

function takeOver(answer: ShopThemeList): void {
  list.value = answer;
  if (!answer.shops.some((item) => item.id === shopId.value)) {
    shopId.value = (answer.shops.find((item) => item.default) ?? answer.shops[0])?.id ?? null;
  }
}

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    takeOver(await session.api().get<ShopThemeList>('/shop-themes'));
  } catch (error) {
    loadError.value = errorText(error);
  } finally {
    loading.value = false;
  }
}
void load();

/** Runs an action once; its error becomes the message of the page. */
async function run(id: number, action: () => Promise<void>): Promise<void> {
  if (busy.value !== null) {
    return;
  }
  busy.value = id;
  message.value = null;
  previewLink.value = null;
  try {
    await action();
  } catch (error) {
    message.value = { type: 'error', text: errorText(error) };
  } finally {
    busy.value = null;
  }
}

/** Success with the hint that the caches are left to the user, if clearing them failed */
function success(text: string, answer?: ShopThemeCompiled): void {
  message.value = answer?.cachesCleared === false ? { type: 'warning', text: `${text} ${t('themes.cachesLeft')}` } : { type: 'success', text };
}

function refresh(): Promise<void> {
  return run(0, async () => {
    takeOver(await session.api().post<ShopThemeList>('/shop-themes/refresh'));
    success(t('themes.refreshed'));
  });
}

async function assign(theme: ShopTheme, force = false): Promise<void> {
  const target = shop.value;
  if (target === null) {
    return;
  }
  const question = target.active ? 'themes.assign.text' : 'themes.assign.textInactive';
  if (!force && !(await ask({ title: t('themes.assign.title', { theme: theme.name, shop: target.name }), text: t(question, { theme: theme.name, shop: target.name }), confirmLabel: t('themes.assign.confirm') }))) {
    return;
  }
  let conflict = false;
  await run(theme.id, async () => {
    try {
      const answer = await session.api().put<ShopThemeCompiled>(`/shop-themes/assignments/${target.id}`, { themeId: theme.id, changed: target.changed, ...(force ? { force: true } : {}) });
      forgetPreview(target.id);
      await load();
      success(t('themes.assign.done', { theme: theme.name, shop: target.name }), answer);
    } catch (error) {
      if (!(error instanceof ApiError) || error.problem.code !== 'changed') {
        throw error;
      }
      conflict = true;
    }
  });
  if (conflict) {
    await load();
    if (await ask({ title: t('themes.assign.conflictTitle'), text: t('themes.assign.conflictText', { shop: target.name, current: currentTheme.value?.name ?? '–', theme: theme.name }), confirmLabel: t('themes.assign.confirm') })) {
      await assign(theme, true);
    }
  }
}

function forgetPreview(id: number): void {
  const { [String(id)]: _ended, ...rest } = previews.value;
  previews.value = rest;
  writePreviews(storage, rest);
}

async function startPreview(theme: ShopTheme): Promise<void> {
  const target = shop.value;
  if (target === null || busy.value !== null) {
    return;
  }
  // the tab must be opened by the click itself, browsers block it after an answer
  const tab = window.open('', '_blank');
  if (tab) {
    tab.opener = null;
  }
  await run(theme.id, async () => {
    try {
      const { url } = await session.api().post<{ url: string }>('/shop-themes/previews', { themeId: theme.id, shopId: target.id });
      previews.value = { ...previews.value, [String(target.id)]: theme.id };
      writePreviews(storage, previews.value);
      if (tab) {
        tab.location.href = url;
      } else {
        previewLink.value = url;
      }
    } catch (error) {
      tab?.close();
      throw error;
    }
  });
}

function stopPreview(): Promise<void> {
  return run(0, async () => {
    if (shop.value !== null) {
      await session.api().delete(`/shop-themes/previews/${shop.value.id}`);
      forgetPreview(shop.value.id);
      success(t('themes.preview.ended', { shop: shop.value.name }));
    }
  });
}

async function remove(theme: ShopTheme): Promise<void> {
  if (await ask({ title: t('themes.delete.title', { theme: theme.name }), text: t('themes.delete.text', { folder: theme.directory ?? theme.key }), confirmLabel: t('themes.delete.confirm'), danger: true })) {
    await run(theme.id, async () => {
      await session.api().delete(`/shop-themes/${theme.id}`);
      await load();
      success(t('themes.delete.done', { theme: theme.name }));
    });
  }
}

async function created(theme: ShopTheme): Promise<void> {
  await load();
  success(t('themes.create.done', { theme: theme.name, folder: theme.directory ?? theme.key }));
}

async function uploaded(answer: ShopThemeUpload): Promise<void> {
  await load();
  success(t(answer.replaced ? 'themes.upload.replaced' : 'themes.upload.done', { theme: answer.theme.name }), answer);
}

function showInfo(theme: ShopTheme): void {
  infoTheme.value = theme;
  infoOpen.value = true;
}

function assignable(theme: ShopTheme): boolean {
  return theme.available && theme.supported && theme.id !== shop.value?.themeId;
}

/** Shops with the theme, without the one shown as active already */
function otherUses(theme: ShopTheme): string[] {
  return theme.usedBy.filter((use) => use.kind === 'documents' || use.shopId !== shopId.value)
    .map((use) => (use.kind === 'documents' ? t('themes.usedForDocuments', { shop: use.shopName }) : use.shopName));
}
</script>

<template>
  <PageHeader :title="t('themes.title')" :subtitle="t('themes.intro')" :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null">
    <template #actions>
      <v-btn v-if="session.can('theme', 'configureSystem')" variant="text" :prepend-icon="mdiCogOutline" :to="{ name: 'shop-themes-settings' }">{{ t('themes.settings.title') }}</v-btn>
      <v-btn variant="text" :prepend-icon="mdiRefresh" :loading="busy === 0" @click="refresh">{{ t('themes.refresh') }}</v-btn>
      <v-btn v-if="mayUpload" variant="tonal" :prepend-icon="mdiUpload" :disabled="list === null || list.filesBlocked !== null" @click="uploading = true">{{ t('themes.upload.open') }}</v-btn>
      <v-btn v-if="mayCreate" variant="tonal" :prepend-icon="mdiPlus" :disabled="list === null || list.filesBlocked !== null" @click="creating = true">{{ t('themes.create.open') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">
    {{ loadError }}
    <v-btn size="small" variant="text" @click="load">{{ t('themes.retry') }}</v-btn>
  </v-alert>
  <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-4 message" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>
  <v-alert v-if="previewLink" type="info" variant="tonal" class="mb-4" role="status">
    {{ t('themes.preview.blocked') }} <a :href="previewLink" target="_blank" rel="noopener" @click="previewLink = null">{{ t('themes.preview.openLink') }}</a>
  </v-alert>
  <v-progress-linear v-if="loading" indeterminate class="mb-4" :aria-label="t('themes.title')" />

  <template v-if="list">
    <v-alert v-if="missing.length > 0" type="warning" variant="tonal" class="mb-4">{{ t('themes.missingFiles', { names: missing.map((item) => item.name).join(', ') }) }}</v-alert>
    <v-alert v-if="list.unregistered.length > 0" type="info" variant="tonal" class="mb-4">{{ t('themes.unregistered', { names: list.unregistered.join(', ') }) }}</v-alert>
    <v-alert v-if="list.filesBlocked !== null && (mayCreate || mayUpload)" type="info" variant="tonal" density="compact" class="mb-4">{{ t(`themes.blocked.${list.filesBlocked}`) }}</v-alert>

    <v-card tag="section" class="mb-4">
      <v-card-text class="d-flex flex-wrap align-center ga-4">
        <v-select v-if="shops.length > 1" v-model="shopId" :items="shopItems" :label="t('themes.shop')" :hint="t('themes.shopHint')" persistent-hint class="choice" />
        <div class="flex-grow-1">
          <p v-if="shop" class="mb-0">
            <strong>{{ shop.name }}:</strong>
            {{ currentTheme ? t('themes.current', { theme: currentTheme.name }) : t('themes.currentNone') }}
          </p>
          <p v-if="shop && !shop.active" class="mb-0 text-medium-emphasis">{{ t('themes.inactiveHint') }}</p>
        </div>
        <v-text-field v-model="search" type="search" :label="t('themes.search')" :prepend-inner-icon="mdiMagnify" clearable hide-details class="choice" @click:clear="search = ''" />
      </v-card-text>
      <v-card-text v-if="previewTheme" class="pt-0">
        <v-alert type="info" variant="tonal" density="compact">
          {{ t('themes.preview.running', { theme: previewTheme.name }) }}
          <v-btn size="small" variant="tonal" class="ml-2" :prepend-icon="mdiEyeOffOutline" @click="stopPreview">{{ t('themes.preview.stop') }}</v-btn>
        </v-alert>
      </v-card-text>
    </v-card>

    <p v-if="themes.length === 0" class="empty">{{ t('themes.empty') }}</p>
    <ul class="tiles" :aria-label="t('themes.title')">
      <li v-for="theme in themes" :key="theme.id">
        <v-card tag="article" class="tile" :class="{ 'tile--active': theme.id === shop?.themeId }" :aria-labelledby="`theme-${theme.id}`">
          <div class="picture">
            <img v-if="theme.hasImage && config && !broken.has(theme.id)" :src="apiUrl(config, `/shop-themes/${theme.id}/image`)" alt="" loading="lazy" @error="broken.add(theme.id)">
            <v-icon v-else :icon="mdiPaletteOutline" size="64" aria-hidden="true" />
          </div>
          <v-card-title :id="`theme-${theme.id}`" tag="h2" class="text-wrap">{{ theme.name }}</v-card-title>
          <v-card-text class="flex-grow-1">
            <div class="d-flex flex-wrap ga-2 mb-2">
              <v-chip v-if="theme.id === shop?.themeId" color="success" size="small" :prepend-icon="mdiCheckCircle">{{ t('themes.badge.active') }}</v-chip>
              <v-chip v-if="theme.id === previewTheme?.id" color="info" size="small" :prepend-icon="mdiEyeOutline">{{ t('themes.badge.preview') }}</v-chip>
              <v-chip v-if="!theme.available" color="error" size="small">{{ t('themes.badge.missing') }}</v-chip>
              <v-chip v-else-if="!theme.supported" color="warning" size="small">{{ t('themes.badge.unsupported') }}</v-chip>
              <v-chip size="small" variant="outlined">{{ theme.bundled ? t('themes.badge.bundled') : theme.plugin !== null ? t('themes.badge.plugin', { plugin: theme.plugin }) : t('themes.badge.own') }}</v-chip>
            </div>
            <p v-if="theme.description" class="description mb-2">{{ theme.description }}</p>
            <p v-if="theme.parentName" class="text-body-2 mb-1">{{ t('themes.basedOn', { theme: theme.parentName }) }}</p>
            <p v-if="otherUses(theme).length > 0" class="text-body-2 mb-0">{{ t('themes.usedBy', { shops: otherUses(theme).join(', ') }) }}</p>
          </v-card-text>
          <v-card-actions class="flex-wrap">
            <v-btn v-if="session.can('theme', 'configureTheme') && theme.available && theme.supported && theme.configurable" :variant="theme.id === shop?.themeId ? 'flat' : 'text'" color="primary" :to="{ name: 'shop-theme', params: { id: String(theme.id) }, query: shopId === null ? {} : { shop: String(shopId) } }" :aria-label="t('themes.configureFor', { theme: theme.name })">{{ t('themes.configure') }}</v-btn>
            <v-btn v-if="session.can('theme', 'changeTheme') && shop && assignable(theme)" variant="tonal" :loading="busy === theme.id" :disabled="busy !== null && busy !== theme.id" :aria-label="t('themes.assign.openFor', { theme: theme.name })" @click="assign(theme)">{{ t('themes.assign.open') }}</v-btn>
            <v-btn v-if="session.can('theme', 'preview') && shop?.active && assignable(theme)" variant="text" :disabled="busy !== null" :aria-label="t('themes.preview.openFor', { theme: theme.name })" @click="startPreview(theme)">{{ t('themes.preview.open') }}</v-btn>
            <v-spacer />
            <v-menu>
              <template #activator="{ props: activator }">
                <v-btn v-bind="activator" :icon="mdiDotsVertical" size="small" variant="text" :aria-label="t('themes.moreFor', { theme: theme.name })" />
              </template>
              <v-list>
                <v-list-item @click="showInfo(theme)">{{ t('themes.info.open') }}</v-list-item>
                <v-list-item v-if="mayCreate && theme.deletable" base-color="error" @click="remove(theme)">{{ t('themes.delete.open') }}</v-list-item>
              </v-list>
            </v-menu>
          </v-card-actions>
        </v-card>
      </li>
    </ul>
  </template>

  <p v-if="busy !== null && busy > 0" class="working" role="status">{{ t('themes.working') }}</p>

  <ThemeCreateDialog v-if="list" v-model:open="creating" :themes="list.data" @created="created" />
  <ThemeUploadDialog v-model:open="uploading" @uploaded="uploaded" />
  <ThemeInfoDialog v-model:open="infoOpen" :theme="infoTheme" />
</template>

<style scoped>
.choice {
  flex: 1 1 260px;
  max-width: 420px;
}
.tiles {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));
  gap: 16px;
  padding: 0;
  list-style: none;
}
.tile {
  display: flex;
  flex-direction: column;
  height: 100%;
}
.tile--active {
  outline: 2px solid rgb(var(--v-theme-success));
}
.picture {
  display: flex;
  align-items: center;
  justify-content: center;
  aspect-ratio: 16 / 9;
  overflow: hidden;
  background: rgba(var(--v-theme-on-surface), 0.05);
}
.picture img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: top;
}
.description,
.message {
  overflow-wrap: anywhere;
}
.empty {
  padding: 32px 0;
  text-align: center;
}
.working {
  position: sticky;
  bottom: calc(var(--shell-bottom, 0px) + 16px);
  margin: 16px auto 0;
  padding: 8px 16px;
  width: fit-content;
  border-radius: 4px;
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.3);
}
</style>
