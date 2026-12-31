// @vitest-environment client-templates
// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Tile of a plugin with its own display: used only for its own tile, and the rows of the server replace it if it fails.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, h } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import texts from '../src/extensions/i18n';
import { clearRegistry, commit, emptyRegistration } from '../src/extensions/registry';
import { resetExtensions } from '../src/extensions/state';
import DashboardTile from '../src/features/dashboard/DashboardTile.vue';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import { createApp, page, TreeNode } from './support/nodeTree';
import { settled } from './support/settled';

const data = { value: 7, rows: [{ label: 'Ohne Tabelle', value: '7' }], empty: null, linkLabel: null, link: null };
let close = (): void => undefined;

async function show(plugin: string): Promise<TreeNode> {
  const tile = { name: 'acme-size-gaps', plugin, label: 'Größen', width: 1 };
  const app = createApp({ render: () => h('app-page', [h(DashboardTile, { tile: tile as never, refresh: 0 })]) });
  app.config.warnHandler = () => undefined;
  const root = new TreeNode('root');
  app.use(i18n).use(createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { render: () => null } }] })).mount(root);
  close = () => app.unmount();
  await settled();
  return root;
}

function register(component: () => Promise<{ default: Component }>): void {
  const owner = { plugin: 'AcmeSize', label: 'Größenberater', prefix: 'acme-size' };
  commit({ ...emptyRegistration(), tiles: [{ owner, tile: 'acme-size-gaps', component }] as never });
}

beforeEach(async () => {
  setActivePinia(createPinia());
  vi.stubGlobal('document', page);
  vi.spyOn(console, 'error').mockImplementation(() => undefined);
  resetExtensions();
  clearRegistry();
  i18n.global.locale.value = 'de';
  await loadModuleMessages('dashboard');
  i18n.global.mergeLocaleMessage('de', texts.de as never);
  vi.spyOn(useSessionStore(), 'api').mockReturnValue({ get: () => Promise.resolve({ data }) } as never);
});
afterEach(() => {
  close();
  clearRegistry();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

describe('tile of a plugin', () => {
  it('is drawn by the plugin with the answer of the server', async () => {
    register(() => Promise.resolve({ default: { props: ['data'], render(this: { data: typeof data }) { return h('own', `Lücken: ${this.data.value}`); } } }));
    const root = await show('AcmeSize');
    expect(root.all('own')[0]?.text).toBe('Lücken: 7');
    expect(root.all('dd')).toHaveLength(0);
  });

  it('shows its rows and a notice if its own display fails', async () => {
    register(() => Promise.resolve({ default: { render: () => { throw new Error('x'); } } }));
    const root = await show('AcmeSize');
    expect(root.all('dd').map((node) => node.text)).toEqual(['7']);
    expect(root.all('v-alert')[0]?.text).toContain('Größenberater');
    expect(root.all('h2').map((node) => node.text)).toEqual(['Größen']);
  });

  it('is not drawn by another plugin', async () => {
    register(() => Promise.resolve({ default: { render: () => h('own', 'x') } }));
    const root = await show('OtherPlugin');
    expect(root.all('own')).toHaveLength(0);
    expect(root.all('dd')).toHaveLength(1);
  });
});
