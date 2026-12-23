// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createPinia } from 'pinia';
import { createSSRApp, defineComponent } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { describe, expect, it, vi } from 'vitest';
import { useDelete } from '../src/composables/useDelete';
import { i18n } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const answers: ((confirmed: boolean) => void)[] = [];
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => () => new Promise<boolean>((resolve) => answers.push(resolve)) }));

describe('useDelete', () => {
  it('shows progress while it looks up and deletes, not while the question waits', async () => {
    let finish: () => void = () => undefined;
    const sent = vi.fn(() => new Promise<void>((resolve) => { finish = resolve; }));
    const done = vi.fn();
    let used!: ReturnType<typeof useDelete>;
    await renderToString(createSSRApp(defineComponent(() => {
      vi.spyOn(useSessionStore(), 'api').mockReturnValue({ get: () => Promise.resolve({ data: [] }), delete: sent } as never);
      used = useDelete({ type: 'manufacturer', path: (id) => `/manufacturers/${id}`, done });

      return () => null;
    })).use(i18n).use(createPinia()));

    const removed = used.remove(7, 'Beispiel');
    expect(used.busy.value).toBe(true);
    await vi.waitFor(() => expect(answers).toHaveLength(1));
    expect(used.busy.value).toBe(false);
    expect(await used.remove(7, 'Beispiel'), 'one at a time').toBe(false);
    answers[0]!(true);
    await vi.waitFor(() => expect(sent).toHaveBeenCalledWith('/manufacturers/7'));
    expect(used.busy.value).toBe(true);
    finish();
    expect(await removed).toBe(true);
    expect([used.busy.value, done.mock.calls]).toEqual([false, [[7]]]);
  });
});
