// @vitest-environment client-templates
// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// "Adapt a plugin": large plugins are worked on in the background; the page shows the progress, the result and errors.
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { h } from 'vue';
import { createMemoryHistory, createRouter, RouterView, type Router } from 'vue-router';
import type { AdminApiClient } from '../src/api/client';
import type { MigrationJob, MigrationRun } from '../src/api/types/plugins';
import module from '../src/features/plugins/module';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import { createApp, TreeNode } from './support/nodeTree';

vi.mock('../src/components/RunProgress.vue', () => ({
  default: { props: ['runType', 'runId', 'title'], emits: ['finished', 'gone'], render(this: { $props: { title: string }; $emit: (name: string) => void }) { return h('run-progress', { ...this.$props, onFinished: () => this.$emit('finished'), onGone: () => this.$emit('gone') }, this.$props.title); } } as object,
}));

interface PageState { file: File | null; upload: () => Promise<void>; applyChanges: () => Promise<void> }

const RUN: MigrationRun = { id: 4, kind: 'check', jobId: '20261231-100000-0123456789abcdef', name: 'Gross.zip', status: 'running', error: null, createdAt: '2026-12-31T10:00:00+01:00' };
const REPORT = { formatVersion: 1, outcome: 'works', complete: true, filesScanned: 9000, counts: { works: 0, adaptable: 0, blocked: 0 }, findings: [], skipped: {} };
const JOB = {
  id: RUN.jobId, createdAt: RUN.createdAt, expiresAt: RUN.createdAt, plugin: { name: 'Gross', label: 'Gross', version: '1.0', licenses: [] },
  consentRequired: false, consentGivenAt: null, consentRequest: null, report: REPORT, applied: null, installed: null,
} as unknown as MigrationJob;

let runs: MigrationRun[];
let job: MigrationJob;
const post = vi.fn();
const remove = vi.fn();
const settle = async (): Promise<void> => { for (let i = 0; i < 20; i += 1) { await new Promise((resolve) => setTimeout(resolve)); } };

async function open(path: string): Promise<{ root: TreeNode; router: Router; state: () => PageState }> {
  const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
  await router.push(path);
  const root = new TreeNode('root');
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.provide('config', { apiBase: '/admin-api/v1' });
  app.use(router).use(i18n).mount(root);
  await settle();

  return { root, router, state: () => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: PageState }).setupState };
}

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
  await loadModuleMessages('plugins');
  runs = [];
  job = JOB;
  post.mockReset();
  remove.mockReset().mockImplementation(async () => { runs = []; });
  const get = vi.fn(async (path: string) => (path === '/plugin-migration/jobs' ? { items: [], runs } : job));
  useSessionStore().use({ get, post, delete: remove } as unknown as AdminApiClient);
});

describe('large plugins', () => {
  it('are checked in the background, and the page then shows the report', async () => {
    const { root, router, state } = await open('/plugin-migration');
    expect(root.all('run-progress')).toEqual([]);
    post.mockImplementation(async () => { runs = [RUN]; return { run: RUN }; });
    state().file = new File(['x'], 'Gross.zip');
    await state().upload();
    await settle();
    expect(root.text).toContain('du kannst die Seite schließen');
    const [progress] = root.all('run-progress');
    expect([progress?.props.runType, progress?.props.runId, progress?.props.title]).toEqual(['plugin_migration', 4, 'Prüfung von Gross.zip']);
    expect(router.currentRoute.value.params.id ?? '').toBe('');

    runs = [];
    (progress?.props.onFinished as () => void)();
    await settle();
    expect(router.currentRoute.value.params.id).toBe(RUN.jobId);
    expect(root.text).toContain('9000 Dateien geprüft.');
  });

  it('show the progress again after the page was closed, and can be cancelled', async () => {
    runs = [{ ...RUN, kind: 'apply', name: 'Gross' }];
    const { root } = await open(`/plugin-migration/${RUN.jobId}`);
    const button = (label: string): TreeNode | undefined => root.all('v-btn').find((node) => node.text === label);
    expect(root.all('run-progress')[0]?.text).toBe('Angepasste Kopie von Gross');
    expect(button('Angepasste Kopie erstellen')?.props.disabled).toBe(true);

    button('Abbrechen')?.click();
    await settle();
    expect(remove).toHaveBeenCalledWith('/plugin-migration/runs/4');
    expect(root.all('run-progress')).toEqual([]);
    expect(button('Angepasste Kopie erstellen')?.props.disabled).toBe(false);
  });

  it('are shown as cancelled if another tab has cancelled them', async () => {
    runs = [RUN];
    const { root } = await open('/plugin-migration');
    runs = [];
    (root.all('run-progress')[0]?.props.onGone as () => void)();
    await settle();
    expect(root.all('run-progress')).toEqual([]);
    expect(root.text).toContain('Prüfung von Gross.zip: Abgebrochen.');
  });

  it('show the finished copy, or why it failed', async () => {
    const { root, state } = await open(`/plugin-migration/${RUN.jobId}`);
    const running: MigrationRun = { ...RUN, kind: 'apply', name: 'Gross' };
    post.mockImplementation(async () => { runs = [running]; return { run: running }; });
    await state().applyChanges();
    await settle();
    const finish = async (): Promise<void> => {
      (root.all('run-progress')[0]?.props.onFinished as () => void)();
      await settle();
    };
    const applied = { ...JOB, applied: { at: RUN.createdAt, changedFiles: 12, report: REPORT } } as unknown as MigrationJob;
    [runs, job] = [[], applied];
    await finish();
    expect(root.text).toContain('Angepasste Kopie erstellt, 12 Datei(en) geändert.');

    await state().applyChanges();
    await settle();
    runs = [{ ...running, status: 'failed', error: 'not_writable' }];
    await finish();
    expect(root.text).toContain('Die angepasste Kopie von Gross konnte nicht erstellt werden. Der Shop konnte nicht alle Dateien schreiben.');
    expect(root.text).not.toContain('Angepasste Kopie erstellt');
    root.all('v-btn').find((node) => node.text === 'Hinweis entfernen')?.click();
    await settle();
    expect(root.text).not.toContain('konnte nicht erstellt werden');
  });
});
