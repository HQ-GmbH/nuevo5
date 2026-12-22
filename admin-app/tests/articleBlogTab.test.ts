// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Card "Blog articles" of the article page: what it sends. No browser and no template, see shopFormPage.test.ts.
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { ArticleBlog } from '../src/features/articles/articleTabs';
import ArticleBlogTab from '../src/features/articles/components/ArticleBlogTab.vue';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element,
  createText: element,
  createComment: element,
  setText: () => undefined,
  setElementText: () => undefined,
  insert: () => undefined,
  remove: () => undefined,
  parentNode: element,
  nextSibling: () => null,
  patchProp: () => undefined,
});

interface TabState {
  data: ArticleBlog | null;
  ids: number[];
  dirty: boolean;
  conflict: boolean;
  submit: (force?: boolean) => Promise<void>;
  reset: () => void;
  fieldError: (field: string, prefix: string) => string[];
}

const entry = (id: number) => ({ id, title: `B${id}`, active: true, planned: false, displayDate: null, category: null });
const STORED: ArticleBlog = { changed: 'one', blogArticles: [entry(4)], shops: [], canSave: true };
const problem = (status: number, more: object) => new ApiError({ type: 'about:blank', title: '', status, ...more });

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('articles');
});

async function open(): Promise<{ state: () => TabState; put: ReturnType<typeof vi.fn>; close: () => void }> {
  const get = vi.fn((url: string) => Promise.resolve(url === '/articles/3/blog-articles' ? STORED : { data: [], meta: { total: 0 } }));
  const put = vi.fn().mockResolvedValue({ ...STORED, changed: 'two', blogArticles: [entry(4), entry(9)] });
  useSessionStore().use({ get, put } as unknown as AdminApiClient);
  let tab: unknown = null;
  const app = createApp({ render: () => h(ArticleBlogTab, { articleId: 3, ref: (instance: unknown) => { tab = instance ?? tab; } }) });
  app.config.warnHandler = () => undefined;
  app.config.errorHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(i18n).mount(element());
  const state = (): TabState => (tab as { $: { setupState: TabState } }).$.setupState;
  await vi.waitFor(() => expect(state().data).not.toBeNull());

  return { state, put, close: () => app.unmount() };
}

describe('blog articles of an article', () => {
  it('sends the assignment with its own "changed" and takes over the answer', async () => {
    const { state, put, close } = await open();
    await state().submit();
    expect(put).not.toHaveBeenCalled();
    state().ids = [4, 9];
    await state().submit();
    expect(put).toHaveBeenCalledWith('/articles/3/blog-articles', { blogArticleIds: [4, 9], changed: 'one' });
    expect([state().dirty, state().data?.changed]).toEqual([false, 'two']);
    close();
  });

  it('keeps the choice after a conflict and saves anyway only on request', async () => {
    const { state, put, close } = await open();
    put.mockRejectedValueOnce(problem(409, { code: 'changed' }));
    state().ids = [];
    await state().submit();
    expect([state().conflict, state().ids]).toEqual([true, []]);
    await state().submit(true);
    expect(put).toHaveBeenLastCalledWith('/articles/3/blog-articles', { blogArticleIds: [], changed: 'one', force: true });
    expect(state().conflict).toBe(false);
    close();
  });

  it('names a full blog article at the field', async () => {
    const { state, put, close } = await open();
    put.mockRejectedValueOnce(problem(422, { errors: [{ field: 'blogArticleIds', code: 'full' }] }));
    state().ids = [4, 9];
    await state().submit();
    expect(state().fieldError('blogArticleIds', 'blog')).toEqual(['Einer der Blogartikel hat schon 200 Artikel.']);
    state().reset();
    expect(state().ids).toEqual([4]);
    close();
  });
});
