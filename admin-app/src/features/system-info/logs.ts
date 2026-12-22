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

/** Last part of a route that has a text of its own; other actions are "changed". */
const ACTIONS: Readonly<Record<string, string>> = {
  create: 'create', copy: 'create', duplicate: 'create', upload: 'create', import: 'create',
  delete: 'delete', remove: 'delete', bulk_delete: 'delete', clear: 'delete',
  start: 'start', run: 'start', release: 'release',
};

/** Area ("manufacturers") and kind of change ("update") of a route like "manufacturers.logo.update". */
export function routeParts(route: string): { area: string; action: string } {
  const parts = route.split('.');

  return { area: parts[0] ?? route, action: ACTIONS[parts.at(-1) ?? ''] ?? 'update' };
}

/** Title of a list of entries: the area in words if the texts know it, else as stored. */
export function areaLabel(entry: Pick<BackendLogEntry, 'route' | 'module'>, text: (key: string) => string | null): string {
  return entry.route === null ? entry.module : text(routeParts(entry.route).area) ?? entry.route;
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
