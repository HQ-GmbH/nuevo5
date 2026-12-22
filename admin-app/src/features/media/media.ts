// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Rules of the media manager without a page: albums as a list, sizes of thumbnails, names of places, state of a run.
import { type AdminApiClient, ApiError } from '../../api/client';
import type { MediaAlbum, Usage } from '../../api/types/common';
import type { MediaRun, MediaRunState, ThumbnailSize } from '../../api/types/media';
import { listQuery } from '../../lists';

export const TRASH_ALBUM = -13;
/** Album "Unsortiert": files without an album */
export const UNSORTED_ALBUM = -10;

export interface AlbumOption {
  id: number;
  /** With the albums above it: "Artikel › Sommer" */
  title: string;
}

/** All albums as targets of a list, without the trash and without $except and its sub albums. */
export function albumOptions(albums: readonly MediaAlbum[], except: number | null = null, path: readonly string[] = []): AlbumOption[] {
  return albums.filter((album) => !album.trash && album.id !== except).flatMap((album) => [
    { id: album.id, title: [...path, album.name].join(' › ') },
    ...albumOptions(album.children, except, [...path, album.name]),
  ]);
}

export function findAlbum(albums: readonly MediaAlbum[], id: number | null): MediaAlbum | null {
  for (const album of albums) {
    const found = album.id === id ? album : findAlbum(album.children, id);
    if (found !== null) {
      return found;
    }
  }

  return null;
}

/** Albums whose name contains the text, with the albums above them; also the trash. */
export function searchAlbums(albums: readonly MediaAlbum[], text: string, path: readonly string[] = []): AlbumOption[] {
  const wanted = text.trim().toLocaleLowerCase();

  return albums.flatMap((album) => [
    ...(album.name.toLocaleLowerCase().includes(wanted) ? [{ id: album.id, title: [...path, album.name].join(' › ') }] : []),
    ...searchAlbums(album.children, text, [...path, album.name]),
  ]);
}

/** IDs of the albums above $id, from the top; opens the tree at the album of the address. */
export function albumPath(albums: readonly MediaAlbum[], id: number, path: readonly number[] = []): number[] {
  for (const album of albums) {
    if (album.id === id) {
      return [...path];
    }
    const found = albumPath(album.children, id, [...path, album.id]);
    if (found.length > 0) {
      return found;
    }
  }

  return [];
}

export interface MediaListState {
  page: number;
  limit: number;
  /** "name" or "-created" */
  sort: string;
  search: string;
  albumId: number | null;
  type: string | null;
}

export function mediaListQuery(state: MediaListState): string {
  const descending = state.sort.startsWith('-');

  return listQuery({
    page: state.page,
    itemsPerPage: state.limit,
    sortBy: [{ key: descending ? state.sort.slice(1) : state.sort, order: descending ? 'desc' : 'asc' }],
    search: state.search,
    operatorFilters: { albumId: { eq: state.albumId }, type: { eq: state.type } },
  });
}

export type MediaViewKind = 'grid' | 'table';
export const LIMITS = [24, 48, 96];
const DISPLAY_KEY = 'nuevo5.media.display';

/** View and files per page, as the user left them in this browser. */
export function storedDisplay(): { view: MediaViewKind; limit: number } {
  let stored: unknown = null;
  try {
    stored = JSON.parse(localStorage.getItem(DISPLAY_KEY) ?? 'null');
  } catch {
    // storage is forbidden or broken: the defaults
  }
  const { view, limit } = (typeof stored === 'object' && stored !== null ? stored : {}) as { view?: unknown; limit?: unknown };

  return { view: view === 'table' ? 'table' : 'grid', limit: typeof limit === 'number' && LIMITS.includes(limit) ? limit : 48 };
}

export function storeDisplay(view: MediaViewKind, limit: number): void {
  try {
    localStorage.setItem(DISPLAY_KEY, JSON.stringify({ view, limit }));
  } catch {
    // storage is full or forbidden: the choice holds until the page is left
  }
}

export function parts<T>(items: readonly T[], size: number): T[][] {
  const result: T[][] = [];
  for (let start = 0; start < items.length; start += size) {
    result.push(items.slice(start, start + size));
  }

  return result;
}

/** "200x300", "200 × 300" or "200" (square); null if it is no size. */
export function parseSize(text: string): ThumbnailSize | null {
  const match = /^\s*(\d{1,4})\s*(?:[x×*]\s*(\d{1,4}))?\s*$/i.exec(text);
  if (match === null) {
    return null;
  }
  const width = Number(match[1]);
  const height = Number(match[2] ?? match[1]);

  return width > 0 && height > 0 ? { width, height } : null;
}

export function sameSize(a: ThumbnailSize, b: ThumbnailSize): boolean {
  return a.width === b.width && a.height === b.height;
}

const CONTENT_TYPE = 'content-type-';
const OWN_TYPES = ['configurator-group', 'configurator-option'];

/** Name of a place in which a medium is used; content types have no text of their own. */
export function usageName(usage: Pick<Usage, 'type' | 'label'>, t: (key: string, values?: Record<string, unknown>) => string, te: (key: string) => boolean): string {
  if (usage.label) {
    return usage.label;
  }
  if (usage.type.startsWith(CONTENT_TYPE)) {
    return t('mediaManager.place.contentType', { name: usage.type.slice(CONTENT_TYPE.length) });
  }
  const key = OWN_TYPES.includes(usage.type) ? `mediaManager.place.${usage.type}` : `usage.type.${usage.type}`;

  return te(key) ? t(key) : usage.type;
}

/** Key of the text for the database table in which the clean-up found a use first. */
export function sourceKey(table: string | null): string {
  if (table === null) {
    return 'mediaManager.source.unknown';
  }
  const groups: Array<[RegExp, string]> = [
    [/^s_custom_/, 'contentType'],
    [/^s_core_translations$/, 'translation'],
    [/_attributes$/, 'freeText'],
    [/^s_articles?(_|$)|^s_filter/, 'article'],
    [/^s_categories/, 'category'],
    [/^s_emotion/, 'emotion'],
    [/^s_blog/, 'blog'],
    [/^s_cms/, 'shopPage'],
    [/^s_core_config_mails|^s_mail/, 'mail'],
    [/^s_core_(config|templates|plugins)|^s_plugin_config/, 'setting'],
    [/^s_core_snippets$/, 'snippet'],
    [/^s_core_documents/, 'document'],
    [/^s_(campaigns|emarketing)/, 'marketing'],
    [/^s_order/, 'order'],
  ];

  return `mediaManager.source.${groups.find(([pattern]) => pattern.test(table))?.[1] ?? 'other'}`;
}

/** What the page of the clean-up shows: work in the background, the question, or the result. */
export function runPhase(run: Pick<MediaRun, 'status'>): 'working' | 'question' | 'result' {
  if (run.status === 'checked') {
    return 'question';
  }

  return ['done', 'undone', 'cancelled'].includes(run.status) ? 'result' : 'working';
}

/** Whether the medium can be chosen: used ones only in the trash, where the user decides about each. */
export function selectable(type: MediaRun['type'], state: MediaRunState): boolean {
  return state === 'unused' || type === 'trash';
}

/** Key below mediaManager.error for an answer of the API. */
export function errorCode(error: unknown): string {
  if (!(error instanceof ApiError)) {
    return 'failed';
  }
  const { problem } = error;
  if (problem.status === 0) {
    return 'offline';
  }
  if (problem.status === 403) {
    return 'forbidden';
  }
  if (problem.status === 413) {
    return 'too_large';
  }

  return problem.errors?.[0]?.code ?? problem.code ?? (problem.status === 404 ? 'not_found' : 'failed');
}

/** ID of the run that prevents a new one (409 run_open). */
export function openRunId(error: unknown): number | null {
  const id = error instanceof ApiError && error.problem.code === 'run_open' ? (error.problem as { runId?: unknown }).runId : null;

  return typeof id === 'number' ? id : null;
}

export interface MoveOutcome {
  moved: number[];
  failed: number;
}

/**
 * Moves media in requests the API accepts. It answers "not_tried" when the time of a request ran out; these are sent
 * again as long as something was moved.
 */
export async function moveMedia(api: Pick<AdminApiClient, 'post'>, mediaIds: readonly number[], albumId: number, size: number, step: (done: number) => void = () => undefined): Promise<MoveOutcome> {
  const outcome: MoveOutcome = { moved: [], failed: 0 };
  const open = parts(mediaIds, size);
  for (let part = open.shift(); part !== undefined; part = open.shift()) {
    const answer = await api.post<{ moved: number[]; failed: Array<{ mediaId: number; code: string }> }>('/media/move', { mediaIds: part, albumId });
    const again = answer.failed.filter(({ code }) => code === 'not_tried').map(({ mediaId }) => mediaId);
    outcome.moved.push(...answer.moved);
    if (again.length > 0 && again.length < part.length) {
      open.unshift(again);
      outcome.failed += answer.failed.length - again.length;
    } else {
      outcome.failed += answer.failed.length;
    }
    step(outcome.moved.length + outcome.failed);
  }

  return outcome;
}
