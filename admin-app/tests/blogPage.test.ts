// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Page of a blog article: what it sends. No browser and no template, see shopFormPage.test.ts.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, nextTick, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, type Router, RouterView } from 'vue-router';
import type { AdminApiClient } from '../src/api/client';
import type { BlogArticle, BlogFormOptions } from '../src/api/types/blog';
import type { BlogEdit } from '../src/features/blog/blog';
import module from '../src/features/blog/module';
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

interface PageState {
  data: BlogArticle | null;
  edit: BlogEdit;
  dirty: boolean;
  loading: boolean;
  tagText: string;
  typeTag: (text: string) => void;
  commentsChanged: () => Promise<void>;
  submit: () => Promise<void>;
}

const ARTICLE: BlogArticle = {
  id: 7, title: 'Holz', active: true, planned: false, displayDate: '2026-12-01 08:30:00', categoryId: 5, category: 'Magazin', categoryActive: true, authorId: null, author: null, views: 0, pendingComments: 1, comments: 1,
  shopIds: [], shortDescription: 'Kurz', description: '', template: '', metaTitle: '', metaKeywords: '', metaDescription: '', tags: ['Holz'], mediaIds: [11, 12], previewMediaId: 11, media: [], articleIds: [],
  attributes: {}, addresses: [], changed: 'one',
};
const category = (id: number, blog: boolean) => ({ id, parentId: 1, name: `C${id}`, path: `C${id}`, active: true, blog });
const OPTIONS: BlogFormOptions = { categories: [category(3, false), category(5, true), category(6, true)], authors: [], templates: [{ id: '', name: 'Standard' }], metaDescriptionLength: 150 };

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('blog');
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
});
afterEach(() => vi.unstubAllGlobals());

async function open(path: string, answer: BlogArticle = ARTICLE): Promise<{ state: () => PageState; put: ReturnType<typeof vi.fn>; post: ReturnType<typeof vi.fn>; router: Router; close: () => void }> {
  const get = vi.fn((url: string) => Promise.resolve(url === '/blog/form-options' ? OPTIONS : url.startsWith('/blog/articles/') ? answer : { data: [], fields: [] }));
  const put = vi.fn().mockResolvedValue({ ...answer, changed: 'saved' });
  const post = vi.fn().mockResolvedValue({ ...answer, id: 8 });
  useSessionStore().use({ get, put, post } as unknown as AdminApiClient);
  const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
  await router.push(path);
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.config.errorHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());
  const state = (): PageState => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: PageState }).setupState;
  await vi.waitFor(() => expect(state().loading).toBe(false));

  return { state, put, post, router, close: () => app.unmount() };
}

describe('page of a blog article', () => {
  it('takes the next picture as preview when the marked one goes', async () => {
    const { state, put, close } = await open('/blog/7');
    expect(state().dirty).toBe(false);
    state().edit.mediaIds = [12];
    await nextTick();
    await state().submit();
    expect(put).toHaveBeenCalledWith('/blog/articles/7', { mediaIds: [12], previewMediaId: 12, changed: 'one' });
    close();
  });

  it('counts a tag that is still being typed', async () => {
    const { state, put, close } = await open('/blog/7');
    state().typeTag('Küche, Ba');
    expect([state().edit.tags, state().tagText]).toEqual([['Holz', 'Küche'], 'Ba']);
    state().typeTag('Bad');
    await state().submit();
    expect(put).toHaveBeenCalledWith('/blog/articles/7', { tags: ['Holz', 'Küche', 'Bad'], changed: 'one' });
    close();
  });

  it('keeps typed text when a comment is approved', async () => {
    const { state, close } = await open('/blog/7');
    state().edit.title = 'Neu';
    await state().commentsChanged();
    expect(state().edit.title).toBe('Neu');
    close();
  });

  it('starts a new article in the category of the list, but only in a blog category', async () => {
    const first = await open('/blog/new?category=6');
    expect(first.state().edit).toMatchObject({ categoryId: 6, active: false });
    first.state().edit.title = 'Neu';
    await first.state().submit();
    expect(first.post).toHaveBeenCalledWith('/blog/articles', expect.objectContaining({ title: 'Neu', categoryId: 6 }));
    await vi.waitFor(() => expect(first.router.currentRoute.value.fullPath).toBe('/blog/8'));
    first.close();
    const second = await open('/blog/new?category=3');
    expect(second.state().edit.categoryId).toBeNull();
    second.close();
  });
});
