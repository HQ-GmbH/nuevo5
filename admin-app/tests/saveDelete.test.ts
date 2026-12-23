// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Saving, deleting and leaving with the answers of the API contract (fixtures/shared).
import { createPinia, setActivePinia } from 'pinia';
import { createSSRApp, defineComponent } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { type AdminApiClient, ApiError, type Problem } from '../src/api/client';
import type { SessionData } from '../src/api/types/common';
import { type DeleteFindings, deleteRecord } from '../src/composables/useDelete';
import { useSave } from '../src/composables/useSave';
import { leaveGuard } from '../src/composables/useUnsavedChanges';
import { i18n, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import changed from './fixtures/shared/problem-changed.json';
import inUse from './fixtures/shared/problem-in-use.json';
import invalid from './fixtures/shared/problem-invalid.json';
import usages from './fixtures/shared/usages.json';

const problem = (value: unknown): ApiError => new ApiError(value as Problem);
const status = (code: number): ApiError => problem({ type: 'about:blank', title: 'x', status: code });

/** Runs a composable in setup(), as useI18n() needs a component. */
async function inSetup<T>(run: () => T): Promise<T> {
  let result: T | undefined;
  const app = createSSRApp(defineComponent({ setup() { result = run(); return () => null; } }));
  await renderToString(app.use(i18n));
  return result as T;
}

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
});

describe('useSave', () => {
  async function setup(client: object, method?: 'post') {
    useSessionStore().use(client as AdminApiClient);
    const done = vi.fn();
    return { done, ...(await inSetup(() => useSave({ method, path: () => '/things/4', changed: () => 'h:1', done }))) };
  }

  it('sends the state it read and takes over the answer', async () => {
    const put = vi.fn().mockResolvedValue({ changed: 'h:2' });
    const { save, done, message } = await setup({ put });
    expect(await save({ name: 'a' })).toBe(true);
    expect(put).toHaveBeenCalledWith('/things/4', { name: 'a', changed: 'h:1' });
    expect(done).toHaveBeenCalledWith({ changed: 'h:2' });
    expect(message.value).toEqual({ type: 'success', text: 'Gespeichert.' });
  });

  it('sends no "changed" for a new record', async () => {
    const post = vi.fn().mockResolvedValue({ changed: null });
    const { save } = await setup({ post }, 'post');
    await save({ name: 'a' });
    expect(post).toHaveBeenCalledWith('/things/4', { name: 'a' });
  });

  it('uses the text of the module for a refusal it knows', async () => {
    const refusal = (code: string): ApiError => problem({ type: 'about:blank', title: 'x', status: 409, code });
    const put = vi.fn().mockRejectedValueOnce(refusal('file_missing')).mockRejectedValueOnce(refusal('other'));
    useSessionStore().use({ put } as unknown as AdminApiClient);
    const { save, message } = await inSetup(() => useSave({ path: () => '/things/4', changed: () => 'h:1', done: vi.fn(), problemKey: ({ code }) => (code === 'file_missing' ? 'save.notFound' : null) }));
    await save({});
    expect(message.value?.text).toBe(i18n.global.t('save.notFound'));
    await save({});
    expect(message.value?.text).toBe(i18n.global.t('save.refused'));
  });

  it('fills the placeholders of the text of the module', async () => {
    const put = vi.fn().mockRejectedValue(problem({ type: 'about:blank', title: 'x', status: 409, code: 'in_use' }));
    useSessionStore().use({ put } as unknown as AdminApiClient);
    const { save, message } = await inSetup(() => useSave({ path: () => '/things/4', changed: () => 'h:1', done: vi.fn(), problemKey: () => ['html.toolbar', { field: 'Text 7' }] }));
    await save({});
    expect(message.value?.text).toContain('Text 7');
  });

  it('offers to save anyway after a conflict', async () => {
    const put = vi.fn().mockRejectedValueOnce(problem(changed)).mockResolvedValue({ changed: 'h:3' });
    const { save, conflict, message } = await setup({ put });
    expect(await save({ name: 'a' })).toBe(false);
    expect([conflict.value, message.value]).toEqual([true, null]);
    expect(await save({ name: 'a' }, true)).toBe(true);
    expect(put).toHaveBeenLastCalledWith('/things/4', { name: 'a', changed: 'h:1', force: true });
    expect(conflict.value).toBe(false);
  });

  it('gives errors to their fields', async () => {
    const { save, fieldErrors, clear } = await setup({ put: () => Promise.reject(problem(invalid)) });
    await save({});
    expect(fieldErrors('name')).toEqual(['Bitte fülle dieses Feld aus.']);
    expect(fieldErrors('positions.2.articleId')).toEqual(['Diesen Eintrag gibt es nicht mehr.']);
    expect(fieldErrors('other')).toEqual([]);
    clear();
    expect(fieldErrors('name')).toEqual([]);
  });

  it('names a missing right, a lost connection and other errors', async () => {
    for (const [code, text] of [[403, 'Recht'], [0, 'nicht erreichbar'], [404, 'nicht mehr'], [500, 'Fehler']] as const) {
      const { save, message } = await setup({ put: () => Promise.reject(status(code)) });
      await save({});
      expect(message.value?.text).toContain(text);
    }
  });

  it('sends only one request at a time', async () => {
    const put = vi.fn().mockResolvedValue({ changed: null });
    const { save } = await setup({ put });
    expect(await Promise.all([save({}), save({})])).toEqual([true, false]);
    expect(put).toHaveBeenCalledTimes(1);
  });
});

describe('deleteRecord', () => {
  const record = { type: 'manufacturer', id: 5, path: '/manufacturers/5' };

  it('looks up the usage, asks and deletes', async () => {
    const api = { get: vi.fn().mockResolvedValue(usages), delete: vi.fn().mockResolvedValue(undefined) };
    expect(await deleteRecord(api, record, () => Promise.resolve(true))).toBe('deleted');
    expect(api.get).toHaveBeenCalledWith('/usages/manufacturer?ids%5B%5D=5');
    expect(api.delete).toHaveBeenCalledWith('/manufacturers/5');
  });

  it('never deletes what is blocked, even if confirmed', async () => {
    const api = { get: vi.fn().mockResolvedValue(usages), delete: vi.fn() };
    const seen: DeleteFindings[] = [];
    expect(await deleteRecord(api, { ...record, id: 4 }, (findings) => { seen.push(findings); return Promise.resolve(true); })).toBe('cancelled');
    expect(seen[0]).toMatchObject({ forceable: false, suggestion: 'reassign' });
    expect(api.delete).not.toHaveBeenCalled();
  });

  it('asks again with what the API found and only then uses force', async () => {
    const api = { get: vi.fn().mockRejectedValue(status(404)), delete: vi.fn().mockRejectedValueOnce(problem({ ...inUse, forceable: true })).mockResolvedValue(undefined) };
    const confirm = vi.fn().mockResolvedValue(true);
    expect(await deleteRecord(api, record, confirm)).toBe('deleted');
    expect(confirm.mock.calls.map(([findings]) => (findings as DeleteFindings).usages.length)).toEqual([0, 1]);
    expect(api.delete.mock.calls).toEqual([['/manufacturers/5'], ['/manufacturers/5?force=1']]);
  });

  it('passes on conflicts of the module and missing rights', async () => {
    const own = { ...inUse, usages: undefined, numbers: ['SW1'] };
    await expect(deleteRecord({ get: () => Promise.reject(status(404)), delete: () => Promise.reject(problem(own)) }, record, () => Promise.resolve(true))).rejects.toThrow(ApiError);
    await expect(deleteRecord({ get: () => Promise.reject(status(403)), delete: vi.fn() }, record, () => Promise.resolve(true))).rejects.toThrow(ApiError);
  });
});

describe('leaving with unsaved changes', () => {
  it('asks only if something changed, and once at a time', async () => {
    let dirty = false;
    const ask = vi.fn().mockResolvedValue(false);
    const guard = leaveGuard(() => dirty, ask);
    expect(await guard()).toBe(true);
    dirty = true;
    expect(await Promise.all([guard(), guard()])).toEqual([false, false]);
    expect(ask).toHaveBeenCalledTimes(1);
    await guard();
    expect(ask).toHaveBeenCalledTimes(2);
  });
});

describe('rights', () => {
  it('knows the rights of the role and lets the API decide without them', () => {
    const session = useSessionStore();
    session.use({ setCsrfToken: () => undefined } as unknown as AdminApiClient);
    session.session = { privileges: { article: ['read'] } } as unknown as SessionData;
    expect([session.can('article', 'read'), session.can('article', 'save'), session.can('constructor', 'name')]).toEqual([true, false, false]);
    expect(session.canAny([['order', 'read'], ['article', 'read']])).toBe(true);
    session.session = {} as SessionData;
    expect(session.can('article', 'save')).toBe(true);
  });
});
