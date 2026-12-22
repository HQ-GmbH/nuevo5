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

describe('state of the search index', () => {
  it('asks for a rebuild after a change, but only shows the state', async () => {
    const get = vi.fn().mockResolvedValue({ lastUpdate: null, runId: 7, elasticsearch: false, enterpriseSearch: false });
    useSessionStore().use({ get } as unknown as AdminApiClient);
    const props = reactive({ rebuildNeeded: false });
    const card = mount<{ askForRebuild: boolean; runId: number | null }>(SearchIndexCard, props);
    await vi.waitFor(() => expect(card.runId).toBe(7));
    expect(card.askForRebuild).toBe(false);
    props.rebuildNeeded = true;
    await nextTick();
    expect(card.askForRebuild).toBe(true);
  });

  it('needs no rebuild while another search finds the articles', async () => {
    useSessionStore().use({ get: vi.fn().mockResolvedValue({ lastUpdate: null, runId: null, elasticsearch: true, enterpriseSearch: true }) } as unknown as AdminApiClient);
    const card = mount<{ askForRebuild: boolean; replaced: boolean }>(SearchIndexCard, { rebuildNeeded: true });
    await vi.waitFor(() => expect(card.replaced).toBe(true));
    expect(card.askForRebuild).toBe(false);
  });
});

describe('category filter', () => {
  it('is never listed as shown in categories, where the shop removes it', () => {
    expect(shownInCategories({ type: 'category', displayInCategories: true })).toBe(false);
    expect(shownInCategories({ type: 'price', displayInCategories: true })).toBe(true);
    expect(shownInCategories({ displayInCategories: false })).toBe(false);
  });
});
