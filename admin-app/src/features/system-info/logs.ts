// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Readable names for entries of the logs, without Vue.
import type { BackendLogEntry, LogLevel, SystemLogEntry } from '../../api/types/system-info';

export const LEVELS: readonly LogLevel[] = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

export function levelColor(level: LogLevel | null): string | undefined {
  if (level === null) {
    return undefined;
  }
  const rank = LEVELS.indexOf(level);

  return rank >= LEVELS.indexOf('error') ? 'error' : level === 'warning' ? 'warning' : undefined;
}

/** Last part of a route that has a text of its own, e.g. "delete_many"; other actions are "changed". */
const ACTIONS: ReadonlyArray<[pattern: RegExp, action: string]> = [
  [/^(?:create|copy|duplicate|upload|import)$|_create$/, 'create'],
  [/^(?:delete|remove|trash|clear|revoke)$|^delete_|_delete$/, 'delete'],
  [/^(?:start|run|rebuild)$/, 'start'],
  [/^release$/, 'release'],
];

/**
 * Area ("manufacturers") and kind of change ("update") of a route like "manufacturers.logo.update". Deleting the picture
 * of an article must not read like deleting the article: then the kind is "part_delete".
 */
export function routeParts(route: string): { area: string; action: string } {
  const parts = route.split('.');
  const last = parts.at(-1) ?? '';
  const action = ACTIONS.find(([pattern]) => pattern.test(last))?.[1] ?? 'update';
  const part = (parts.length > 2 || /_(?:create|delete)$/.test(last)) && (action === 'create' || action === 'delete');

  return { area: parts[0] ?? route, action: part ? `part_${action}` : action };
}

/** Title of an entry: the area in words if the texts know it, else as stored ("System log: viewed" is system_log_viewed). */
export function areaLabel(entry: Pick<BackendLogEntry, 'route' | 'module'>, text: (key: string) => string | null): string {
  return entry.route === null ? text(entry.module.toLowerCase().replace(/[^a-z]+/g, '_')) ?? entry.module : text(routeParts(entry.route).area) ?? entry.route;
}

/**
 * Loads pages until there are $wanted new entries, the file ends or $rounds are used up: with a filter one answer may
 * hold nothing although there is more.
 */
export async function collectEntries(
  load: (position: number | null) => Promise<{ entries: SystemLogEntry[]; next: number | null }>,
  start: number | null,
  wanted: number,
  rounds: number,
): Promise<{ entries: SystemLogEntry[]; next: number | null }> {
  const entries: SystemLogEntry[] = [];
  let next = start;
  for (let round = 0; round < rounds; round += 1) {
    const page = await load(next);
    entries.push(...page.entries);
    next = page.next;
    if (next === null || entries.length >= wanted) {
      break;
    }
  }

  return { entries, next };
}
