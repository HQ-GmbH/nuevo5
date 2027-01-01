// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// EntityField and MediaField keep a stored value whose record is not shown: no permission, failed request, deleted record
// or not loaded yet. No browser and no template, see entityFieldLongList.test.ts.
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import { type Component, createRenderer, h, ref, ssrContextKey } from 'vue';
import { type AdminApiClient, ApiError, type Problem } from '../src/api/client';
import EntityField from '../src/components/EntityField.vue';
import MediaField from '../src/components/MediaField.vue';
import { i18n } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const ask = vi.hoisted(() => vi.fn<() => Promise<boolean>>());
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => ask }));

const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element,
  createText: element,
  createComment: element,
  setText: () => undefined,
  setElementText: () => undefined,
  insert: () => undefined,
  remove: () => undefined,
  parentNode: element,
  nextSibling: () => null,
  patchProp: () => undefined,
});

interface State {
  forbidden: boolean;
  chosen: Array<{ value: number | string; title: string }>;
  remove: (item: number | string) => void;
  removeUnavailable: (item: number | string) => Promise<void>;
  pick: (item: number | string | null) => void;
}

// The fields of a page share one resolver, it belongs to the first store
setActivePinia(createPinia());

type Stored = number | string | Array<number | string> | null;

function mountField(component: Component, props: Record<string, unknown>, stored: Stored, answer: () => Promise<unknown>) {
  const request = vi.fn(answer);
  useSessionStore().use({ get: request, post: request } as unknown as AdminApiClient);
  const value = ref<Stored>(stored);
  const changed = vi.fn();
  const field = ref<{ $: { setupState: State } } | null>(null);
  const app = createApp({
    render: () => h(component, {
      ref: field,
      ...props,
      modelValue: value.value,
      'onUpdate:modelValue': (next: Stored) => {
        changed(next);
        value.value = next;
      },
    }),
  });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(i18n).mount(element());

  return { app, value, changed, request, state: field.value!.$.setupState };
}

const settle = (): Promise<void> => new Promise((resolve) => setTimeout(resolve, 30));
const failures: Array<[string, () => Promise<unknown>]> = [
  ['no permission', () => Promise.reject(new ApiError({ status: 403, title: 'forbidden' } as Problem))],
  ['a server error', () => Promise.reject(new ApiError({ status: 500, title: 'error' } as Problem))],
  ['an aborted request', () => Promise.reject(new TypeError('Failed to fetch'))],
  ['deleted records', () => Promise.resolve({ data: [], missing: [] })],
  ['an answer that is still missing', () => new Promise(() => undefined)],
];

describe.each(failures)('stored value with %s', (_name, answer) => {
  it.each<[string, Component, Record<string, unknown>, Stored]>([
    ['one record', EntityField, { type: 'customer' }, 12],
    ['a number', EntityField, { type: 'article', valueKey: 'number' }, 'SW-1'],
    ['a list', EntityField, { type: 'customer', multiple: true, sortable: true }, [7, 12, 3]],
    ['one file', MediaField, {}, 12],
    ['several files', MediaField, { multiple: true }, [7, 12, 3]],
  ])('stays for %s', async (_kind, component, props, stored) => {
    const { app, value, changed, request } = mountField(component, props, stored, answer);
    await vi.waitFor(() => expect(request).toHaveBeenCalled());
    await settle();

    expect(changed).not.toHaveBeenCalled();
    expect(value.value).toEqual(stored);
    app.unmount();
  });
});

describe('deliberate changes', () => {
  const partly = (): Promise<unknown> => Promise.resolve({ data: [{ value: 12, id: 12, label: 'Record 12' }], missing: [7, 3] });

  it('removes only the chosen entry of a partly loaded list', async () => {
    const { app, value, state } = mountField(EntityField, { type: 'country', multiple: true, sortable: true }, [7, 12, 3], partly);
    await vi.waitFor(() => expect(state.chosen[1]?.title).toBe('Record 12'));

    expect(state.chosen.map((item) => item.value)).toEqual([7, 12, 3]);
    state.remove(7);
    expect(value.value).toEqual([12, 3]);
    app.unmount();
  });

  it.each<[string, Component, Record<string, unknown>]>([
    ['records', EntityField, { type: 'customer', multiple: true }],
    ['files', MediaField, { multiple: true }],
  ])('removes %s that may not be shown only after a question', async (_kind, component, props) => {
    const denied = (): Promise<unknown> => Promise.reject(new ApiError({ status: 403, title: 'forbidden' } as Problem));
    const { app, value, state } = mountField(component, props, [7, 12, 3], denied);
    await vi.waitFor(() => expect(state.forbidden).toBe(true));

    ask.mockResolvedValueOnce(false);
    await state.removeUnavailable(12);
    expect(value.value).toEqual([7, 12, 3]);
    ask.mockResolvedValueOnce(true);
    await state.removeUnavailable(12);
    expect(value.value).toEqual([7, 3]);
    app.unmount();
  });

  it('empties and replaces a value without a record', async () => {
    const { app, value, state } = mountField(EntityField, { type: 'country' }, 7, partly);
    await settle();
    state.pick(null);
    expect(value.value).toBeNull();
    state.pick(12);
    expect(value.value).toBe(12);
    app.unmount();
  });
});
