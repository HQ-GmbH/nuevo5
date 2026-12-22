// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Labels of stored records (EntityField.vue): the fields of a page ask at the same time, so their requests are collected
// and sent as one per type and key.
import { type AdminApiClient, ApiError } from '../api/client';
import type { EntityItem } from '../api/types/common';
import { useSessionStore } from '../stores/session';

export type EntityKey = 'id' | 'number';

export interface ResolvedEntities {
  /** By stored value; deleted records are missing */
  items: Map<number | string, EntityItem>;
  /** The user may not see records of this type */
  forbidden: boolean;
}

/** Most values per request of the API. */
const LIMIT = 100;

interface Batch {
  values: Set<number | string>;
  result: Promise<ResolvedEntities>;
}

export class EntityResolver {
  private readonly batches = new Map<string, Batch>();

  constructor(
    private readonly api: () => Pick<AdminApiClient, 'get'>,
    private readonly wait: () => Promise<void> = () => new Promise((resolve) => setTimeout(resolve, 10)),
  ) {}

  /** Records of the values. Errors other than a missing right are thrown. */
  async resolve(type: string, key: EntityKey, values: ReadonlyArray<number | string>): Promise<ResolvedEntities> {
    if (values.length === 0) {
      return { items: new Map(), forbidden: false };
    }
    const name = `${type}|${key}`;
    let batch = this.batches.get(name);
    if (batch === undefined) {
      const collected = new Set<number | string>();
      batch = {
        values: collected,
        result: this.wait().then(() => {
          this.batches.delete(name);
          return this.load(type, key, [...collected]);
        }),
      };
      this.batches.set(name, batch);
    }
    values.forEach((value) => batch.values.add(value));

    return batch.result;
  }

  private async load(type: string, key: EntityKey, values: Array<number | string>): Promise<ResolvedEntities> {
    const items = new Map<number | string, EntityItem>();
    try {
      for (let start = 0; start < values.length; start += LIMIT) {
        const query = new URLSearchParams(values.slice(start, start + LIMIT).map((value) => ['ids[]', String(value)]));
        if (key !== 'id') {
          query.set('key', key);
        }
        const answer = await this.api().get<{ data: EntityItem[]; missing: Array<number | string> }>(`/entities/${type}?${query}`);
        answer.data.forEach((item) => items.set(item.value, item));
      }
    } catch (error) {
      if (error instanceof ApiError && error.status === 403) {
        return { items: new Map(), forbidden: true };
      }
      throw error;
    }

    return { items, forbidden: false };
  }
}

let shared: EntityResolver | null = null;

export function useEntityLabels(): EntityResolver {
  const session = useSessionStore();
  shared ??= new EntityResolver(() => session.api());

  return shared;
}

export interface EntityHits {
  data: EntityItem[];
  meta: { total: number; page: number; limit: number };
}

/** Path of the search, for EntityField and pages with their own list. */
export function entitySearchPath(type: string, search: { text: string; key: EntityKey; filter?: Readonly<Record<string, string | number | boolean>>; limit?: number }): string {
  const query = new URLSearchParams({ limit: String(search.limit ?? 25) });
  if (search.text.trim() !== '') {
    query.set('q', search.text.trim().slice(0, 100));
  }
  if (search.key !== 'id') {
    query.set('key', search.key);
  }
  for (const [name, value] of Object.entries(search.filter ?? {})) {
    query.set(`filter[${name}][eq]`, String(value));
  }

  return `/entities/${type}?${query}`;
}
