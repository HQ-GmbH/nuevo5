// SPDX-License-Identifier: MIT
// Copyright (c) 2026 HQ GmbH and contributors
//
// Types of the plugin SDK for the backend of nuevo5. This file is the contract with the plugins.

/** Exports of Vue the backend shares with plugins. The complete library would make its start slower for every shop. */
export type SharedVue =
  | 'BaseTransition' | 'Comment' | 'EffectScope' | 'Fragment' | 'KeepAlive' | 'ReactiveEffect' | 'Static' | 'Teleport'
  | 'Text' | 'Transition' | 'TransitionGroup' | 'camelize' | 'capitalize' | 'cloneVNode' | 'computed' | 'createApp'
  | 'createBlock' | 'createCommentVNode' | 'createElementBlock' | 'createElementVNode'
  | 'createSlots' | 'createStaticVNode' | 'createTextVNode' | 'createVNode' | 'customRef' | 'defineAsyncComponent'
  | 'defineComponent' | 'defineEmits' | 'defineExpose' | 'defineModel' | 'defineOptions' | 'defineProps'
  | 'defineSlots' | 'effect' | 'effectScope' | 'getCurrentInstance' | 'getCurrentScope' | 'getCurrentWatcher'
  | 'getTransitionRawChildren' | 'guardReactiveProps' | 'h' | 'hasInjectionContext' | 'inject' | 'isMemoSame'
  | 'isProxy' | 'isReactive' | 'isReadonly' | 'isRef' | 'isRuntimeOnly' | 'isShallow' | 'isVNode' | 'markRaw'
  | 'mergeProps' | 'nextTick' | 'normalizeClass' | 'normalizeProps'
  | 'normalizeStyle' | 'onActivated' | 'onBeforeMount' | 'onBeforeUnmount' | 'onBeforeUpdate' | 'onDeactivated'
  | 'onErrorCaptured' | 'onMounted' | 'onRenderTracked' | 'onRenderTriggered' | 'onScopeDispose' | 'onServerPrefetch'
  | 'onUnmounted' | 'onUpdated' | 'onWatcherCleanup' | 'openBlock' | 'popScopeId' | 'provide' | 'proxyRefs'
  | 'pushScopeId' | 'reactive' | 'readonly' | 'ref' | 'render' | 'renderList' | 'renderSlot' | 'resolveComponent'
  | 'resolveDirective' | 'resolveDynamicComponent' | 'resolveTransitionHooks' | 'setBlockTracking'
  | 'setTransitionHooks' | 'shallowReactive' | 'shallowReadonly' | 'shallowRef' | 'stop' | 'toDisplayString'
  | 'toHandlerKey' | 'toHandlers' | 'toRaw' | 'toRef' | 'toRefs' | 'toValue' | 'triggerRef' | 'unref' | 'useAttrs'
  | 'useCssModule' | 'useCssVars' | 'useId' | 'useModel' | 'useSlots' | 'useTemplateRef' | 'useTransitionState'
  | 'vModelCheckbox' | 'vModelDynamic' | 'vModelRadio' | 'vModelSelect' | 'vModelText' | 'vShow' | 'version' | 'warn'
  | 'watch' | 'watchEffect' | 'watchPostEffect' | 'watchSyncEffect' | 'withCtx' | 'withDefaults'
  | 'withDirectives' | 'withKeys' | 'withMemo' | 'withModifiers' | 'withScopeId';

/** Also shared, but only for the code the compiler makes of .vue files; Vue has no types for them. */
export type SharedVueHelper = 'createPropsRestProxy' | 'mergeDefaults' | 'mergeModels' | 'withAsyncContext';

/** Exports of vue-router the backend shares with plugins. */
export type SharedVueRouter =
  | 'NavigationFailureType' | 'RouterLink' | 'RouterView' | 'isNavigationFailure' | 'onBeforeRouteLeave'
  | 'onBeforeRouteUpdate' | 'routeLocationKey' | 'routerKey' | 'useLink' | 'useRoute' | 'useRouter';

/** Exports of vue-i18n the backend shares with plugins. */
export type SharedVueI18n = 'I18nD' | 'I18nN' | 'I18nT' | 'useI18n';

/** Passed to the function a plugin exports from its entry file. */
export interface AdminSdk {
  /** Version of the SDK, for example "1.0" */
  readonly version: string;
  readonly vue: Pick<typeof import('vue'), SharedVue> & Record<SharedVueHelper, unknown>;
  readonly vueRouter: Pick<typeof import('vue-router'), SharedVueRouter>;
  readonly vueI18n: Pick<typeof import('vue-i18n'), SharedVueI18n>;
}
