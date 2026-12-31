// @vitest-environment client-templates
// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Own pages of a plugin next to its configuration: links by title and right, and what the form cannot show. The backend
// must not claim that a page replaces a button unless the plugin says so.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import type { PageDefinition } from '../../plugin-sdk/admin/index';
import type { UnsupportedSetting } from '../src/api/types/plugins';
import { clearRegistry, commit, emptyRegistration } from '../src/extensions/registry';
import { page } from '../src/extensions/validate';
import PluginMore from '../src/features/plugins/PluginMore.vue';
import PluginPageLinks from '../src/features/plugins/PluginPageLinks.vue';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import { createApp, TreeNode } from './support/nodeTree';

const component = (): Promise<never> => new Promise(() => undefined);
const RouterLink = defineComponent({ props: ['to'], setup: (props, { slots }) => () => h('a', { to: props.to }, slots.default?.()) });

function add(plugin: string, ...pages: Array<Partial<PageDefinition> & { name: string }>): void {
  const registration = emptyRegistration();
  const owner = { plugin, label: plugin, prefix: plugin.replace(/(?<=[a-z])(?=[A-Z])/g, '-').toLowerCase() };
  pages.forEach((values) => registration.pages.push(page({ path: values.name, title: `${values.name}.title`, component, ...values }, owner, registration)));
  commit(registration);
}

function draw(view: typeof PluginMore | typeof PluginPageLinks, props: { plugin: string; unsupported?: UnsupportedSetting[] }): { text: string; links: Array<[string, unknown]>; alerts: number } {
  const root = new TreeNode('root');
  const app = createApp({ render: () => h(view as never, props) });
  app.config.warnHandler = () => undefined;
  app.component('RouterLink', RouterLink).use(i18n).mount(root);
  const answer = { text: root.text, links: root.all('a').map((link): [string, unknown] => [link.text, link.props.to]), alerts: root.all('v-alert').length };
  app.unmount();

  return answer;
}

const button = (name: string, target: string | null = null): UnsupportedSetting => ({ name, label: `>> Button ${name}`, reason: 'type', page: target });
const setup = { name: 'ext.acme-pay.setup' };
let rights: string[];

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('plugins');
  i18n.global.mergeLocaleMessage('de', { plugin: { 'acme-pay': { setup: { title: 'Einrichtung' }, support: { title: 'Hilfe' }, order: { title: 'Zahlung' } } } } as never);
  rights = ['acme.read'];
  const session = useSessionStore();
  vi.spyOn(session, 'can').mockImplementation(() => false);
  session.canAny = (wanted) => wanted.some((right) => rights.includes(right.join('.')));
  session.menu = [{ id: 7, label: 'Plugin Manager', controller: 'PluginManager', action: 'Index', children: [] }] as never;
  add('AcmePay', { name: 'setup', rights: [['acme', 'read']] }, { name: 'support', rights: [['acme', 'support']] }, { name: 'order', path: 'order/:id(\\d+)' });
  add('AcmeOther', { name: 'setup' });
});
afterEach(clearRegistry);

describe('links to the pages of a plugin', () => {
  it('name the pages of this plugin the role may open, without pages of single records', () => {
    expect(draw(PluginPageLinks, { plugin: 'AcmePay' }).links).toEqual([['Einrichtung', setup]]);
    rights.push('acme.support');
    expect(draw(PluginPageLinks, { plugin: 'AcmePay' }).links.map(([text]) => text)).toEqual(['Einrichtung', 'Hilfe']);
    expect(draw(PluginPageLinks, { plugin: 'AcmeNone' }).links).toEqual([]);
  });
});

describe('what the form cannot show', () => {
  it('is only in the classic backend if the plugin has no page', () => {
    const { text, alerts, links } = draw(PluginMore, { plugin: 'AcmeNone', unsupported: [button('a'), button('b')] });
    expect(text).toContain('nur im klassischen Backend bearbeiten: Button a, Button b');
    expect([alerts, links]).toEqual([1, []]);
    expect(draw(PluginMore, { plugin: 'AcmeNone', unsupported: [] }).text).toBe('');
  });

  it('may be on a page of the plugin, which is not claimed', () => {
    const { text, alerts, links } = draw(PluginMore, { plugin: 'AcmePay', unsupported: [button('a')] });
    expect(text).toContain('Mehr zu diesem Plugin');
    expect(text).toContain('Nicht im Formular: Button a.');
    expect(text).not.toContain('nur im klassischen Backend');
    expect(text).not.toContain('Dort findest du auch');
    expect(alerts).toBe(0);
    expect(links).toEqual([['Einrichtung', setup], ['Im klassischen Backend öffnen', { name: 'legacy', params: { id: '7' } }]]);
  });

  it('is a link to the page the plugin names for it', () => {
    const { text, links } = draw(PluginMore, { plugin: 'AcmePay', unsupported: [button('a', 'setup')] });
    expect(links).toEqual([['Einrichtung', setup], ['Button a', setup]]);
    expect(text).not.toContain('klassischen Backend');
  });

  it('stays in the classic backend if the named page does not exist or the role may not open it', () => {
    const { text, links } = draw(PluginMore, { plugin: 'AcmePay', unsupported: [button('a', 'support'), button('b', 'typo'), button('c', 'order'), button('d', 'setup')] });
    expect(text).toContain('Nicht im Formular: Button a, Button b, Button c.');
    expect(links.map(([label]) => label)).toEqual(['Einrichtung', 'Button d', 'Im klassischen Backend öffnen']);
    rights = [];
    expect(draw(PluginMore, { plugin: 'AcmePay', unsupported: [button('a', 'setup')] })).toMatchObject({ alerts: 1, links: [] });
  });

  it('shows only the pages if the form has everything', () => {
    expect(draw(PluginMore, { plugin: 'AcmePay' }).links).toEqual([['Einrichtung', setup]]);
  });
});
