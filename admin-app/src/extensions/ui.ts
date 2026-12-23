// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Components of the backend for plugins (sdk.ui). A wrapper passes on only what plugin-sdk/admin/index.d.ts promises, so
// the components can change without breaking plugins; anything else is reported in the console.
import { camelize, type Component, computed, defineAsyncComponent, defineComponent, h, ref, type Slot, type VNodeProps } from 'vue';
import type { FormField, SdkComponents } from '../../../plugin-sdk/admin/index';
import type { ConfigField } from '../api/types/common';
import { loadChartMessages } from '../i18n';
import { sharedComponent } from '../sharedComponent';
import ErrorMessage from './ErrorMessage.vue';

type PropsOf<K extends keyof SdkComponents> = keyof InstanceType<SdkComponents[K]>['$props'] & string;

interface Options {
  /** Slots with the names of the values they get */
  slots?: Record<string, readonly string[]>;
  /** Slots whose name begins with this, e.g. for every column */
  slotPrefix?: [prefix: string, values: readonly string[]];
  /** Brings the values into the form the component needs */
  adapt?: (props: Record<string, unknown>) => Record<string, unknown>;
  /** Functions a ref offers */
  expose?: readonly string[];
}

const FIELD = ['modelValue', 'onUpdate:modelValue', 'label', 'hint', 'errorMessages', 'disabled'] as const;

function wrap<K extends keyof SdkComponents>(name: K, component: Component, promised: ReadonlyArray<PropsOf<K>>, options: Options = {}): SdkComponents[K] {
  const known = new Set<string>(promised);
  const reported = new Set<string>();
  const report = (what: string): void => {
    if (!reported.has(what)) {
      reported.add(what);
      console.warn(`${name}: ${what} is not part of the plugin SDK and is ignored`);
    }
  };
  /** Templates write "item-key" */
  const values = (attrs: Record<string, unknown>): Record<string, unknown> => Object.fromEntries(Object.entries(attrs).flatMap(([key, value]) => {
    const own = key.startsWith('on') ? key : camelize(key);
    if (known.has(own)) {
      return [[own, value]];
    }
    if (/^(?:class|style|id|aria-.+|data-.+)$/.test(key)) {
      return [[key, value]];
    }
    report(`"${key}"`);
    return [];
  }));
  const passed = (slots: Readonly<Record<string, Slot | undefined>>): Record<string, Slot> => Object.fromEntries(Object.entries(slots).flatMap(([key, slot]) => {
    const offered = options.slots?.[key] ?? (options.slotPrefix && key.startsWith(options.slotPrefix[0]) ? options.slotPrefix[1] : undefined);
    if (offered === undefined || slot === undefined) {
      report(`the slot "${key}"`);
      return [];
    }
    return [[key, (given: Record<string, unknown> = {}) => slot(Object.fromEntries(offered.map((value) => [value, given[value]])))]];
  }));

  return defineComponent({
    name: `Sdk${name}`,
    inheritAttrs: false,
    setup(_props, { attrs, slots, expose }) {
      const inner = ref<Record<string, ((...args: unknown[]) => unknown) | undefined> | null>(null);
      expose(Object.fromEntries((options.expose ?? []).map((method) => [method, async (...args: unknown[]) => inner.value?.[method]?.(...args)])));
      const adapted = computed(() => options.adapt?.(values(attrs)));

      return () => h(component, { ...(options.adapt === undefined ? values(attrs) : adapted.value), ref: inner } as VNodeProps, passed(slots));
    },
  }) as unknown as SdkComponents[K];
}

/** Plugins name only what matters to them. */
function formField(field: FormField): ConfigField {
  return { help: null, required: false, readOnly: false, scope: 'record', default: null, value: null, inherited: false, ...field } as ConfigField;
}

export const ui: SdkComponents = {
  PageHeader: wrap('PageHeader', sharedComponent(() => import('../components/PageHeader.vue')), ['title', 'subtitle'], { slots: { status: [], actions: [] } }),
  ResourceList: wrap('ResourceList', sharedComponent(() => import('../components/ResourceList.vue')) as Component, ['resource', 'columns', 'itemKey', 'searchLabel', 'filters', 'selectable', 'exportable', 'emptyText'], {
    slots: { toolbar: [], bulk: ['selected'] },
    slotPrefix: ['item.', ['item', 'value']],
    expose: ['reload'],
  }),
  ConfigForm: wrap('ConfigForm', sharedComponent(() => import('../components/ConfigForm.vue')), ['fields', 'modelValue', 'onUpdate:modelValue', 'errors', 'groups'], {
    adapt: (props) => ({
      ...props,
      fields: (props.fields as FormField[] | undefined ?? []).map(formField),
      errors: props.errors ?? {},
      ...(props.groups !== undefined ? { groups: (props.groups as object[]).map((group) => ({ help: null, collapsed: false, ...group })) } : {}),
      // fields of a plugin have no inherited value
      reset: new Set<string>(),
      resettable: false,
    }),
  }),
  EntityField: wrap('EntityField', sharedComponent(() => import('../components/EntityField.vue')), [...FIELD, 'type', 'readonly', 'multiple', 'sortable', 'valueKey', 'filter', 'maxItems', 'onPicked']),
  MediaField: wrap('MediaField', sharedComponent(() => import('../components/MediaField.vue')), [...FIELD, 'readonly', 'accept', 'albumId', 'store', 'multiple', 'maxItems', 'allowExternal', 'onPicked']),
  HtmlEditor: wrap('HtmlEditor', sharedComponent(() => import('../components/HtmlEditor.vue')), [...FIELD, 'maxlength']),
  CodeField: wrap('CodeField', sharedComponent(() => import('../components/CodeField.vue')), [...FIELD, 'readonly', 'maxlength', 'rows']),
  DateRange: wrap('DateRange', sharedComponent(() => import('../components/DateRange.vue')), [...FIELD, 'readonly', 'max', 'clearable']),
  ShopSelect: wrap('ShopSelect', sharedComponent(() => import('../components/ShopSelect.vue')), [...FIELD, 'readonly', 'allowAll', 'allLabel', 'mainOnly', 'multiple']),
  DataChart: wrap('DataChart', defineAsyncComponent(async () => {
    const [chart] = await Promise.all([import('../components/DataChart.vue'), loadChartMessages()]);
    return chart.default;
  }), ['title', 'categories', 'categoryTitle', 'series', 'details', 'type', 'format', 'whole']),
  TranslationButton: wrap('TranslationButton', sharedComponent(() => import('../components/TranslationButton.vue')), ['type', 'recordId', 'field', 'label', 'onSaved']),
  InfoHint: wrap('InfoHint', sharedComponent(() => import('../components/InfoHint.vue')), ['id', 'label', 'text']),
  ErrorMessage: wrap('ErrorMessage', ErrorMessage, ['error', 'onRetry']),
};
