// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Files of the media manager: addresses the page may show, and requests of the media components.
import type { AdminApiClient } from './api/client';
import type { MediaAccept, Medium } from './api/types/common';
import { listQuery } from './lists';

/**
 * Address of a file below media/ on the own origin, so it also works when the shop runs on another host (the
 * Content-Security-Policy allows only img-src 'self'). Null for anything but a plain relative path.
 */
export function mediaSrc(baseUrl: string, path: string | null): string | null {
  if (path === null || !path.startsWith('media/')) {
    return null;
  }
  const segments = path.split('/');
  if (segments.some((segment) => segment === '' || segment === '.' || segment === '..' || segment.includes('\\'))) {
    return null;
  }
  return `${baseUrl}/${segments.map(encodeURIComponent).join('/')}`;
}

/**
 * Address of a picture the API names either by its path below media/ or by a complete address (embedded data, files on
 * another host). A path is relative to the shop, not to the page of the backend.
 */
export function imageSrc(baseUrl: string, source: string | null): string | null {
  return source !== null && /^(?:data:image\/|https?:\/\/)/i.test(source) ? source : mediaSrc(baseUrl, source);
}

/** Small picture of a file, or the picture itself; null if there is nothing to show (then the component shows an icon). */
export function previewSrc(baseUrl: string, medium: Pick<Medium, 'type' | 'path' | 'previewPath'>): string | null {
  return mediaSrc(baseUrl, medium.previewPath) ?? (medium.type === 'IMAGE' ? mediaSrc(baseUrl, medium.path) : null);
}

export interface MediaSearch {
  page: number;
  limit: number;
  search: string;
  albumId: number | null;
  accept: MediaAccept;
}

/** Path of GET /media with the choice of the picker; without an album the API leaves out the trash. */
export function mediaPath(search: MediaSearch): string {
  const query = listQuery({
    page: search.page,
    itemsPerPage: search.limit,
    sortBy: [],
    search: search.search,
    operatorFilters: {
      albumId: { eq: search.albumId },
      type: { eq: search.accept === 'any' ? null : search.accept.toUpperCase() },
    },
  });

  return `/media?${query}`;
}

/** Value a field stores for a file, null if the file has no stored path. */
export function mediumValue(medium: Medium, store: 'id' | 'path'): number | string | null {
  return store === 'id' ? medium.mediaId : medium.file;
}

/** Most values per request of GET /media/resolve. */
const RESOLVE_LIMIT = { id: 100, path: 20 } as const;

/** Files of stored values, by value; values without a file (deleted, external address) are missing in the map. */
export async function resolveMedia(api: Pick<AdminApiClient, 'get'>, values: ReadonlyArray<number | string>, store: 'id' | 'path'): Promise<Map<number | string, Medium>> {
  const found = new Map<number | string, Medium>();
  // the API refuses longer paths; such a value stays in the field as "not found"
  const wanted = [...new Set(values)].filter((value) => (store === 'id' ? typeof value === 'number' : typeof value === 'string' && value !== '' && value.length <= 500));
  for (let start = 0; start < wanted.length; start += RESOLVE_LIMIT[store]) {
    const part = wanted.slice(start, start + RESOLVE_LIMIT[store]);
    const query = new URLSearchParams(part.map((value) => [store === 'id' ? 'ids[]' : 'paths[]', String(value)]));
    const answer = await api.get<{ data: Array<{ key: number | string; media: Medium }>; missing: Array<number | string> }>(`/media/resolve?${query}`);
    for (const { key, media } of answer.data) {
      const value = part.find((item) => String(item) === String(key));
      if (value !== undefined) {
        found.set(value, media);
      }
    }
  }

  return found;
}

/** Whether a typed address can be stored: only http(s), no other scheme. */
export function isExternalAddress(value: string): boolean {
  if (/[\s<>"']/.test(value) || !/^https?:\/\//i.test(value)) {
    return false;
  }
  try {
    return new URL(value).hostname !== '';
  } catch {
    return false;
  }
}

/** Adds chosen files behind the present ones, each once, at most $max. */
export function addValues<T>(current: readonly T[], added: readonly T[], max: number): T[] {
  return [...new Set([...current, ...added])].slice(0, Math.max(max, current.length));
}
