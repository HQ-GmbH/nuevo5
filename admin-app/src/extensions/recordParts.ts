// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Between a page of a record and the parts of plugins on it: what the page tells them, their unsaved input, and loading
// the record again after one of them has saved.
import { type Ref, shallowReactive, watch } from 'vue';
import type { RecordKind } from '../../../plugin-sdk/admin/index';
import { reportDirtyPart } from '../composables/useDirtyParts';
import { useSessionStore } from '../stores/session';

/** Properties of ExtensionTabs.vue and ExtensionCards.vue. */
export interface RecordOfPage {
  kind: RecordKind;
  /** null: a new record or none, there is nothing of plugins */
  recordId: number | null;
  /** Time of change as the page knows it */
  changed: string | null;
  readonly: boolean;
}

/** To be called in setup(): which parts have unsaved input, by their key. The page asks before it is lost (useDirtyParts.ts). */
export function useDirtyExtensions(recordId: () => number | null): { isDirty: (key: string) => boolean; setDirty: (key: string, value: boolean) => void } {
  const dirty = shallowReactive(new Set<string>());
  reportDirtyPart(() => dirty.size > 0);
  // the parts of another record are new
  watch(recordId, () => dirty.clear(), { flush: 'sync' });

  return {
    isDirty: (key) => dirty.has(key),
    setDirty: (key, value) => {
      if (value) {
        dirty.add(key);
      } else {
        dirty.delete(key);
      }
    },
  };
}

interface Page<T> {
  record: Readonly<Ref<T | null>>;
  /** Address of the record, e.g. (id) => `/customers/${id}` */
  path: (id: number) => string;
  /** The page itself has unsaved input, without the parts that save on their own */
  dirty: () => boolean;
  /** The page is saving: the answer brings the present state */
  saving: () => boolean;
  /** Shows the record as if it had just been loaded */
  show: (fresh: T) => void;
  /** Takes over only the time of change */
  setChanged: (changed: string | null) => void;
}

/**
 * To be called in setup(). The function it returns loads the record again after a plugin has changed something. Unsaved
 * input of the page stays; then only the time of change follows, otherwise the next saving would report a conflict.
 */
export function useRecordRefresh<T extends { id: number; changed: string | null }>(page: Page<T>): () => Promise<void> {
  const session = useSessionStore();
  let turn = 0;

  return async () => {
    turn += 1;
    const current = turn;
    let before = page.record.value;
    while (before !== null) {
      const { id, changed } = before;
      let fresh: T;
      try {
        fresh = await session.api().get<T>(page.path(id));
      } catch {
        // the page keeps its data; saving reports a conflict
        return;
      }
      const now = page.record.value;
      if (current !== turn || now?.id !== id || page.saving()) {
        return;
      }
      if (now.changed === changed) {
        if (page.dirty()) {
          page.setChanged(fresh.changed);
        } else {
          page.show(fresh);
        }
        return;
      }
      // something else on the page was saved in the meantime, the answer may be older
      before = now;
    }
  };
}
