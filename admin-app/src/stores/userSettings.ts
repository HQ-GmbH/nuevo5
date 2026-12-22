// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Settings of the signed-in user on the server (GET/PUT /v1/user-settings/{name}, docs/backend/user-settings.md). Every
// name is loaded once per session and shared by all components. Values that older versions kept in the browser are taken
// over once.
import { type Ref, shallowReactive, toRef } from 'vue';
import { type AdminApiClient, ApiError } from '../api/client';
import { useSessionStore } from './session';

interface Answer {
  value: Record<string, unknown>;
  /** false: nothing (valid) is stored yet, $value is the default */
  stored: boolean;
}

export type Change<T> = Partial<T> | ((current: T) => Partial<T>);

export interface UserSettings<T> {
  value: Readonly<Ref<T>>;
  /** The value of the server is there */
  loaded: Readonly<Ref<boolean>>;
  load: () => Promise<void>;
  /** Changes the value at once and stores it shortly afterwards */
  update: (change: Change<T>) => void;
  /** For pages with a button to save: stores the change at once and applies it then; rejects if the server does not take it */
  saveNow: (change: Change<T>) => Promise<void>;
}

interface State {
  value: Record<string, unknown>;
  loaded: boolean;
}

interface Entry {
  state: State;
  defaults: object;
  loading: Promise<void> | null;
  /** Changes that are not on the server yet */
  pending: Array<Change<Record<string, unknown>>>;
  timer: ReturnType<typeof setTimeout> | undefined;
  /** Ends with the last request sent */
  saving: Promise<void>;
}

const SAVE_MS = 400;
const entries = new Map<string, Entry>();
let entriesFor: number | null = null;

function apply(value: Record<string, unknown>, changes: ReadonlyArray<Change<Record<string, unknown>>>): Record<string, unknown> {
  return changes.reduce<Record<string, unknown>>((result, change) => ({ ...result, ...(typeof change === 'function' ? change(result) : change) }), value);
}

function path(name: string): string {
  return `/user-settings/${encodeURIComponent(name)}`;
}

/**
 * Settings $name with the defaults of the server as $defaults (they apply until the answer is there and if it fails).
 * Can be called in setup() and elsewhere.
 */
export function useUserSettings<T extends object>(name: string, defaults: T): UserSettings<T> {
  const session = useSessionStore();
  const user = session.session?.user.id ?? null;
  // another user may sign in without reloading the page
  if (entriesFor !== user) {
    for (const entry of entries.values()) {
      clearTimeout(entry.timer);
      entry.pending.length = 0;
    }
    entries.clear();
    entriesFor = user;
  }
  let entry = entries.get(name);
  if (entry === undefined) {
    entry = { state: shallowReactive({ value: { ...defaults } as Record<string, unknown>, loaded: false }), defaults, loading: null, pending: [], timer: undefined, saving: Promise.resolve() };
    entries.set(name, entry);
  }
  const own = entry;

  function load(): Promise<void> {
    own.loading ??= read(session.api(), name).then((value) => {
      own.state.value = apply({ ...defaults, ...value }, own.pending);
      own.state.loaded = true;
    }, () => {
      // not reachable: the defaults hold, the next page tries again
      own.loading = null;
    });

    return own.loading;
  }

  function update(change: Change<T>): void {
    const next = change as Change<Record<string, unknown>>;
    own.state.value = apply(own.state.value, [next]);
    own.pending.push(next);
    clearTimeout(own.timer);
    own.timer = setTimeout(() => void save(session.api(), name, own, defaults), SAVE_MS);
  }

  function saveNow(change: Change<T>): Promise<void> {
    const next = change as Change<Record<string, unknown>>;
    const saving = own.saving.then(async () => {
      const { value } = await session.api().get<Answer>(path(name));
      await session.api().put<Answer>(path(name), { value: apply({ ...defaults, ...value }, [next]) });
      own.state.value = apply(own.state.value, [next]);
    });
    // a failure is told to the caller and must not stop later changes
    own.saving = saving.catch(() => undefined);

    return saving;
  }

  return { value: toRef(own.state, 'value') as unknown as Ref<T>, loaded: toRef(own.state, 'loaded'), load, update, saveNow };
}

/** Stores the changes, one request after the other: a later one must not overwrite an earlier one with an old value. */
function save(api: AdminApiClient, name: string, entry: Entry, defaults: object): Promise<void> {
  clearTimeout(entry.timer);
  entry.saving = entry.saving.then(() => send(api, name, entry, defaults));

  return entry.saving;
}

/**
 * Applies the changes to what is stored now and not to what this page has loaded: another tab may have changed another
 * list in the meantime. Without connection they are sent with the next change; what the server refuses holds until the
 * page is closed.
 */
async function send(api: AdminApiClient, name: string, entry: Entry, defaults: object): Promise<void> {
  const changes = [...entry.pending];
  if (changes.length === 0) {
    return;
  }
  try {
    const { value } = await api.get<Answer>(path(name));
    await api.put<Answer>(path(name), { value: apply({ ...defaults, ...value }, changes) });
  } catch (error) {
    if (!(error instanceof ApiError) || error.status < 400 || error.status >= 500 || error.status === 401) {
      return;
    }
  }
  entry.pending.splice(0, changes.length);
}

/** Stores what is still waiting, before signing out. */
export async function flushUserSettings(): Promise<void> {
  const api = useSessionStore().api();
  await Promise.all([...entries].filter(([, entry]) => entry.pending.length > 0).map(([name, entry]) => save(api, name, entry, entry.defaults)));
}

/** The page is being left: there is no time to ask for the stored value first. */
export function leaveUserSettings(): void {
  const api = useSessionStore().api();
  for (const [name, entry] of entries) {
    // without the value of the server the rest of it would be lost
    if (entry.pending.length > 0 && entry.state.loaded) {
      api.putOnLeave(path(name), { value: entry.state.value });
    }
  }
}

async function read(api: AdminApiClient, name: string): Promise<Record<string, unknown>> {
  const answer = await api.get<Answer>(path(name));
  const old = readLegacy(name);
  if (old === null) {
    return answer.value;
  }
  if (answer.stored) {
    old.remove();
    return answer.value;
  }
  const value = { ...answer.value, ...old.value };
  try {
    await api.put<Answer>(path(name), { value });
    old.remove();
  } catch {
    // stays in the browser, the next visit tries again
  }

  return value;
}

// Values of older versions in the browser

const COLUMN = /^[\w.-]{1,100}$/;

function parse(text: string | null): unknown {
  try {
    return JSON.parse(text ?? 'null');
  } catch {
    return null;
  }
}

function columnNames(value: unknown, max: number): string[] {
  return Array.isArray(value) ? [...new Set(value.filter((item): item is string => typeof item === 'string' && COLUMN.test(item)))].slice(0, max) : [];
}

/** Key of a list in "nuevo5.lists" and "nuevo5.views": its resource with ids replaced. */
export function listKey(resource: string): string {
  return resource.replace(/\/\d+(?=\/|$)/g, '/0');
}

type LegacyReader = (storage: Storage) => { keys: string[]; value: Record<string, unknown> };

const LEGACY: Readonly<Record<string, LegacyReader>> = {
  'nuevo5.lists': (storage) => {
    const hidden: Record<string, string[]> = {};
    const keys = Array.from({ length: storage.length }, (_, index) => storage.key(index) ?? '').filter((key) => /^nuevo5\.list\.\/.+\.hidden$/.test(key));
    for (const key of keys) {
      const list = listKey(key.slice('nuevo5.list.'.length, -'.hidden'.length));
      const columns = columnNames(parse(storage.getItem(key)), 100);
      if (columns.length > 0 && /^(?:\/[A-Za-z0-9_-]{1,60}){1,6}$/.test(list)) {
        hidden[list] = columns;
      }
    }
    return { keys, value: { hidden } };
  },
  'nuevo5.articles': (storage) => ({
    keys: ['nuevo5.articles.columns', 'nuevo5.articles.attributeColumns'],
    value: {
      columns: columnNames(parse(storage.getItem('nuevo5.articles.columns')), 50),
      attributeColumns: columnNames(parse(storage.getItem('nuevo5.articles.attributeColumns')), 30),
    },
  }),
  'nuevo5.snippets': (storage) => {
    const set = storage.getItem('nuevo5.snippets.set') ?? '';
    return {
      keys: ['nuevo5.snippets.set', 'nuevo5.snippets.technical'],
      value: { set: /^\d{1,10}-\d{1,10}$/.test(set) ? set : '', technical: storage.getItem('nuevo5.snippets.technical') === '1' },
    };
  },
  'nuevo5.media': (storage) => {
    const old = (parse(storage.getItem('nuevo5.media.display')) ?? {}) as { view?: unknown; limit?: unknown };
    return {
      keys: ['nuevo5.media.display'],
      value: { view: old.view === 'table' ? 'table' : 'grid', limit: [24, 48, 96].includes(old.limit as number) ? old.limit : 48 },
    };
  },
};

/** Value of an older version in this browser, null if there is none. */
function readLegacy(name: string): { value: Record<string, unknown>; remove: () => void } | null {
  try {
    const reader = Object.hasOwn(LEGACY, name) ? LEGACY[name] : undefined;
    if (reader === undefined) {
      return null;
    }
    const { keys, value } = reader(localStorage);
    const present = keys.filter((key) => localStorage.getItem(key) !== null);

    return present.length > 0 ? { value, remove: () => present.forEach((key) => localStorage.removeItem(key)) } : null;
  } catch {
    return null;
  }
}
