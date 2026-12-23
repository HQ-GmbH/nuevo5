// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Card "Images" of the article page: files that are missing on the server. No browser and no template, see shopFormPage.test.ts.
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import type { AdminApiClient } from '../src/api/client';
import type { ArticleImages, ImageEdit } from '../src/features/articles/articleImages';
import ArticleImagesTab from '../src/features/articles/components/ArticleImagesTab.vue';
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
  images: ImageEdit[];
  previewOf: (image: Pick<ImageEdit, 'previewPath' | 'path'>) => string | null;
  previewFailed: (image: Pick<ImageEdit, 'previewPath' | 'path'>) => void;
}

const image = (id: number): ArticleImages['images'][number] => ({
  id, mediaId: id + 100, main: id === 1, position: id, description: '', name: `bild${id}`, extension: 'jpg', width: 800, height: 600,
  url: null, previewPath: `media/image/bild${id}_140x140.jpg`, path: `media/image/bild${id}.jpg`, mappings: [], variantImages: 0,
});
const STORED: ArticleImages = {
  articleId: 3, changed: 'one', images: [image(1), image(2)], imageWarnings: [], configurator: false, configuratorGroups: [], canSave: true, canSelectMedia: true, canUpload: true,
};

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('articles');
});

it('shows the original without a thumbnail and a text without both', async () => {
  useSessionStore().use({ get: vi.fn().mockResolvedValue(STORED) } as unknown as AdminApiClient);
  let tab: unknown = null;
  const app = createApp({ render: () => h(ArticleImagesTab, { articleId: 3, changed: 'one', ref: (instance: unknown) => { tab = instance ?? tab; } }) });
  app.config.warnHandler = () => undefined;
  app.config.errorHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.provide('config', { baseUrl: '' });
  app.use(i18n).mount(element());
  const state = (tab as { $: { setupState: TabState } }).$.setupState;
  await vi.waitFor(() => expect(state.images).toHaveLength(2));

  const [first, second] = state.images as [ImageEdit, ImageEdit];
  expect(state.previewOf(first)).toBe('/media/image/bild1_140x140.jpg');
  state.previewFailed(first);
  expect(state.previewOf(first)).toBe('/media/image/bild1.jpg');
  state.previewFailed(first);
  expect(state.previewOf(first)).toBeNull();
  expect(state.previewOf(second)).toBe('/media/image/bild2_140x140.jpg');
  app.unmount();
});
