// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// What the components of search, filters and sortings do on their own when their input changes. The tests have no browser
// and compile templates for the server only, so they use the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, type ComponentInternalInstance, createRenderer, h, nextTick, reactive, ssrContextKey } from 'vue';
import type { AdminApiClient } from '../src/api/client';
import type { FacetSettings } from '../src/api/types/search-settings';
import FacetSettingsForm from '../src/features/search-settings/components/FacetSettingsForm.vue';
import SearchIndexCard from '../src/features/search-settings/components/SearchIndexCard.vue';
import { shownInCategories } from '../src/features/search-settings/searchSettings';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

// Loads style sheets, which Node cannot read
vi.mock('vuetify/components', () => ({ VNumberInput: {}, VExpansionPanel: {}, VExpansionPanels: {}, VExpansionPanelText: {} }));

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

/** Mounts a component whose props can change; returns what it offers to its template. */
function mount<T>(component: Component, props: Record<string, unknown>): T {
  let instance: ComponentInternalInstance | null = null;
  const app = createApp({ render: () => h(component, { ...props, onVnodeMounted: (node: { component: ComponentInternalInstance | null }) => { instance = node.component; } }) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(i18n).mount(element());

  return (instance as unknown as { setupState: T }).setupState;
}

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
  await loadModuleMessages('search-settings');
});

describe('name of a filter in the address', () => {
  it('follows the label of a new filter, but never changes once the filter exists', async () => {
    const settings = reactive<FacetSettings>({ label: '', field: '', mode: '', parameter: '', suffix: '', digits: 2, template: null });
    const props = reactive({
      modelValue: settings, type: 'attribute', creating: true, defaultLabel: null, storedLabel: '', errors: [], fieldErrors: () => [], readonly: false,
      options: { attributeFields: [], conditions: {}, variantGroups: [], streams: [], currencies: [], customerGroups: [] },
    });
    mount(FacetSettingsForm, props);
    settings.label = 'Größe';
    await nextTick();
    expect(settings.parameter).toBe('groesse');

    // Saved: the page keeps the form, as the address of the page changes only
    props.creating = false;
    await nextTick();
    settings.label = 'Konfektionsgröße';
    await nextTick();
    expect(settings.parameter, 'saved links would break').toBe('groesse');
  });
});

describe('rebuild of the search index', () => {
  it('asks again for a field that is saved during or after a rebuild', async () => {
    const get = vi.fn().mockResolvedValue({ lastUpdate: null, runId: null, elasticsearch: false, enterpriseSearch: false });
    const post = vi.fn().mockResolvedValue({ runId: 7 });
    useSessionStore().use({ get, post } as unknown as AdminApiClient);
    const started = vi.fn();
    const props = reactive({ rebuildNeeded: true, onStarted: () => { started(); props.rebuildNeeded = false; } });
    const card = mount<{ start: () => Promise<void>; askForRebuild: boolean; runId: number | null }>(SearchIndexCard, props);
    await vi.waitFor(() => expect(get).toHaveBeenCalled());
    expect(card.askForRebuild).toBe(true);
    await card.start();
    await nextTick();
    expect(started).toHaveBeenCalledTimes(1);
    expect([card.runId, card.askForRebuild]).toEqual([7, false]);
    props.rebuildNeeded = true;
    await nextTick();
    expect(card.askForRebuild).toBe(true);
  });
});

describe('category filter', () => {
  it('is never listed as shown in categories, where the shop removes it', () => {
    expect(shownInCategories({ type: 'category', displayInCategories: true })).toBe(false);
    expect(shownInCategories({ type: 'price', displayInCategories: true })).toBe(true);
    expect(shownInCategories({ displayInCategories: false })).toBe(false);
  });
});
