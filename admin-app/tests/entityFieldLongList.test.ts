// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// EntityField with thousands of entries: only the first names are loaded and drawn, the value stays complete. No browser
// and no template, see shippingMethodPage.test.ts.
import { createPinia, setActivePinia } from 'pinia';
import { expect, it, vi } from 'vitest';
import { createRenderer, h, ref, ssrContextKey } from 'vue';
import type { AdminApiClient } from '../src/api/client';
import EntityField from '../src/components/EntityField.vue';
import { i18n } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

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

interface FieldState {
  chosen: Array<{ value: number }>;
  visible: number;
  pick: (item: number) => void;
}

it('loads and shows a long list in parts', async () => {
  setActivePinia(createPinia());
  const get = vi.fn().mockResolvedValue({ data: [], missing: [] });
  useSessionStore().use({ get } as unknown as AdminApiClient);
  const ids = ref(Array.from({ length: 5000 }, (_item, index) => index + 1));
  const field = ref<{ $: { setupState: FieldState } } | null>(null);
  const app = createApp({ render: () => h(EntityField, { ref: field, type: 'article', multiple: true, maxItems: 50000, modelValue: ids.value, 'onUpdate:modelValue': (next: unknown) => { ids.value = next as number[]; } }) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(i18n).mount(element());
  const state = field.value!.$.setupState;
  expect(state.chosen).toHaveLength(100);
  await vi.waitFor(() => expect(get).toHaveBeenCalledTimes(1));

  state.pick(9999);
  await vi.waitFor(() => expect(state.chosen.at(-1)?.value).toBe(9999));
  expect(ids.value).toHaveLength(5001);

  state.visible += 100;
  await vi.waitFor(() => expect(state.chosen).toHaveLength(201));
  app.unmount();
});
