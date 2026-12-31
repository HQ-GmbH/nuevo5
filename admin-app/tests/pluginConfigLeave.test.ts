// @vitest-environment client-templates
// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Plugin configuration with unsaved input: whoever stays keeps the plugin, the shop and the input.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { h } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import type { AdminApiClient } from '../src/api/client';
import PluginConfigView from '../src/features/plugins/PluginConfigView.vue';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import { createApp, TreeNode } from './support/nodeTree';

let discard = false;
const ask = vi.fn(() => Promise.resolve(discard));
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => ask }));

const field = { name: 'apiUser', type: 'text', label: 'User', help: null, required: false, scope: 'shop', default: null, value: 'old', inherited: false, readOnly: false };
const shops = [{ id: 1, name: 'Main', default: true, mainId: null }, { id: 2, name: 'Second', default: false, mainId: null }];

describe('plugin configuration with unsaved input', () => {
  beforeEach(async () => {
    setActivePinia(createPinia());
    vi.stubGlobal('window', { addEventListener: () => undefined, removeEventListener: () => undefined, confirm: () => true });
    await loadModuleMessages('plugins');
    ask.mockClear();
  });
  afterEach(() => vi.unstubAllGlobals());

  it('keeps plugin and shop if the user stays, and starts with the first shop of another plugin', async () => {
    const get = vi.fn((address: string): Promise<unknown> => Promise.resolve(address === '/plugins/configurable'
      ? { items: ['AcmeOne', 'AcmeTwo'].map((name) => ({ name, label: name, active: true })) }
      : { plugin: { name: address.split('/')[2], label: 'x', description: null }, shopId: address.endsWith('shopId=2') ? 2 : 1, shops, fields: [field], groups: [], unsupported: [] }));
    useSessionStore().use({ get } as unknown as AdminApiClient);
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/plugin-config/:name?', name: 'plugin-config', component: PluginConfigView, props: true }] });
    await router.push('/plugin-config/AcmeOne');
    const root = new TreeNode('root');
    const app = createApp({ render: () => h(RouterView) });
    app.config.warnHandler = () => undefined;
    app.use(router).use(i18n).mount(root);
    const selects = (): TreeNode[] => root.all('v-select').filter((node) => node.props.class === 'selector');
    const choose = (index: number, value: unknown): void => (selects()[index]?.props['onUpdate:modelValue'] as (value: unknown) => void)(value);
    const chosen = (): unknown[] => selects().map((node) => node.props['model-value'] ?? node.props.modelValue);

    await vi.waitFor(() => expect(chosen()).toEqual(['AcmeOne', 1]));
    choose(1, 2);
    await vi.waitFor(() => expect(chosen()).toEqual(['AcmeOne', 2]));

    const input = root.all('v-text-field')[0];
    expect(input).toBeDefined();
    (input?.props['onUpdate:modelValue'] as (value: string) => void)('new');
    choose(0, 'AcmeTwo');
    await vi.waitFor(() => expect(ask).toHaveBeenCalledTimes(1));
    await new Promise((resolve) => setTimeout(resolve));
    expect(router.currentRoute.value.path).toBe('/plugin-config/AcmeOne');
    expect(chosen()).toEqual(['AcmeOne', 2]);

    discard = true;
    choose(0, 'AcmeTwo');
    await vi.waitFor(() => expect(chosen()).toEqual(['AcmeTwo', 1]));
    expect(get).toHaveBeenLastCalledWith('/plugins/AcmeTwo/config');
    app.unmount();
  });
});
