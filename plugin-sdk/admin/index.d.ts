// SPDX-License-Identifier: MIT
// Copyright (c) 2026 HQ GmbH and contributors
//
// Types of the plugin SDK for the backend of nuevo5. This file is the contract with the plugins.

import type { Component, Ref } from 'vue';
import type { RouteLocationRaw } from 'vue-router';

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

/** One right as in Resources/acl.xml, e.g. ['acme_size_advisor', 'read'] */
export type Right = [resource: string, privilege: string];

/** Key of a text of the plugin (sdk.texts), or the key with values for its placeholders */
export type Text = string | { key: string; values?: Record<string, string | number> };

/** Texts of one language; keys may be nested and are then read as "a.b" */
export interface Texts {
  [key: string]: string | Texts;
}

export type RecordKind = 'customer' | 'order' | 'article' | 'category';
export type CardKind = Exclude<RecordKind, 'category'>;
export type ListKind = 'customers' | 'orders' | 'articles';
export type AreaId = 'orders' | 'articles' | 'customers' | 'content' | 'marketing' | 'reports' | 'settings';

/** Loads a component on demand, e.g. () => import('./Page.vue') or () => sdk.load('pages/page.js') */
export type Lazy = () => Promise<Component | { default: Component }>;

/** Export "default" of the entry file. The backend waits at most five seconds for it; what is added later is ignored. */
export type Register = (sdk: AdminSdk) => void | Promise<void>;

/** Passed to the function a plugin exports from its entry file. */
export interface AdminSdk {
  /** Version of the SDK, for example "1.0" */
  readonly version: string;
  readonly plugin: { readonly name: string; readonly label: string; readonly version: string; readonly prefix: string };
  readonly vue: Pick<typeof import('vue'), SharedVue> & Record<SharedVueHelper, unknown>;
  readonly vueRouter: Pick<typeof import('vue-router'), SharedVueRouter>;
  readonly vueI18n: Pick<typeof import('vue-i18n'), SharedVueI18n>;

  /** Requests to the Admin API with the session of the user; paths begin after "/v1", e.g. `${sdk.apiBase}/tables` */
  readonly api: SdkApi;
  /** "/plugins/<prefix>" */
  readonly apiBase: string;
  /** Address of a GET route, e.g. for <img src>: the path of the Admin API can be configured */
  apiUrl(path: string): string;
  readonly router: { push(to: RouteLocationRaw): Promise<void> };
  readonly locale: Readonly<Ref<'de' | 'en'>>;
  readonly ui: SdkComponents;

  /** Texts of the plugin. Both languages need the same keys; a missing one is shown in German. */
  texts(messages: { de: Texts; en: Texts }): void;
  t(key: string, values?: Record<string, string | number>): string;
  /** Only for showing and hiding: the server checks every request itself */
  can(resource: string, privilege: string): boolean;
  confirm(question: Confirmation): Promise<boolean>;
  /** Asks before the page is left; call it in setup() of a page of the plugin */
  guardUnsaved(dirty: Ref<boolean>): void;
  /** Loads a file of the plugin and calls its default export with sdk; for plugins without a build */
  load(file: string): Promise<Component>;
  /** Address of a file of the plugin, e.g. a picture */
  asset(file: string): string;
  /** Link to a page of the plugin */
  pageLink(name: string, params?: Record<string, string>, query?: Record<string, string>): RouteLocationRaw;
  /** Link to a page of the core */
  recordLink(kind: RecordKind, id: number): RouteLocationRaw;
  /** Removes a record that no longer exists from the open records; $link: from pageLink() or recordLink() */
  closeRecord(link: RouteLocationRaw): void;

  readonly pages: { add(page: PageDefinition): void };
  readonly tabs: { add(kind: RecordKind, tab: TabDefinition): void };
  readonly cards: { add(kind: CardKind, card: CardDefinition): void };
  readonly actions: { add(action: ActionDefinition): void };
  /** Other display of a column the server part of the plugin adds; $column: its name there. Props: CellProps */
  readonly columns: { cell(list: ListKind, column: string, component: Lazy): void };
  /** Other display of a tile of the plugin on the start page; $tile: its name on the server. Props: TileProps */
  readonly tiles: { component(tile: string, component: Lazy): void };
  readonly emotion: { addElement(element: EmotionElement): void };
}

export interface SdkApi {
  get<T>(path: string): Promise<T>;
  post<T>(path: string, body?: unknown): Promise<T>;
  put<T>(path: string, body?: unknown): Promise<T>;
  patch<T>(path: string, body?: unknown): Promise<T>;
  delete<T = void>(path: string, body?: unknown): Promise<T>;
  /** Saves the answer of a GET route as a file; $fileName: without it the last part of the path */
  download(path: string, fileName?: string): Promise<void>;
}

/** Thrown by SdkApi. The password prompt and the CSRF token are handled by the backend. */
export interface SdkProblem extends Error {
  /** HTTP status; 0: the server cannot be reached */
  readonly status: number;
  readonly code: string | null;
  readonly fields: ReadonlyArray<{ field: string; code: string }>;
}

export interface PageDefinition {
  /**
   * [a-z0-9-]+, used by pageLink(), by links of the server: "ext.<prefix>.<name>", and by "replacedSettings" in
   * extension.json, which names the page that does the same as a button of config.xml
   */
  name: string;
  /**
   * Address below /ext/<prefix>/, '' for the first page. Parts: [a-z0-9-]+ or a number as ":id(\\d+)"; not "engine",
   * "files", "templates", "themes" or "web".
   */
  path: string;
  title: Text;
  /** Reads the number in the address with useRoute().params */
  component: Lazy;
  /** One is enough; none: every signed-in user */
  rights?: Right[];
  /** Uses the whole width, for wide tables */
  fluid?: boolean;
  /** Only for pages without a number in the address */
  menu?: MenuPlace;
  /** Entry of the plugin in the classic menu that opens this page from now on */
  replaces?: { controller: string; action?: string };
}

export interface MenuPlace {
  /** "own": main entry of the plugin after those of the core */
  area: AreaId | 'own';
  /** Order among the entries of plugins, ascending; default 100 */
  order?: number;
  label: Text;
  hint?: Text;
  /** Path data of an icon on a grid of 24 x 24, drawn as lines, not filled; only for area "own" */
  icon?: string;
}

export interface TabDefinition {
  name: string;
  title: Text;
  /** Ascending, default 100 */
  order?: number;
  rights?: Right[];
  /** Props: RecordProps */
  component: Lazy;
  visible?: (record: { id: number }) => boolean;
}

export interface CardDefinition extends TabDefinition {
  position: 'main' | 'side';
}

/** Props of tabs and cards. Events: saved, reload, dirty(boolean) */
export interface RecordProps {
  recordId: number;
  /** Time of change of the record as the page knows it, for writes to the core API */
  changed: string | null;
  readonly: boolean;
}

/** Props of a cell */
export interface CellProps {
  value: unknown;
  recordId: number;
}

/** Props of a tile: the answer of load() on the server */
export interface TileProps {
  data: Record<string, unknown>;
}

interface ActionBase {
  name: string;
  label: Text;
  /** Path data of an icon on a grid of 24 x 24 */
  icon?: string;
  /** Ascending, default 100 */
  order?: number;
  rights?: Right[];
  /** Asked before the action runs */
  confirm?: Confirmation;
}

export type ActionDefinition =
  | ActionBase & { place: 'record'; on: RecordKind; visible?: (c: { id: number }) => boolean; run(c: { id: number }): ActionReturn }
  | ActionBase & { place: 'row'; on: ListKind; run(c: { id: number }): ActionReturn }
  | ActionBase & { place: 'selection'; on: ListKind; max?: number; run(c: { ids: number[] }): ActionReturn }
  | ActionBase & { place: 'toolbar'; on: ListKind; run(c: Record<string, never>): ActionReturn };

export interface Confirmation {
  title: Text;
  text?: Text;
  confirmLabel: Text;
  danger?: boolean;
}

export type ActionReturn = Promise<ActionResult | void> | ActionResult | void;

export interface ActionResult {
  message?: Text;
  failed?: Array<{ id: number; reason: string }>;
  /** Loads the record or the list again */
  reload?: boolean;
}

export type FieldValue = string | number | boolean | Array<string | number | boolean> | null;
/** Value of an element of a shopping world: like other fields, plus lists stored as JSON */
export type ElementValue = FieldValue | ReadonlyArray<Record<string, unknown>>;
export type ElementValues = Readonly<Record<string, ElementValue>>;

/** Element of the shopping worlds in the designer. The element itself comes from the server part of the plugin. */
export interface EmotionElement {
  xType: string;
  /** Form instead of the generic one, which takes over if it fails. Props: EmotionFormProps, event: update:modelValue */
  form?: Lazy;
  /** What the designer shows for it: only data, no component */
  summary?: (values: ElementValues) => { text?: string; mediaPath?: string };
  /** Path data of an icon on a grid of 24 x 24 */
  icon?: string;
  /** Errors by field name; $saved: values on the server, null for a new element. What did not change must stay valid. */
  validate?: (values: ElementValues, saved: ElementValues | null) => Record<string, string>;
}

/** Props of the form of an element; it reports changes with update:modelValue */
export interface EmotionFormProps {
  /** Without fields whose stored value cannot be read: the designer shows those below the form */
  fields: ReadonlyArray<FormField & { default?: unknown; format?: string }>;
  modelValue: Record<string, ElementValue>;
  /** Codes or texts by field name */
  errors: Record<string, string>;
  /** null: not saved yet */
  elementId: number | null;
  readonly: boolean;
  /** Files of the saved shopping world by stored path */
  media: Readonly<Record<string, { id: number; name: string; url: string | null; path: string | null; thumbnail: string | null; width: number | null; height: number | null }>>;
}

/** Field of ConfigForm */
export interface FormField {
  name: string;
  type: 'text' | 'textarea' | 'password' | 'html' | 'color' | 'boolean' | 'integer' | 'float' | 'select' | 'date' | 'datetime' | 'time' | 'interval' | 'media' | 'entity' | 'json';
  label: string;
  help?: string | null;
  required?: boolean;
  readOnly?: boolean;
  maxLength?: number;
  min?: number;
  max?: number;
  multiple?: boolean;
  /** Most entries of a field "media" or "entity" with multiple */
  maxItems?: number;
  options?: Array<{ value: string | number | boolean; label: string }>;
  media?: { accept: 'image' | 'video' | 'any'; albumId: number | null; store: 'id' | 'path'; allowExternal: boolean };
  /** $type: as in GET /v1/entities, e.g. "article" */
  entity?: { type: string; key: 'id' | 'number'; sortable?: boolean; filter?: Record<string, string | number | boolean> };
  /** Name of the group (groups of ConfigForm) */
  group?: string;
}

/** Record as the choice of EntityField shows it */
export interface EntityItem {
  id: number;
  /** What the field stores: the ID or the number */
  value: number | string;
  label: string;
  description: string | null;
  active: boolean | null;
}

/** File of the media manager */
export interface MediaItem {
  mediaId: number;
  name: string;
  url: string | null;
  path: string | null;
  /** Stored path, e.g. "media/image/logo.png" */
  file: string | null;
}

export interface DateRangeValue {
  /** First and last day, "YYYY-MM-DD" */
  from: string | null;
  to: string | null;
}

export interface ListColumn {
  key: string;
  title: string;
  align?: 'start' | 'end';
  format?: 'date' | 'datetime' | 'money' | 'number' | 'percent' | 'boolean';
  /** Key of the row with the currency code, for format "money" */
  currencyKey?: string;
  link?: (item: Record<string, unknown>) => RouteLocationRaw;
}

export interface ListFilter {
  key: string;
  title: string;
  /** Without type: the one that fits the column */
  type?: 'text' | 'number' | 'date-range' | 'select' | 'boolean' | 'entity';
  /** Type of the records to choose from, with type "entity" */
  entity?: string;
  options?: Array<{ value: string | number | boolean; label: string }>;
}

/** What all fields have; v-model holds the value */
interface FieldProps<T> {
  modelValue: T;
  'onUpdate:modelValue'?: (value: T) => void;
  label?: string;
  hint?: string;
  errorMessages?: string[];
  disabled?: boolean;
}

/** Component of the backend: properties, slots and what a ref to it offers. Everything else is not part of the contract. */
export type SdkComponent<TProps, TSlots = Record<never, never>, TExposed = Record<never, never>> = new () => { $props: TProps; $slots: TSlots } & TExposed;

type Slot<T = undefined> = (props: T) => unknown;

/** Components of the backend a plugin may use. They are loaded when they are first shown. */
export interface SdkComponents {
  /** Heading of the page with its buttons */
  readonly PageHeader: SdkComponent<{ title: string; subtitle?: string }, { status?: Slot; actions?: Slot }>;
  /** List of an endpoint that answers like the lists of the Admin API, with GET <resource>/schema */
  readonly ResourceList: SdkComponent<{
    /** Path of the endpoint, e.g. `${sdk.apiBase}/tables` */
    resource: string;
    columns: ListColumn[];
    itemKey: string;
    searchLabel?: string;
    filters?: ListFilter[];
    /** Checkboxes; the slot "bulk" then has the buttons for the selection */
    selectable?: boolean;
    exportable?: boolean;
    emptyText?: string;
  }, {
    toolbar?: Slot;
    bulk?: Slot<{ selected: unknown[] }>;
  } & {
    [cell: `item.${string}`]: Slot<{ item: Record<string, unknown>; value: unknown }>;
  }, { reload(): Promise<void> }>;
  readonly ConfigForm: SdkComponent<{
    fields: FormField[];
    modelValue: Record<string, FieldValue>;
    'onUpdate:modelValue'?: (value: Record<string, FieldValue>) => void;
    /** Codes ("required", "invalid") or texts by field name */
    errors?: Record<string, string>;
    groups?: Array<{ name: string; label: string; help?: string | null; collapsed?: boolean }>;
  }>;
  /** Choice of records of the shop */
  readonly EntityField: SdkComponent<FieldProps<number | string | Array<number | string> | null> & {
    /** As in GET /v1/entities, e.g. "article" */
    type: string;
    readonly?: boolean;
    multiple?: boolean;
    /** The order is part of the value, only with multiple */
    sortable?: boolean;
    /** What is stored; "number" is e.g. the order number of an article */
    valueKey?: 'id' | 'number';
    filter?: Record<string, string | number | boolean>;
    maxItems?: number;
    onPicked?: (items: EntityItem[]) => void;
  }>;
  /** Choice of files of the media manager */
  readonly MediaField: SdkComponent<FieldProps<number | string | Array<number | string> | null> & {
    readonly?: boolean;
    accept?: 'image' | 'video' | 'any';
    /** Album shown first */
    albumId?: number | null;
    /** What is stored: the ID (default) or the path */
    store?: 'id' | 'path';
    multiple?: boolean;
    maxItems?: number;
    /** An address can be typed, only with store "path" */
    allowExternal?: boolean;
    onPicked?: (items: MediaItem[]) => void;
  }>;
  readonly HtmlEditor: SdkComponent<FieldProps<string> & { label: string; maxlength?: number }>;
  /** Source code with line numbers */
  readonly CodeField: SdkComponent<FieldProps<string> & { label: string; readonly?: boolean; maxlength?: number; rows?: number }>;
  readonly DateRange: SdkComponent<FieldProps<DateRangeValue> & {
    readonly?: boolean;
    /** Last day that can be chosen, "YYYY-MM-DD" */
    max?: string;
    clearable?: boolean;
  }>;
  readonly ShopSelect: SdkComponent<FieldProps<number | number[] | null> & {
    readonly?: boolean;
    /** Offers "all shops" (value null), not with multiple */
    allowAll?: boolean;
    /** Name of the value null */
    allLabel?: string;
    /** Without language shops */
    mainOnly?: boolean;
    multiple?: boolean;
  }>;
  /** Columns or lines, with the same values as a table */
  readonly DataChart: SdkComponent<{
    title: string;
    categories: ReadonlyArray<{ key: string; label: string; short?: string }>;
    /** Heading of the categories in the table, e.g. "Month" */
    categoryTitle: string;
    /** One value per category; null: no value */
    series: ReadonlyArray<{ key: string; name: string; values: ReadonlyArray<number | null> }>;
    /** Further values per category, only in the table */
    details?: ReadonlyArray<{ key: string; name: string; values: readonly string[] }>;
    type?: 'columns' | 'lines';
    format?: (value: number) => string;
    /** Counts: no ticks between whole numbers */
    whole?: boolean;
  }>;
  /** Opens the translations of a record of the core */
  readonly TranslationButton: SdkComponent<{
    /** As in GET /v1/translations, e.g. "manufacturer" */
    type: string;
    /** null: not saved yet */
    recordId: number | null;
    field?: string;
    /** Label of the field, for screen readers; with it only the icon is shown */
    label?: string;
    onSaved?: () => void;
  }>;
  /** Button with an explanation; $id: for aria-describedby of the field */
  readonly InfoHint: SdkComponent<{ id: string; label: string; text: string }>;
  /** Message for an error of SdkApi in plain language, with a button to try again if there is a listener */
  readonly ErrorMessage: SdkComponent<{ error: unknown; onRetry?: () => void }>;
}
