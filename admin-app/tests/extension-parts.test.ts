// @vitest-environment client-templates
// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Parts of the backend for plugins, drawn: whole page in the boundary, notices of the frame, missing pages and sdk.ui.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, h, ref } from 'vue';
import ExtensionBoundary from '../src/extensions/ExtensionBoundary.vue';
import ExtensionMissing from '../src/extensions/ExtensionMissing.vue';
import ExtensionNotice from '../src/extensions/ExtensionNotice.vue';
import ExtensionProblems from '../src/extensions/ExtensionProblems.vue';
import texts from '../src/extensions/i18n';
import { extensions, resetExtensions } from '../src/extensions/state';
import { i18n } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import { entry } from './support/extensions';
import { createApp, page, TreeNode } from './support/nodeTree';

let close = (): void => undefined;
const reload = vi.fn();

function show(component: Component, props: Record<string, unknown> = {}, slots: Record<string, (given: Record<string, unknown>) => unknown> = {}): TreeNode {
  const app = createApp({ render: () => h('app-page', [h(component, props, slots)]) });
  app.config.warnHandler = () => undefined;
  app.component('v-btn', { emits: ['click'], setup: (_props: object, { emit, slots: own }: { emit: (name: string) => void; slots: Record<string, (() => unknown) | undefined> }) => () => h('button', { onClick: () => emit('click') }, own.default?.() as never) });
  const root = new TreeNode('root');
  app.use(i18n).mount(root);
  close = () => app.unmount();
  return root;
}
const settle = (): Promise<void> => new Promise((resolve) => { setTimeout(resolve, 5); });

beforeEach(() => {
  setActivePinia(createPinia());
  vi.stubGlobal('document', page);
  vi.stubGlobal('window', { location: { reload } });
  vi.stubGlobal('sessionStorage', { getItem: () => null, setItem: () => undefined, removeItem: () => undefined });
  vi.spyOn(console, 'error').mockImplementation(() => undefined);
  vi.spyOn(console, 'warn').mockImplementation(() => undefined);
  reload.mockReset();
  resetExtensions();
  i18n.global.locale.value = 'de';
  i18n.global.mergeLocaleMessage('de', texts.de as never);
});
afterEach(() => {
  close();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

describe('page of a plugin', () => {
  const props = { mode: 'page', plugin: 'Größenberater', heading: 'Tabellen' };

  it('leaves the heading to the plugin once it is there', async () => {
    const root = show(ExtensionBoundary, { ...props, component: () => Promise.resolve({ default: { render: () => h('h1', 'Eigene') } }) });
    expect(root.all('h1').map((node) => node.text)).toEqual(['Tabellen']);
    await settle();
    expect(root.all('h1').map((node) => node.text)).toEqual(['Eigene']);
  });

  it('has a heading, a new attempt and a way out if it fails', async () => {
    const component = vi.fn().mockRejectedValueOnce(new Error('x')).mockResolvedValue({ default: { render: () => h('good') } });
    const root = show(ExtensionBoundary, { ...props, component });
    await settle();
    expect([root.all('h1')[0]?.text, root.all('v-alert')[0]?.text]).toEqual(['Tabellen', '„Größenberater“ konnte diese Seite nicht anzeigen. Erneut versuchen Zur Startseite']);
    root.all('button')[0]?.click();
    await settle();
    expect(root.all('good')).toHaveLength(1);
  });

  it('offers to load the page anew instead if plugins have changed in the meantime', async () => {
    Object.assign(extensions, { mode: 'ready', known: 'a', seen: 'a', refresh: () => { extensions.seen = 'b'; return Promise.resolve(); } });
    const root = show(ExtensionBoundary, { plugin: 'Größenberater', component: () => Promise.reject(new Error('404')) });
    await settle();
    expect(root.all('v-alert')[0]?.text).toBe('Plugins wurden geändert. Lade die Seite neu, wenn du fertig bist. Seite neu laden');
    expect(reload).not.toHaveBeenCalled();
    root.all('button')[0]?.click();
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('is explained if the plugin is off or not loaded in this window', () => {
    extensions.mode = 'ready';
    expect(show(ExtensionMissing, { path: '/ext/acme-size/a' }).text).toContain('Diese Seite gehört zu einem Plugin, das nicht aktiv ist');
    close();
    extensions.mode = 'off';
    expect(show(ExtensionMissing, { path: '/ext/acme-size/a' }).text).toContain('das gerade nicht geladen ist');
  });
});

describe('notices', () => {
  it.each([
    ['off', { mode: 'off' }, 'Erweiterungen sind in diesem Fenster aus. Wieder einschalten'],
    ['crashed', { mode: 'crashed', crashed: ['Größenberater'] }, 'diese Plugins geladen wurden: Größenberater.'],
    ['no list', { mode: 'failed' }, 'Das übrige Backend funktioniert.'],
    ['changed', { mode: 'ready', known: 'a', seen: 'b' }, 'Plugins wurden geändert.'],
    ['failed', { mode: 'ready', failed: [{ plugin: 'A', label: 'Acme', reason: 'error' }] }, 'nicht laden: Acme. Alles andere funktioniert. Erneut versuchen'],
    ['slow', { mode: 'ready', failed: [{ plugin: 'A', label: 'Acme', reason: 'slow' }] }, 'werden in diesem Fenster nicht mehr geladen: Acme.'],
  ])('say what is wrong: %s', (_what, state, text) => {
    Object.assign(extensions, state);
    const root = show(ExtensionNotice);
    expect(root.text).toContain(text);
    expect(root.all('button')).toHaveLength(1);
  });

  it('tell only those who manage plugins about versions that do not fit', () => {
    Object.assign(extensions, { mode: 'ready', sdk: '1.0', known: 'a', entries: [entry('AcmeSize', { label: 'Größenberater', status: 'sdk_too_old', sdk: ['1.2'] }), entry('AcmeRight', { status: 'missing_rights' })] });
    const session = useSessionStore();
    const can = vi.spyOn(session, 'can').mockReturnValue(false);
    // nothing at all, as an empty element would move the page down
    expect(show(ExtensionNotice).all('div')).toHaveLength(0);
    close();
    can.mockReturnValue(true);
    expect(show(ExtensionNotice).text).toContain('Die Erweiterung von „Größenberater“ ist aus: Sie braucht die SDK-Version 1.2, dieser Shop hat 1.0.');
    close();
    expect([show(ExtensionProblems, { plugin: 'AcmeSize' }).all('p').length, show(ExtensionProblems, { plugin: 'AcmeOther' }).all('p').length, show(ExtensionProblems).all('p').length]).toEqual([1, 0, 1]);
  });
});

describe('components for plugins', () => {
  it('get only what the contract promises', async () => {
    const received: Array<Record<string, unknown>> = [];
    const given: unknown[] = [];
    vi.doMock('../src/components/ResourceList.vue', () => ({ default: { inheritAttrs: false, setup: (_props: object, { attrs, slots, expose }: { attrs: Record<string, unknown>; slots: Record<string, ((values: object) => unknown) | undefined>; expose: (values: object) => void }) => { expose({ reload: () => { given.push('reload'); }, secret: () => undefined }); return () => { received.push({ ...attrs }); return h('list', [slots['item.a']?.({ item: 1, value: 2, column: 3 }), slots.empty?.({})] as never); }; } } }));
    const { ui } = await import('../src/extensions/ui');
    const list = ref<Record<string, () => Promise<void>> | null>(null);
    show(ui.ResourceList as unknown as Component, { ref: list, resource: '/x', 'item-key': 'id', selectable: '', extraQuery: {}, class: 'acme' }, { 'item.a': (values) => { given.push(values); return h('cell'); }, empty: () => { given.push('empty'); return h('p'); } });
    await vi.waitFor(() => expect(received).toHaveLength(1));
    expect(received[0]).toEqual({ resource: '/x', itemKey: 'id', selectable: '', class: 'acme' });
    expect(given).toEqual([{ item: 1, value: 2 }]);
    await list.value?.reload?.();
    expect([given.at(-1), list.value?.secret]).toEqual(['reload', undefined]);
    expect(vi.mocked(console.warn).mock.calls.flat().join()).toMatch(/"extraQuery".*slot "empty"/s);
    vi.doUnmock('../src/components/ResourceList.vue');
  });

  it('complete the fields of a form and draw it again with new values', async () => {
    const received: Array<Record<string, unknown>> = [];
    vi.doMock('../src/components/ConfigForm.vue', () => ({ default: { inheritAttrs: false, setup: (_props: object, { attrs }: { attrs: Record<string, unknown> }) => () => { received.push({ ...attrs }); return h('form'); } } }));
    vi.resetModules();
    const { ui } = await import('../src/extensions/ui');
    const values = ref({ a: 1 });
    show({ render: () => h(ui.ConfigForm as unknown as Component, { fields: [{ name: 'a', type: 'integer', label: 'A' }], modelValue: values.value }) });
    await vi.waitFor(() => expect(received).toHaveLength(1));
    expect(received[0]).toMatchObject({ fields: [{ name: 'a', help: null, required: false, scope: 'record' }], errors: {}, resettable: false });
    values.value = { a: 2 };
    await settle();
    expect(received.at(-1)?.modelValue).toEqual({ a: 2 });
  });

  it('explain an error of a request', async () => {
    const { default: ErrorMessage } = await import('../src/extensions/ErrorMessage.vue');
    const onRetry = vi.fn();
    const root = show(ErrorMessage, { error: { status: 403 }, onRetry });
    expect(root.text).toBe('Dafür fehlt dir das Recht. Erneut versuchen');
    root.all('button')[0]?.click();
    expect(onRetry).toHaveBeenCalledTimes(1);
    close();
    expect(show(ErrorMessage, { error: new Error('intern') }).text).toBe('Es ist ein Fehler aufgetreten. Einzelheiten stehen im Log des Shops.');
  });
});
