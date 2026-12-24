// @vitest-environment client-templates
// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Parts of plugins on the page of a record: loading the record again (extensions/recordParts.ts), a part that fails and the
// list of failures of an action.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, computed, type ComputedRef, defineComponent, h, ref, shallowRef } from 'vue';
import type { AdminApiClient } from '../src/api/client';
import { provideDirtyParts } from '../src/composables/useDirtyParts';
import type { ActionRunner } from '../src/extensions/actions';
import ExtensionActionItems from '../src/extensions/ExtensionActionItems.vue';
import ExtensionActionMessage from '../src/extensions/ExtensionActionMessage.vue';
import ExtensionCards from '../src/extensions/ExtensionCards.vue';
import common from '../src/extensions/i18n';
import texts from '../src/extensions/i18nRecord';
import { useRecordRefresh } from '../src/extensions/recordParts';
import { clearRegistry, commit, emptyRegistration } from '../src/extensions/registry';
import type { ExtensionAction } from '../src/extensions/types';
import * as validate from '../src/extensions/validate';
import { i18n } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import { createApp, page, TreeNode } from './support/nodeTree';

const owner = { plugin: 'AcmeSize', label: 'Größenberater', prefix: 'acme-size' };
const settle = (): Promise<void> => new Promise((resolve) => { setTimeout(resolve, 5); });
let close = (): void => undefined;

function show(component: Component): TreeNode {
  const app = createApp({ render: () => h('app-page', [h(component)]) });
  app.config.warnHandler = () => undefined;
  const root = new TreeNode('root');
  app.use(i18n).mount(root);
  close = () => app.unmount();
  return root;
}

beforeEach(() => {
  setActivePinia(createPinia());
  vi.stubGlobal('document', page);
  vi.spyOn(console, 'error').mockImplementation(() => undefined);
  i18n.global.locale.value = 'de';
  for (const messages of [common.de, texts.de, { plugin: { 'acme-size': { title: 'Größen', clear: 'Leeren' } } }]) {
    i18n.global.mergeLocaleMessage('de', messages as never);
  }
});
afterEach(() => {
  close();
  clearRegistry();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

describe('loading the record again', () => {
  interface Item { id: number; changed: string | null; name: string }
  const record = shallowRef<Item | null>(null);
  const [dirty, saving] = [ref(false), ref(false)];
  const answers: Array<(value: Item | Error) => void> = [];
  const answer = async (index: number, value: Item | Error): Promise<void> => { answers[index]?.(value); await settle(); };
  let refresh = (): Promise<void> => Promise.resolve();
  const item = (changed: string, name = 'server', id = 5): Item => ({ id, changed, name });

  beforeEach(() => {
    [record.value, dirty.value, saving.value] = [item('a', 'first'), false, false];
    answers.length = 0;
    const get = vi.fn(() => new Promise((resolve, reject) => { answers.push((value) => (value instanceof Error ? reject(value) : resolve(value))); }));
    useSessionStore().use({ get } as unknown as AdminApiClient);
    show(defineComponent(() => {
      refresh = useRecordRefresh<Item>({
        record, path: (id) => `/items/${id}`, dirty: () => dirty.value, saving: () => saving.value,
        show: (fresh) => { record.value = fresh; }, setChanged: (changed) => { record.value = record.value && { ...record.value, changed }; },
      });
      return () => null;
    }));
  });

  it('decides about the input when the answer is there', async () => {
    void refresh();
    dirty.value = true;
    await answer(0, item('b'));
    expect(record.value).toEqual(item('b', 'first'));
  });

  it('takes the last answer only', async () => {
    void refresh();
    void refresh();
    await answer(1, item('c'));
    await answer(0, item('b'));
    expect(record.value).toEqual(item('c'));
  });

  it('asks again if another part of the page was saved in the meantime', async () => {
    void refresh();
    record.value = item('b', 'first');
    await answer(0, item('a'));
    expect([record.value.changed, answers.length]).toEqual(['b', 2]);
    await answer(1, item('b'));
    expect(record.value).toEqual(item('b'));
  });

  it('leaves another record, a page that is saving and an error alone', async () => {
    void refresh();
    record.value = item('a', 'other', 6);
    await answer(0, item('b'));
    expect(record.value).toEqual(item('a', 'other', 6));
    void refresh();
    saving.value = true;
    await answer(1, item('b', 'x', 6));
    expect(record.value).toEqual(item('a', 'other', 6));
    saving.value = false;
    void refresh();
    await answer(2, new Error('offline'));
    expect([record.value, answers.length]).toEqual([item('a', 'other', 6), 3]);
    record.value = null;
    await refresh();
    expect(answers).toHaveLength(3);
  });
});

describe('part of a plugin', () => {
  it('that fails or is created anew has no unsaved input any more', async () => {
    const fail = ref(false);
    const Part: Component = { emits: ['dirty'], setup: (_props: object, { emit }: { emit: (name: string, value: boolean) => void }) => () => { if (fail.value) { throw new Error('x'); } return h('plugin-part', { onClick: () => emit('dirty', true) }); } };
    const registration = emptyRegistration();
    registration.cards.push(validate.card('order', { name: 'advice', title: 'title', position: 'side', component: () => Promise.resolve({ default: Part }) }, owner, registration));
    commit(registration);
    let count: ComputedRef<number> = computed(() => -1);
    const root = show(defineComponent(() => {
      count = provideDirtyParts();
      return () => h('page', [h(ExtensionCards, { kind: 'order', position: 'side', recordId: 5, changed: null, readonly: false }), h('rest')]);
    }));
    await settle();
    root.all('plugin-part')[0]?.click();
    expect(count.value).toBe(1);
    fail.value = true;
    await settle();
    expect([count.value, root.all('v-card-title')[0]?.text, root.all('rest').length]).toEqual([0, 'Größen', 1]);
    expect(root.all('v-alert')[0]?.text).toContain('„Größenberater“ konnte diesen Bereich nicht anzeigen.');
  });
});

describe('actions', () => {
  const runner = (values: Partial<ActionRunner>): ActionRunner => ({ running: null, outcome: null, run: () => Promise.resolve(true), dismiss: () => undefined, ...values });
  const action = (label: string, plugin = owner): ExtensionAction => validate.action({ place: 'row', on: 'orders', name: 'clear', label, run: () => undefined } as never, plugin, emptyRegistration());

  it('names the plugin only where several have some, and are locked while one runs', () => {
    const items = (actions: ExtensionAction[], state = runner({})) => show({ render: () => h(ExtensionActionItems, { actions, runner: state }) }).all('v-list-item').map(({ props }) => [props.title, props.subtitle, props.disabled]);
    expect(items([action('clear')])).toEqual([['Leeren', undefined, false]]);
    close();
    const other = { plugin: 'Other', label: 'Anderes', prefix: 'other-one' };
    expect(items([action('clear'), action('x', other)], runner({ running: action('clear') }))).toEqual([['Leeren', 'Größenberater', true], ['plugin.other-one.x', 'Anderes', true]]);
  });

  it('list failures with the name of the record, but not without end', () => {
    const failed = Array.from({ length: 23 }, (_, index) => ({ id: index + 1, reason: index === 0 ? '<b>x</b>' : '' }));
    const root = show({ render: () => h(ExtensionActionMessage, { runner: runner({ outcome: { type: 'warning', text: 'Text', failed } }), nameOf: (id: number) => (id === 1 ? 'SW1' : null) }) });
    expect([root.all('li').length, root.all('li')[0]?.text, root.all('li')[1]?.text, root.all('li').at(-1)?.text]).toEqual([21, 'SW1: <b>x</b>', 'Eintrag 2', 'und 3 weitere']);
  });

  it('tell that they run', () => {
    const root = show({ render: () => h(ExtensionActionMessage, { runner: runner({ running: action('clear') }) }) });
    expect(root.all('v-progress-linear')[0]?.props['aria-label']).toBe('„Leeren“ wird ausgeführt');
  });
});
