// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// The object a plugin gets as "sdk" (plugin-sdk/admin/index.d.ts is the contract). Loaded only if a plugin has a script.
import {
  BaseTransition, Comment, EffectScope, Fragment, KeepAlive, ReactiveEffect, Static, Teleport, Text, Transition,
  TransitionGroup, camelize, capitalize, cloneVNode, computed, createApp, createBlock, createCommentVNode,
  createElementBlock, createElementVNode, createSlots, createStaticVNode, createTextVNode, createVNode, customRef,
  defineAsyncComponent, defineComponent, defineEmits, defineExpose, defineModel, defineOptions, defineProps,
  defineSlots, effect, effectScope, getCurrentInstance, getCurrentScope, getCurrentWatcher, getTransitionRawChildren,
  guardReactiveProps, h, hasInjectionContext, inject, isMemoSame, isProxy, isReactive, isReadonly, isRef, isRuntimeOnly,
  isShallow, isVNode, markRaw, mergeProps, nextTick, normalizeClass, normalizeProps, normalizeStyle, onActivated,
  onBeforeMount, onBeforeUnmount, onBeforeUpdate, onDeactivated, onErrorCaptured, onMounted, onRenderTracked,
  onRenderTriggered, onScopeDispose, onServerPrefetch, onUnmounted, onUpdated, onWatcherCleanup, openBlock, popScopeId,
  provide, proxyRefs, pushScopeId, reactive, readonly, ref, render, renderList, renderSlot, resolveComponent,
  resolveDirective, resolveDynamicComponent, resolveTransitionHooks, setBlockTracking, setTransitionHooks,
  shallowReactive, shallowReadonly, shallowRef, stop, toDisplayString, toHandlerKey, toHandlers, toRaw, toRef, toRefs,
  toValue, triggerRef, unref, useAttrs, useCssModule, useCssVars, useId, useModel, useSlots, useTemplateRef,
  useTransitionState, vModelCheckbox, vModelDynamic, vModelRadio, vModelSelect, vModelText, vShow, version, warn, watch,
  watchEffect, watchPostEffect, watchSyncEffect, withCtx, withDefaults, withDirectives, withKeys, withMemo,
  withModifiers, withScopeId,
} from 'vue';
// @ts-expect-error Vue has no type for this helper of its compiler
import { createPropsRestProxy } from 'vue';
// @ts-expect-error Vue has no type for this helper of its compiler
import { mergeDefaults } from 'vue';
// @ts-expect-error Vue has no type for this helper of its compiler
import { mergeModels } from 'vue';
// @ts-expect-error Vue has no type for this helper of its compiler
import { withAsyncContext } from 'vue';
import {
  NavigationFailureType, RouterLink, RouterView, isNavigationFailure, onBeforeRouteLeave, onBeforeRouteUpdate,
  routeLocationKey, routerKey, useLink, useRoute, useRouter,
} from 'vue-router';
import { I18nD, I18nN, I18nT, useI18n } from 'vue-i18n';
import type { Component, Ref } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import type { ActionDefinition, AdminSdk, Confirmation, EmotionElement, PageDefinition, SdkApi, SdkProblem, Texts } from '../../../plugin-sdk/admin/index';
import { ApiError } from '../api/client';
import { useConfirm } from '../composables/confirm';
import { useUnsavedChanges } from '../composables/useUnsavedChanges';
import { apiUrl, parseConfig } from '../config';
import { i18n, LOCALES } from '../i18n';
import { useOpenTabsStore } from '../stores/openTabs';
import { useSessionStore } from '../stores/session';
import { fileUrl, parts } from './files';
import { emptyRegistration } from './registry';
import { checkPlugins, extensions } from './state';
import type { Registration, StartableEntry } from './types';
import { ui } from './ui';
import * as validate from './validate';
import { SDK_VERSION } from './version';

// "satisfies" directly at the object: only here TypeScript keeps the types of Text, Comment and Static
const vue = {
  BaseTransition, Comment, EffectScope, Fragment, KeepAlive, ReactiveEffect, Static, Teleport, Text, Transition,
  TransitionGroup, camelize, capitalize, cloneVNode, computed, createApp, createBlock, createCommentVNode,
  createElementBlock, createElementVNode, createSlots, createStaticVNode, createTextVNode, createVNode, customRef,
  defineAsyncComponent, defineComponent, defineEmits, defineExpose, defineModel, defineOptions, defineProps,
  defineSlots, effect, effectScope, getCurrentInstance, getCurrentScope, getCurrentWatcher, getTransitionRawChildren,
  guardReactiveProps, h, hasInjectionContext, inject, isMemoSame, isProxy, isReactive, isReadonly, isRef, isRuntimeOnly,
  isShallow, isVNode, markRaw, mergeProps, nextTick, normalizeClass, normalizeProps, normalizeStyle, onActivated,
  onBeforeMount, onBeforeUnmount, onBeforeUpdate, onDeactivated, onErrorCaptured, onMounted, onRenderTracked,
  onRenderTriggered, onScopeDispose, onServerPrefetch, onUnmounted, onUpdated, onWatcherCleanup, openBlock, popScopeId,
  provide, proxyRefs, pushScopeId, reactive, readonly, ref, render, renderList, renderSlot, resolveComponent,
  resolveDirective, resolveDynamicComponent, resolveTransitionHooks, setBlockTracking, setTransitionHooks,
  shallowReactive, shallowReadonly, shallowRef, stop, toDisplayString, toHandlerKey, toHandlers, toRaw, toRef, toRefs,
  toValue, triggerRef, unref, useAttrs, useCssModule, useCssVars, useId, useModel, useSlots, useTemplateRef,
  useTransitionState, vModelCheckbox, vModelDynamic, vModelRadio, vModelSelect, vModelText, vShow, version, warn, watch,
  watchEffect, watchPostEffect, watchSyncEffect, withCtx, withDefaults, withDirectives, withKeys, withMemo,
  withModifiers, withScopeId, createPropsRestProxy, mergeDefaults, mergeModels, withAsyncContext,
} satisfies AdminSdk['vue'];
const vueRouter = {
  NavigationFailureType, RouterLink, RouterView, isNavigationFailure, onBeforeRouteLeave, onBeforeRouteUpdate,
  routeLocationKey, routerKey, useLink, useRoute, useRouter,
} satisfies AdminSdk['vueRouter'];
const vueI18n = { I18nD, I18nN, I18nT, useI18n } satisfies AdminSdk['vueI18n'];

// For the replacement modules of plugins with a build (plugin-sdk/admin/shims/), set before the first plugin is loaded
Object.defineProperty(globalThis, Symbol.for('nuevo5.admin-sdk.1'), { value: Object.freeze({ vue, vueRouter, vueI18n }), configurable: true });

/** Pages of the core for sdk.recordLink() */
const RECORD_PAGES = { customer: 'customer', order: 'order', article: 'article', category: 'category' } as const;

class Problem extends Error implements SdkProblem {
  readonly status: number;
  readonly code: string | null;
  readonly fields: ReadonlyArray<{ field: string; code: string }>;

  constructor(error: ApiError) {
    super(error.message);
    this.name = 'SdkProblem';
    this.status = error.status;
    this.code = error.problem.code ?? null;
    this.fields = error.problem.errors ?? [];
  }
}

function createApi(apiBase: string): SdkApi {
  const send = async <T>(path: string, request: () => Promise<T>): Promise<T> => {
    if (typeof path !== 'string' || !/^\/(?!\/)/.test(path)) {
      throw new Error('The path of a request begins with one slash, e.g. `${sdk.apiBase}/tables`');
    }
    try {
      return await request();
    } catch (error) {
      if (!(error instanceof ApiError)) {
        throw error;
      }
      if (error.status === 404 && (path === apiBase || path.startsWith(`${apiBase}/`))) {
        // the plugin may have been switched off in the meantime
        void checkPlugins();
      }
      throw new Problem(error);
    }
  };
  const client = () => useSessionStore().api();

  return {
    get: (path) => send(path, () => client().get(path)),
    post: (path, body) => send(path, () => client().post(path, body)),
    put: (path, body) => send(path, () => client().put(path, body)),
    patch: (path, body) => send(path, () => client().patch(path, body)),
    delete: (path, body) => send(path, () => client().request('DELETE', path, body)),
    download: (path, fileName) => send(path, async () => {
      const url = URL.createObjectURL(await client().download('GET', path));
      const link = document.createElement('a');
      link.href = url;
      link.download = fileName ?? path.replace(/\?.*$/, '').split('/').at(-1) ?? '';
      link.click();
      // the browser reads the address after the click
      setTimeout(() => URL.revokeObjectURL(url), 60_000);
    }),
  };
}

function textKeys(texts: Texts, prefix = ''): string[] {
  return Object.entries(texts).flatMap(([key, value]) => (typeof value === 'object' && value !== null ? textKeys(value, `${prefix}${key}.`) : [`${prefix}${key}`]));
}

export interface Connection {
  sdk: AdminSdk;
  /** false: what the plugin adds now is ignored */
  isOpen: () => boolean;
  /** Ends the start of the plugin and returns what it has added */
  close: () => Registration;
}

/** Everything one plugin gets. Its additions are only collected; loader.ts takes them over once the plugin is ready. */
export function connect(entry: StartableEntry, router: ReturnType<typeof useRouter>): Connection {
  const owner = { plugin: entry.plugin, label: entry.label, prefix: entry.prefix };
  const added = emptyRegistration();
  let open = true;
  const translate = (key: string, values: Record<string, string | number> = {}): string => i18n.global.t(`plugin.${entry.prefix}.${key}`, values);
  const apiBase = `/plugins/${entry.prefix}`;

  function add<K extends keyof Registration>(place: K, name: unknown, check: () => Registration[K][number]): void {
    if (!open) {
      console.warn(`Plugin "${entry.plugin}": ${place} can only be added while the plugin starts, "${String(name)}" is ignored`);
      return;
    }
    try {
      (added[place] as Array<Registration[K][number]>).push(check());
    } catch (error) {
      console.error(`Plugin "${entry.plugin}": "${String(name)}" (${place}) is left out`, error);
    }
  }

  const loading = new Map<string, Promise<Component>>();
  const attempts = new Map<string, number>();
  async function loadFile(file: string): Promise<Component> {
    // asks first: the last menu may be older than the change. While the plugins start, the list is new
    if (extensions.mode === 'ready' && await checkPlugins()) {
      // the answer could be a file of the new version, which browsers would then keep under the address of this one
      throw new Error('Plugins have changed: the page has to be loaded anew first');
    }
    const attempt = attempts.get(file) ?? 0;
    attempts.set(file, attempt + 1);
    // browsers remember that a module could not be loaded
    const module = await parts.importModule(`${fileUrl(entry, file)}${attempt > 0 ? `&retry=${attempt}` : ''}`);
    if (typeof module.default !== 'function') {
      throw new Error(`"${file}" has no function as default export`);
    }
    return await module.default(sdk) as Component;
  }

  const sdk: AdminSdk = Object.freeze({
    version: SDK_VERSION,
    plugin: Object.freeze({ name: entry.plugin, label: entry.label, version: entry.version, prefix: entry.prefix }),
    vue,
    vueRouter,
    vueI18n,
    api: createApi(apiBase),
    apiBase,
    apiUrl: (path: string) => apiUrl(extensions.config ?? parseConfig(null), path),
    router: { push: async (to: RouteLocationRaw) => { await router.push(to); } },
    locale: computed(() => i18n.global.locale.value),
    ui,

    texts(messages: { de: Texts; en: Texts }) {
      const keys = LOCALES.map((locale) => textKeys(messages[locale]));
      const missing = [...new Set(keys.flat())].filter((key) => !keys.every((list) => list.includes(key)));
      if (missing.length > 0) {
        console.warn(`Plugin "${entry.plugin}": texts that are missing in one language: ${missing.join(', ')}`);
      }
      LOCALES.forEach((locale) => i18n.global.mergeLocaleMessage(locale, { plugin: { [entry.prefix]: messages[locale] } } as never));
    },
    t: translate,
    can: (resource: string, privilege: string) => useSessionStore().can(resource, privilege),
    confirm: async (value: Confirmation) => {
      const { title, text, confirmLabel, danger } = validate.question(value, owner);
      const words = (item: typeof title): string => i18n.global.t(item.key, item.values);
      return useConfirm(extensions.app)({ title: words(title), ...(text !== null ? { text: words(text) } : {}), confirmLabel: words(confirmLabel), danger });
    },
    guardUnsaved(dirty: Ref<boolean>) {
      useUnsavedChanges(() => dirty.value);
    },
    load(file: string) {
      const known = loading.get(file);
      if (known !== undefined) {
        return known;
      }
      const promise = loadFile(file);
      loading.set(file, promise);
      promise.catch(() => loading.delete(file));
      return promise;
    },
    asset: (file: string) => fileUrl(entry, file),
    pageLink: (name: string, params?: Record<string, string>, query?: Record<string, string>) => ({ name: `ext.${entry.prefix}.${name}`, ...(params ? { params } : {}), ...(query ? { query } : {}) }),
    recordLink: (kind: keyof typeof RECORD_PAGES, id: number) => ({ name: RECORD_PAGES[kind], params: { id: String(id) } }),
    closeRecord(link: RouteLocationRaw) {
      useOpenTabsStore().close(router.resolve(link).path);
    },

    pages: { add: (page: PageDefinition) => add('pages', page?.name, () => validate.page(page, owner, added)) },
    tabs: { add: (kind, tab) => add('tabs', tab?.name, () => validate.tab(kind, tab, owner, added.tabs)) },
    cards: { add: (kind, card) => add('cards', card?.name, () => validate.card(kind, card, owner, added)) },
    actions: { add: (action: ActionDefinition) => add('actions', action?.name, () => validate.action(action, owner, added)) },
    columns: { cell: (list, column, component) => add('cells', column, () => validate.cell(list, column, component, owner, added)) },
    tiles: { component: (tile, component) => add('tiles', tile, () => validate.tile(tile, component, owner, added)) },
    emotion: { addElement: (element: EmotionElement) => add('elements', element?.xType, () => validate.element(element, owner, added)) },
  } satisfies AdminSdk);

  return {
    sdk,
    isOpen: () => open,
    close() {
      open = false;
      return added;
    },
  };
}
