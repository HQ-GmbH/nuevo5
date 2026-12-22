// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Number for the slider in the dialog of a property value. The tests have no browser, so they use the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, it, vi } from 'vitest';
import { type ComponentInternalInstance, createRenderer, h, nextTick, ssrContextKey } from 'vue';
import type { AdminApiClient } from '../src/api/client';
import ValueDialog from '../src/features/properties/ValueDialog.vue';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

vi.mock('../src/composables/confirm', () => ({ useConfirm: () => () => Promise.resolve(true) }));
vi.mock('../src/focus', () => ({ returnFocus: () => undefined }));

/** Shows nothing */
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

interface Dialog { value: string; number: string; numberTyped: boolean; numberHint: string; submit: () => Promise<void> }
const stored = {
  id: 5, groupId: 2, group: 'Länge', value: 'ca. 10 cm', position: 0, place: 1, articleCount: 1, mediaId: null, mediaName: null, mediaPath: null, previewPath: null,
  manualNumber: 10.5, number: 10.5, numberReason: null, numberSuggestion: null, attributes: {}, changed: 'x',
};
const put = vi.fn();

async function dialog(): Promise<Dialog> {
  let instance: ComponentInternalInstance | null = null;
  const app = createApp({ render: () => h(ValueDialog, { valueId: 5, open: true, onVnodeMounted: (node: { component: ComponentInternalInstance | null }) => { instance = node.component; } }) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(i18n).mount(element());
  const state = (instance as unknown as { setupState: Dialog }).setupState;
  await vi.waitFor(() => { expect(state.value).toBe('ca. 10 cm'); });
  await nextTick();

  return state;
}

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
  await loadModuleMessages('properties');
  put.mockReset().mockResolvedValue(stored);
  useSessionStore().use({ get: () => Promise.resolve(stored), put } as unknown as AdminApiClient);
});

it('drops the number with the text it belonged to', async () => {
  const state = await dialog();
  expect(state.number).toBe('10,5');
  state.value = '20 cm';
  await nextTick();
  expect(state.number).toBe('');
  expect(state.numberHint).toContain('10,5');
  await state.submit();
  expect(put.mock.calls[0]?.[1]).toMatchObject({ value: '20 cm', manualNumber: null });
});

it('brings the number back with the old text', async () => {
  const state = await dialog();
  state.value = 'ca. 10 c';
  await nextTick();
  state.value = 'ca. 10 cm';
  await nextTick();
  expect(state.number).toBe('10,5');
});

it('keeps a number typed for the new text', async () => {
  const state = await dialog();
  state.number = '21';
  state.numberTyped = true;
  state.value = 'ca. 21 cm';
  await nextTick();
  await state.submit();
  expect(put.mock.calls[0]?.[1]).toMatchObject({ value: 'ca. 21 cm', manualNumber: 21 });
});
