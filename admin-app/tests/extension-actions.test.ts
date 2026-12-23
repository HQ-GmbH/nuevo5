// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Running actions of plugins (extensions/actions.ts): question, lock, messages and loading again. No browser.
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, defineComponent, nextTick, ref } from 'vue';
import { type ActionRunner, useExtensionActions } from '../src/extensions/actions';
import common from '../src/extensions/i18n';
import texts from '../src/extensions/i18nRecord';
import type { ExtensionAction } from '../src/extensions/types';
import { action as validate } from '../src/extensions/validate';
import { emptyRegistration } from '../src/extensions/registry';
import { i18n } from '../src/i18n';

const element = (): object => ({});
const { createApp } = createRenderer<object, object>({
  createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined,
  insert: () => undefined, remove: () => undefined, parentNode: element, nextSibling: () => null, patchProp: () => undefined,
});
const owner = { plugin: 'AcmeSize', label: 'Größenberater', prefix: 'acme-size' };
const reload = vi.fn();
const ask = vi.fn();
const id = ref(1);

function action(run: (target: never) => unknown, extra: object = {}): ExtensionAction {
  return validate({ place: 'selection', on: 'articles', name: 'assign', label: 'assign', run, ...extra } as never, owner, emptyRegistration());
}
function runner(): { runner: ActionRunner; close: () => void } {
  let state: ActionRunner | null = null;
  const app = createApp(defineComponent(() => {
    state = useExtensionActions({ reload, scope: () => id.value, ask });
    return () => null;
  }));
  app.use(i18n).mount(element());
  return { runner: state!, close: () => app.unmount() };
}
const problem = (status: number, message: string, code: string | null = null): Error => Object.assign(new Error(message), { status, code });

beforeEach(() => {
  reload.mockReset();
  ask.mockReset();
  id.value = 1;
  vi.spyOn(console, 'error').mockImplementation(() => undefined);
  i18n.global.locale.value = 'de';
  for (const messages of [common.de, texts.de, { plugin: { 'acme-size': { assign: 'Zuordnen', done: '{count} zugeordnet', sure: 'Wirklich?', yes: 'Ja' } } }]) {
    i18n.global.mergeLocaleMessage('de', messages as never);
  }
});

describe('action of a plugin', () => {
  it('shows its message and loads again', async () => {
    const { runner: state } = runner();
    const run = vi.fn(() => ({ message: { key: 'done', values: { count: 2 } }, reload: true }));
    expect(await state.run(action(run), { ids: [4, 5] })).toBe(true);
    expect(run).toHaveBeenCalledWith({ ids: [4, 5] });
    expect(state.outcome).toEqual({ type: 'success', text: '2 zugeordnet', failed: [] });
    expect([reload.mock.calls.length, state.running]).toEqual([1, null]);
    state.dismiss();
    expect(state.outcome).toBeNull();
  });

  it('says nothing if the plugin returns nothing', async () => {
    const { runner: state } = runner();
    expect([await state.run(action(() => undefined)), state.outcome, reload.mock.calls.length]).toEqual([true, null, 0]);
  });

  it('lists what did not work, whatever the plugin returns', async () => {
    const { runner: state } = runner();
    await state.run(action(() => ({ failed: [{ id: 7, reason: 'gesperrt' }, { id: '8' }, null, 'x', { id: 'y' }] })));
    expect(state.outcome).toMatchObject({ type: 'warning', text: 'Die Aktion ist abgeschlossen, hat aber nicht überall geklappt.' });
    expect(state.outcome?.failed.slice(0, 2)).toEqual([{ id: 7, reason: 'gesperrt' }, { id: 8, reason: '' }]);
    expect(state.outcome?.failed).toHaveLength(2);
  });

  it('asks before, without showing that it runs', async () => {
    const { runner: state } = runner();
    const run = vi.fn();
    const item = action(run, { confirm: { title: 'sure', confirmLabel: 'yes', danger: true } });
    ask.mockImplementation(() => { expect(state.running).toBeNull(); return Promise.resolve(false); });
    expect([await state.run(item), run.mock.calls.length]).toEqual([false, 0]);
    expect(ask).toHaveBeenCalledWith({ title: 'Wirklich?', confirmLabel: 'Ja', danger: true });
    ask.mockResolvedValue(true);
    expect([await state.run(item), run.mock.calls.length]).toEqual([true, 1]);
  });

  it('runs alone', async () => {
    const { runner: state } = runner();
    let finish = (): void => undefined;
    const slow = action(() => new Promise<void>((resolve) => { finish = resolve; }));
    const other = vi.fn();
    const first = state.run(slow);
    expect(state.running).toBe(slow);
    expect([await state.run(action(other)), other.mock.calls.length]).toEqual([false, 0]);
    finish();
    expect([await first, state.running, await state.run(action(other))]).toEqual([true, null, true]);
  });

  it('does not start with more rows than it takes', async () => {
    const { runner: state } = runner();
    const run = vi.fn();
    await state.run(action(run, { max: 2 }), { ids: [1, 2, 3] });
    expect([run.mock.calls.length, state.outcome?.type, state.outcome?.text]).toEqual([0, 'warning', 'Du hast 3 Einträge gewählt. Diese Aktion geht mit höchstens 2 auf einmal.']);
  });

  it.each([
    [problem(409, 'Die Tabelle ist gesperrt.'), 'Die Tabelle ist gesperrt.'],
    [problem(409, 'Conflict'), 'Das geht im aktuellen Zustand nicht. Bitte lade die Seite neu und versuche es noch einmal.'],
    [problem(403, 'Missing privilege x'), 'Dafür fehlt dir das Recht.'],
    [problem(500, 'SQL'), 'Die Aktion „Zuordnen“ von „Größenberater“ ist fehlgeschlagen.'],
    [new Error('x is undefined'), 'Die Aktion „Zuordnen“ von „Größenberater“ ist fehlgeschlagen.'],
    [problem(403, 'x', 'password_cancelled'), undefined],
  ])('explains an error (%s)', async (error, text) => {
    const { runner: state } = runner();
    expect(await state.run(action(() => { throw error; }))).toBe(false);
    expect([state.outcome?.text, state.running, reload.mock.calls.length]).toEqual([text, null, 0]);
  });

  it('says nothing on the page of another record or after the page was left', async () => {
    const { runner: state, close } = runner();
    let finish = (_result: object): void => undefined;
    const slow = action(() => new Promise((resolve) => { finish = resolve; }));
    const done = { message: 'done', reload: true };
    let run = state.run(slow);
    id.value = 2;
    await nextTick();
    expect([state.running, await state.run(action(() => ({ message: 'assign' }))), state.outcome?.text]).toEqual([null, true, 'Zuordnen']);
    finish(done);
    await run;
    expect([state.outcome?.text, reload.mock.calls.length]).toEqual(['Zuordnen', 0]);
    run = state.run(slow);
    close();
    finish(done);
    await run;
    expect([state.outcome, reload.mock.calls.length]).toEqual([null, 0]);
  });
});
