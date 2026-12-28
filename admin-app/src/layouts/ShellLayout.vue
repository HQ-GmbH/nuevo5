<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Header, main menu, open records and content area around every page except the sign-in (parent route in router.ts).
// Docs: docs/backend/shell.md
import { computed, defineAsyncComponent, getCurrentInstance, inject, onBeforeUnmount, onErrorCaptured, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, useRoute, useRouter } from 'vue-router';
import { useDisplay, useTheme } from 'vuetify';
import { askToClearCaches, CLEAR_RIGHTS, clearRequested } from '../clearCaches';
import AboutDialog from '../components/AboutDialog.vue';
import ErrorPage from '../components/ErrorPage.vue';
import MainNav from '../components/shell/MainNav.vue';
import MobileNav from '../components/shell/MobileNav.vue';
import OpenTabs from '../components/shell/OpenTabs.vue';
import { creatableRecords, FEEDBACK_URL, HELP_URL, type HelpItem, shopLinks } from '../components/shell/shellActions';
import ShellHeader from '../components/shell/ShellHeader.vue';
import { useShellNavigation, withArea } from '../components/shell/shellNavigation';
import { useRecordTabs } from '../composables/useRecordTabs';
import { useShops } from '../composables/useShops';
import { type AdminConfig, legacyBackendUrl } from '../config';
import { focusIfLost } from '../focus';
import { pageIsDirty } from '../dirtyPages';
import { extensionPages } from '../extensions/registry';
import { extensions, hasNotice } from '../extensions/state';
import { useMenuReload } from '../menuReload';
import { MODULES } from '../modules';
import { absentPluginPages, activeEntry, allEntries, entryRoute } from '../navigation';
import { missingRight } from '../pageAccess';
import { missingRecord, overviewPath } from '../missingRecord';
import { pageFailure, reportPageFailure, stopsPage } from '../pageFailure';
import { usePageTitle } from '../pageTitle';
import { passwordQuestion } from '../passwordPrompt';
import { extensionComponent, sharedComponent } from '../sharedComponent';
import { watchReadonlyControls } from '../readonlyControls';
import { watchScrollAreas } from '../scrollAreas';
import { useShellSettings, useViewSettings } from '../shellSettings';
import { navigationItems, openSearch, registerSearchProvider, type SearchItem, searchOpen } from '../shellSearch';
import { CLEAR_LETTERS, entryByLetter, isSearchShortcut, pressedLetter } from '../shortcuts';
import { isRecordPage, useOpenTabsStore } from '../stores/openTabs';
import { useSessionStore } from '../stores/session';
import { flushUserSettings, leaveUserSettings } from '../stores/userSettings';
import { applyTheme } from '../theme';
import { wholeWindow } from '../wholeWindow';

// only when they are needed
const PasswordPrompt = sharedComponent(() => import('../components/PasswordPrompt.vue'));
const ClearCaches = sharedComponent(() => import('../components/ClearCaches.vue'));
const SearchDialog = defineAsyncComponent(() => import('../components/shell/SearchDialog.vue'));
const ShortcutsDialog = defineAsyncComponent(() => import('../components/shell/ShortcutsDialog.vue'));
const FavoritesDialog = defineAsyncComponent(() => import('../components/shell/FavoritesDialog.vue'));

const ExtensionNotice = extensionComponent(() => import('../extensions/ExtensionNotice.vue'));

/** Widths of the design: phone below 760, list of the menu beside the page from 1280 */
const PHONE = 760;
const DESKTOP = 1280;
const HELP_LETTER = 'h';

const { t, locale } = useI18n();
const session = useSessionStore();
const route = useRoute();
const router = useRouter();
const config = inject<AdminConfig>('config')!;
// questions of plugins open with the texts and components of this application
extensions.app = getCurrentInstance()?.appContext ?? null;
const { width } = useDisplay();
const mobile = computed(() => width.value < PHONE);
const overlay = computed(() => width.value < DESKTOP);
// Whole width instead of a column
const fluid = computed(() => route.meta.fluid === true);

// Settings of the user

const settings = useShellSettings();
const views = useViewSettings();
void settings.load();
void views.load();
onMounted(() => window.addEventListener('pagehide', leaveUserSettings));
onBeforeUnmount(() => window.removeEventListener('pagehide', leaveUserSettings));
// The body: dialogs with tables lie beside the page
let endWatchers: Array<() => void> = [];
onMounted(() => {
  endWatchers = [watchScrollAreas(document.body), watchReadonlyControls(document.body)];
});
onBeforeUnmount(() => endWatchers.forEach((end) => end()));
const theme = useTheme();
watch(() => [settings.loaded.value, settings.value.value.theme] as const, ([loaded, choice]) => {
  // until the answer is there, the copy in the browser applies (main.ts)
  if (loaded) {
    applyTheme(choice, theme.change);
  }
});

// Menu

/** Address of every page that opens without parameter */
const paths = new Map([...MODULES.flatMap((module) => module.routes), ...extensionPages().map((page) => ({ name: page.route, path: page.path }))].filter((page) => !/:(?!.*\?$)/.test(page.path)).map((page) => [page.name, page.path.replace(/\/:.*$/, '')] as const));
const { failed: menuError } = useMenuReload(route, session);
const { areas, navigation, views: viewEntries } = useShellNavigation(paths);
const docked = ref(true);
/** Start page and its settings */
const atHome = computed(() => route.meta.module === 'dashboard');
const active = computed(() => (atHome.value ? null : activeEntry(navigation.value.areas, {
  name: route.name, path: route.path, module: route.meta.module, menuId: route.name === 'legacy' ? Number(route.params.id) : null,
})));
const activeArea = computed(() => active.value?.area.id ?? 'today');
const activeKey = computed(() => (atHome.value ? 'home' : active.value?.entry.key ?? null));
const entries = computed(() => allEntries(navigation.value.areas));

// Actions of the header

const canClearCaches = computed(() => session.canAny(CLEAR_RIGHTS));
const { shops } = useShops();
const storefronts = computed(() => shopLinks(shops.value, config));
const creatable = computed(() => creatableRecords(entries.value, session.can, (key) => t(key)));
const aboutOpen = ref(false);
const shortcutsOpen = ref(false);
const shortcutsUsed = ref(false);
const favoritesOpen = ref(false);
const favoritesUsed = ref(false);
const searchUsed = ref(false);
// orders, articles, customers, settings and hits of plugins; the server checks the rights
registerSearchProvider({
  name: 'records',
  search: async (text) => (await import('../searchRecords')).searchRecords(session.api(), text, {
    t: (key, values) => t(key, values ?? {}), locale: locale.value, menu: session.menu, hasRoute: (name) => router.hasRoute(name),
  }),
});
watch(searchOpen, (value) => {
  searchUsed.value ||= value;
});

function showShortcuts(): void {
  shortcutsUsed.value = true;
  shortcutsOpen.value = true;
}
function showFavorites(): void {
  favoritesUsed.value = true;
  favoritesOpen.value = true;
}

const help = computed<HelpItem[]>(() => [
  { key: 'online', label: t('shell.onlineHelp'), href: HELP_URL },
  { key: 'feedback', label: t('shell.feedback'), href: FEEDBACK_URL },
  { key: 'shortcuts', label: t('shell.shortcuts'), run: showShortcuts },
  // help pages of plugins
  ...navigation.value.help.map((entry) => ({ key: entry.key, label: entry.label, to: entryRoute(entry) as RouteLocationRaw })),
  { key: 'classic', label: t('shell.classicBackend'), href: legacyBackendUrl(config) },
  { key: 'about', label: t('about.open'), run: () => { aboutOpen.value = true; } },
]);

const searchables = computed<SearchItem[]>(() => {
  const action = (key: string, label: string, run: () => void, extra: Partial<SearchItem> = {}): SearchItem => ({ key: `action-${key}`, kind: t('search.action'), label, place: '', names: [label], words: '', run, ...extra });

  return [
    ...navigationItems(navigation.value.areas, { page: t('search.page') }),
    ...viewEntries.value.map((view): SearchItem => ({ key: view.key, kind: t('search.view'), label: view.label, place: view.hint ?? '', to: view.to, names: [view.label], words: view.hint ?? '' })),
    ...creatable.value.map((item): SearchItem => ({ key: `new-${item.route}`, kind: t('search.action'), label: `${t('shell.create')}: ${item.label}`, place: '', to: { name: item.route }, names: [`${t('shell.create')} ${item.label}`], words: t('search.words.create') })),
    ...(canClearCaches.value ? [action('caches', t('shell.clearCaches'), () => void askToClearCaches(), { shortcut: t('shell.clearCachesKey'), words: t('search.words.caches') })] : []),
    { key: 'home', kind: t('search.page'), label: t('nav.areas.today'), place: '', to: { name: 'home' }, names: [t('nav.areas.today')], words: t('search.words.home') },
    { key: 'home-settings', kind: t('search.page'), label: t('search.customizeHome'), place: t('nav.areas.today'), to: { name: 'home-settings' }, names: [t('search.customizeHome')], words: t('search.words.customizeHome') },
    { key: 'profile', kind: t('search.page'), label: t('shell.profile'), place: '', to: { name: 'profile' }, names: [t('shell.profile')], words: '' },
    action('shortcuts', t('shell.shortcuts'), showShortcuts),
    action('about', t('about.open'), () => { aboutOpen.value = true; }, { words: t('nav.license') }),
  ];
});

/** Shortcuts of the classic backend as the menu of this role has them. */
const shortcutRows = computed(() => [
  ...navigation.value.areas.flatMap((area) => area.sections.flatMap((section) => section.entries.filter((entry) => entry.shortcut !== null).map((entry) => ({ keys: entry.shortcut ?? '', label: withArea(area, entry).label })))),
  ...(canClearCaches.value ? [{ keys: t('shell.clearCachesKey'), label: t('shortcuts.clearCaches') }] : []),
  { keys: `${t('shortcuts.control')} + ${t('shortcuts.alt')} + H`, label: t('shortcuts.help') },
]);

/** Not while a dialog is open. */
function onKeydown(event: KeyboardEvent): void {
  if (document.querySelector('.v-dialog.v-overlay--active') !== null) {
    return;
  }
  if (isSearchShortcut(event)) {
    event.preventDefault();
    openSearch();
    return;
  }
  const letter = pressedLetter(event);
  if (letter === null) {
    return;
  }
  const entry = entryByLetter(entries.value, letter);
  if (CLEAR_LETTERS.includes(letter) && canClearCaches.value) {
    event.preventDefault();
    void askToClearCaches();
  } else if (letter === HELP_LETTER) {
    event.preventDefault();
    showShortcuts();
  } else if (entry !== null) {
    event.preventDefault();
    void router.push(entryRoute(entry));
  }
}
onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));

// Page: title, open records, errors

const title = usePageTitle('#main', () => route.path);
const tabsStore = useOpenTabsStore();
watch(() => session.session?.user.id, (id) => {
  if (id !== undefined) {
    tabsStore.start(id);
  }
}, { immediate: true });
useRecordTabs(route, title, () => failure.value !== null, tabsStore);
watch(title, (value) => {
  document.title = value !== '' ? `${value} – nuevo5` : t('app.title');
});
const recordPage = computed(() => isRecordPage(route));
/** The list a record belongs to */
const listRoute = computed<RouteLocationRaw>(() => (active.value !== null ? entryRoute(active.value.entry) : { name: 'home' }));

/** Records on pages of plugins that are not active are left out, but stay for when the plugin comes back */
const absentPages = computed(() => absentPluginPages(session.menu).map((name) => `${router.resolve({ name }).path}/`));
const openRecords = computed(() => tabsStore.tabs.filter((tab) => (!tab.path.startsWith('/ext/') || router.resolve(tab.path).name !== 'not-found')
  && !absentPages.value.some((path) => tab.path.startsWith(path))));

async function closeTab(path: string): Promise<void> {
  if (path === route.path) {
    const others = openRecords.value.filter((tab) => tab.path !== path);
    const index = openRecords.value.findIndex((tab) => tab.path === path);
    // asks about unsaved input first; the tab stays if the user does
    const stayed = await router.push(others[Math.min(index, others.length - 1)]?.path ?? listRoute.value);
    if (stayed !== undefined) {
      return;
    }
  }
  tabsStore.close(path);
}

const missing = computed(() => missingRight(String(route.name ?? ''), { admin: session.session?.user.role?.admin === true, canAny: session.canAny }));
const recordMissing = computed(() => missingRecord.value === route.path);
const overview = computed(() => (active.value !== null ? listRoute.value : overviewPath(route.path, router)));
const failure = computed<403 | 404 | 500 | null>(() => (pageFailure.value !== null ? 500 : missing.value !== null ? 403 : recordMissing.value ? 404 : null));
watch(() => route.fullPath, () => {
  pageFailure.value = null;
  missingRecord.value = null;
});
onErrorCaptured((error, _instance, info) => {
  if (stopsPage(info)) {
    console.error(error);
    reportPageFailure(route.fullPath);
    return false;
  }
  return true;
});

/** A page such as a designer uses the room of the menu and of the open records */
const whole = computed(() => !mobile.value && wholeWindow.value !== null);
// the link that opened such a page may be in the menu or among the open records
watch(whole, (value) => {
  if (value && document.activeElement !== document.body) {
    void focusIfLost(() => document.getElementById('main'));
  }
});
const showTabs = computed(() => !mobile.value && !whole.value && openRecords.value.length > 0);
const mainStyle = computed(() => ({ '--shell-tabs': showTabs.value ? '44px' : '0px', '--shell-bottom': mobile.value ? '72px' : '0px' }));

async function logout(): Promise<void> {
  // unsaved input is asked about by the page; signing out cannot be taken back
  const stayed = await router.push({ name: 'home' });
  if (stayed !== undefined && route.name !== 'home') {
    return;
  }
  await flushUserSettings();
  await session.logout().catch(() => undefined);
  tabsStore.end();
  await router.replace({ name: 'login' });
}
</script>

<template>
  <a href="#main" class="skip-link">{{ t('app.skipToContent') }}</a>
  <ShellHeader
    :mobile="mobile"
    :narrow="overlay"
    :title="route.name === 'home' ? '' : title"
    :back="recordPage ? listRoute : null"
    :creatable="creatable"
    :can-clear-caches="canClearCaches"
    :shops="storefronts"
    :help="help"
    @search="openSearch"
    @clear-caches="askToClearCaches()"
    @logout="logout"
  />
  <v-navigation-drawer v-if="!mobile && !whole" permanent :width="overlay || !docked ? 96 : 332" class="shell-drawer" tag="div">
    <MainNav
      v-model:docked="docked"
      :areas="areas"
      :active-area="activeArea"
      :active-entry="activeKey"
      :overlay="overlay"
      :failed="menuError"
      @about="aboutOpen = true"
      @favorites="showFavorites"
    />
  </v-navigation-drawer>
  <v-main id="main-area" class="shell-main" :style="mainStyle">
    <OpenTabs v-if="showTabs" :tabs="openRecords" :active="route.path" :dirty="pageIsDirty" @close="closeTab" />
    <ExtensionNotice v-if="hasNotice" />
    <div id="main" tabindex="-1" class="shell-page" :class="{ 'shell-page--fluid': fluid && failure === null, 'shell-page--legacy': route.name === 'legacy', 'shell-page--record': recordPage, 'shell-page--whole': whole }">
      <ErrorPage v-if="failure === 404" :status="404" :title="t('errorPage.recordTitle')" :text="t('errorPage.recordText')">
        <v-btn v-if="overview !== null" variant="outlined" :active="false" :to="overview">{{ t('errorPage.list') }}</v-btn>
      </ErrorPage>
      <ErrorPage v-else-if="failure !== null" :status="failure" :right="failure === 403 ? missing : null" />
      <router-view v-else />
    </div>
  </v-main>
  <MobileNav
    v-if="mobile"
    :areas="areas"
    :active-area="activeArea"
    :active-entry="activeKey"
    :can-clear-caches="canClearCaches"
    :shops="storefronts"
    :help="help"
    :failed="menuError"
    @search="openSearch"
    @clear-caches="askToClearCaches()"
    @about="aboutOpen = true"
    @favorites="showFavorites"
    @logout="logout"
  />
  <AboutDialog v-model:open="aboutOpen" />
  <SearchDialog v-if="searchUsed" v-model:open="searchOpen" :items="searchables" />
  <ShortcutsDialog v-if="shortcutsUsed" v-model:open="shortcutsOpen" :pages="shortcutRows" />
  <FavoritesDialog v-if="favoritesUsed" v-model:open="favoritesOpen" :areas="navigation.areas" :views="viewEntries" />
  <ClearCaches v-if="clearRequested" />
  <PasswordPrompt v-if="passwordQuestion" :question="passwordQuestion" />
</template>

<style scoped>
.skip-link {
  position: absolute;
  left: -9999px;
  z-index: 10000;
}
.skip-link:focus {
  left: 8px;
  top: 8px;
  padding: 8px 12px;
  background: #fff;
  color: #0f2524;
}
/* the list over the page (MainNav.vue) reaches beyond the bar */
.shell-drawer,
.shell-drawer :deep(.v-navigation-drawer__content) {
  overflow: visible;
}
.shell-main {
  padding-bottom: var(--shell-bottom);
}
.shell-page {
  max-width: 1280px;
  padding: 24px 32px 40px;
}
.shell-page--fluid {
  max-width: none;
}
.shell-page--legacy {
  padding: 0;
}
.shell-page--whole {
  padding: 4px 16px 24px;
}
.shell-page:focus {
  outline: none;
}
@media (max-width: 759.98px) {
  .shell-page {
    padding: 16px;
  }
  .shell-page--legacy {
    padding: 0;
  }
  /* room for the actions of the record (PageHeader.vue) */
  .shell-page--record {
    padding-bottom: 88px;
  }
  /* the header shows the title of the page */
  .shell-page :deep(.page-header__title h1) {
    font-size: 1.375rem;
    line-height: 1.75rem;
  }
}
</style>
