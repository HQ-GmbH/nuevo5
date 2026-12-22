// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { AdminApiClient } from '../src/api/client';
import { ApiError } from '../src/api/client';
import type { MediaAlbum } from '../src/api/types/common';
import { albumOptions, albumPath, errorCode, findAlbum, mediaListQuery, moveMedia, openRunId, parseSize, parts, runPhase, searchAlbums, selectable, sourceKey, storedDisplay, storeDisplay, usageName } from '../src/features/media/media';
import texts from '../src/features/media/i18n';

const album = (id: number, name: string, children: MediaAlbum[] = []): MediaAlbum => ({ id, name, parentId: null, position: 0, icon: null, mediaCount: 0, trash: id === -13, children });
const albums = [album(-1, 'Artikel', [album(20, 'Sommer', [album(21, 'Strand')])]), album(-13, 'Papierkorb')];

describe('albums', () => {
  it('lists targets with their path, without the trash and without the album itself', () => {
    expect(albumOptions(albums)).toEqual([{ id: -1, title: 'Artikel' }, { id: 20, title: 'Artikel › Sommer' }, { id: 21, title: 'Artikel › Sommer › Strand' }]);
    expect(albumOptions(albums, 20)).toEqual([{ id: -1, title: 'Artikel' }]);
  });

  it('finds an album and the way to it', () => {
    expect(findAlbum(albums, 21)?.name).toBe('Strand');
    expect(findAlbum(albums, null)).toBeNull();
    expect(albumPath(albums, 21)).toEqual([-1, 20]);
    expect(albumPath(albums, -1)).toEqual([]);
    expect(albumPath(albums, 99)).toEqual([]);
  });

  it('searches in all levels and in the middle of a name', () => {
    expect(searchAlbums(albums, ' RAN ')).toEqual([{ id: 21, title: 'Artikel › Sommer › Strand' }]);
    expect(searchAlbums(albums, 'papier')).toEqual([{ id: -13, title: 'Papierkorb' }]);
    expect(searchAlbums(albums, 'x')).toEqual([]);
  });
});

describe('view of the list', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('is kept in the browser and falls back to the defaults', () => {
    const store = new Map<string, string>();
    vi.stubGlobal('localStorage', { getItem: (key: string) => store.get(key) ?? null, setItem: (key: string, value: string) => store.set(key, value) });
    expect(storedDisplay()).toEqual({ view: 'grid', limit: 48 });
    storeDisplay('table', 96);
    expect(storedDisplay()).toEqual({ view: 'table', limit: 96 });
    for (const broken of ['{', '5', '{"view":"x","limit":7}']) {
      store.set('nuevo5.media.display', broken);
      expect(storedDisplay(), broken).toEqual({ view: 'grid', limit: 48 });
    }
  });

  it('works without storage', () => {
    vi.stubGlobal('localStorage', undefined);
    storeDisplay('table', 96);
    expect(storedDisplay()).toEqual({ view: 'grid', limit: 48 });
  });
});

describe('requests', () => {
  it('builds the list with order, album and kind', () => {
    const query = new URLSearchParams(mediaListQuery({ page: 2, limit: 48, sort: '-created', search: ' rot ', albumId: -13, type: 'IMAGE' }));
    expect(Object.fromEntries(query)).toEqual({ limit: '48', page: '2', sort: '-created', q: 'rot', 'filter[albumId][eq]': '-13', 'filter[type][eq]': 'IMAGE' });
    expect(new URLSearchParams(mediaListQuery({ page: 1, limit: 48, sort: 'name', search: '', albumId: null, type: null })).has('filter[albumId][eq]')).toBe(false);
  });

  it('sends media again that were not tried, and ends when nothing moves any more', async () => {
    const post = vi.fn()
      .mockResolvedValueOnce({ moved: [1], failed: [{ mediaId: 2, code: 'not_tried' }] })
      .mockResolvedValueOnce({ moved: [], failed: [{ mediaId: 2, code: 'not_tried' }] })
      .mockResolvedValueOnce({ moved: [], failed: [{ mediaId: 3, code: 'not_found' }] });
    expect(await moveMedia({ post } as unknown as Pick<AdminApiClient, 'post'>, [1, 2, 3], 5, 2)).toEqual({ moved: [1], failed: 2 });
    expect(post.mock.calls.map(([, body]) => (body as { mediaIds: number[] }).mediaIds)).toEqual([[1, 2], [2], [3]]);
  });

  it('cuts lists into parts', () => {
    expect(parts([1, 2, 3], 2)).toEqual([[1, 2], [3]]);
    expect(parts([], 2)).toEqual([]);
  });
});

describe('thumbnail sizes', () => {
  it('reads what users type', () => {
    expect(parseSize('200x300')).toEqual({ width: 200, height: 300 });
    expect(parseSize(' 200 × 300 ')).toEqual({ width: 200, height: 300 });
    expect(parseSize('600')).toEqual({ width: 600, height: 600 });
    for (const text of ['', '0x5', '10000', 'a', '5x', '-5x5']) {
      expect(parseSize(text), text).toBeNull();
    }
  });
});

describe('clean-up', () => {
  it('knows what the page has to show', () => {
    expect(runPhase({ status: 'searching' })).toBe('working');
    expect(runPhase({ status: 'checked' })).toBe('question');
    expect(runPhase({ status: 'undone' })).toBe('result');
  });

  it('never offers used or unsure media in the clean-up', () => {
    expect(selectable('cleanup', 'unused')).toBe(true);
    for (const state of ['used', 'unsure', 'recent'] as const) {
      expect(selectable('cleanup', state)).toBe(false);
    }
    expect(selectable('trash', 'used')).toBe(true);
  });

  it('names the place of a use without the table, except for unknown ones', () => {
    expect(sourceKey('s_custom_recipes')).toBe('mediaManager.source.contentType');
    expect(sourceKey('s_articles_attributes')).toBe('mediaManager.source.freeText');
    expect(sourceKey('s_article_configurator_options')).toBe('mediaManager.source.article');
    expect(sourceKey('s_plugin_something')).toBe('mediaManager.source.other');
    const names = texts.de.mediaManager.source as Record<string, string>;
    for (const table of [null, 's_blog', 's_cms_static', 's_core_config_mails', 's_core_config_values', 's_core_snippets', 's_core_documents_box', 's_emarketing_banners', 's_order_basket', 's_emotion_element_value', 's_categories', 's_core_translations']) {
      expect(names[sourceKey(table).split('.').pop()!], String(table)).toBeTruthy();
    }
  });

  it('names places of content types and falls back to the shared names', () => {
    const t = (key: string, values?: Record<string, unknown>): string => (values ? `${key}:${JSON.stringify(values)}` : key);
    expect(usageName({ type: 'content-type-recipes' }, t, () => true)).toBe('mediaManager.place.contentType:{"name":"recipes"}');
    expect(usageName({ type: 'configurator-group' }, t, () => true)).toBe('mediaManager.place.configurator-group');
    expect(usageName({ type: 'article' }, t, () => true)).toBe('usage.type.article');
    expect(usageName({ type: 'x' }, t, () => false)).toBe('x');
    expect(usageName({ type: 'x', label: 'Rezepte' }, t, () => true)).toBe('Rezepte');
  });
});

describe('errors', () => {
  const error = (problem: object): ApiError => new ApiError({ type: 'about:blank', title: 'x', status: 409, ...problem });

  it('finds the code to explain', () => {
    expect(errorCode(error({ status: 403 }))).toBe('forbidden');
    expect(errorCode(error({ status: 422, errors: [{ field: 'file', code: 'active_content' }] }))).toBe('active_content');
    expect(errorCode(error({ code: 'has_children' }))).toBe('has_children');
    expect(errorCode(error({ status: 404 }))).toBe('not_found');
    expect(errorCode(new Error('x'))).toBe('failed');
  });

  it('finds the run that is in the way', () => {
    expect(openRunId(error({ code: 'run_open', runId: 7 }))).toBe(7);
    expect(openRunId(error({ code: 'closed', runId: 7 }))).toBeNull();
  });
});
