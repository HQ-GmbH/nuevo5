// @vitest-environment client-templates
// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Progress of a run: a run that no longer exists (cancelled in another tab) is no failure of the request.
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { h } from 'vue';
import { ApiError, type AdminApiClient } from '../src/api/client';
import RunProgress from '../src/components/RunProgress.vue';
import { i18n, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import { createApp, TreeNode } from './support/nodeTree';

vi.mock('../src/components/BackgroundRunsHint.vue', () => ({ default: { render: () => null } as object }));

const settle = async (): Promise<void> => { for (let i = 0; i < 20; i += 1) { await new Promise((resolve) => setTimeout(resolve)); } };

async function open(status: number): Promise<{ root: TreeNode; gone: ReturnType<typeof vi.fn> }> {
  return show(vi.fn().mockRejectedValue(new ApiError({ type: 'about:blank', title: '', status } as never)));
}

async function show(get: ReturnType<typeof vi.fn>): Promise<{ root: TreeNode; gone: ReturnType<typeof vi.fn> }> {
  useSessionStore().use({ get } as unknown as AdminApiClient);
  const gone = vi.fn();
  const root = new TreeNode('root');
  const app = createApp({ render: () => h(RunProgress, { runType: 'plugin_migration', runId: 4, onGone: gone }) });
  app.config.warnHandler = () => undefined;
  app.use(i18n).mount(root);
  await settle();

  return { root, gone };
}

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
});

describe('progress of a run', () => {
  it('tells that the run no longer exists, and tells the page', async () => {
    const { root, gone } = await open(404);
    expect(gone).toHaveBeenCalledTimes(1);
    expect(root.text).toContain('Er wurde abgebrochen oder entfernt.');
    expect(root.text).not.toContain('konnte nicht geladen werden');
  });

  it('offers to try again after a failed request', async () => {
    const { root, gone } = await open(500);
    expect(gone).not.toHaveBeenCalled();
    expect(root.text).toContain('Der Stand konnte nicht geladen werden.');
  });

  it('shows the same number as percent if there are 100 steps', async () => {
    // 57 / 100 * 100 is a little less than 57
    const { root } = await show(vi.fn().mockResolvedValue({ type: 'plugin_migration', id: 4, status: 'done', done: 57, total: 100, background: false, backgroundError: null, finished: false, result: null, startedAt: null, finishedAt: null }));
    expect(root.text).toContain('57 von 100 (57 %)');
  });
});
