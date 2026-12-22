// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Groups, privileges and results of the maintenance runs, without the interface.
import type { Problem } from '../../api/client';
import type { MaintenanceKind, MaintenanceRun, PageKind } from '../../api/types/maintenance-runs';
import { CLEAR_RIGHTS } from '../../clearCaches';
import { problemKey } from '../../composables/useSave';

export type CardKind = MaintenanceKind | 'search';

/** Cards of the page, sorted by what they are good for */
export const GROUPS: ReadonlyArray<{ name: string; kinds: readonly CardKind[] }> = [
  { name: 'engines', kinds: ['seo', 'sitemap'] },
  { name: 'finding', kinds: ['search', 'topseller', 'similar-shown', 'also-bought'] },
  { name: 'speed', kinds: ['http-warmup', 'theme-warmup'] },
  { name: 'repair', kinds: ['categories', 'image-files'] },
];

/** Kinds that work on all shops or on one */
export const PER_SHOP: readonly CardKind[] = ['seo', 'sitemap', 'http-warmup', 'theme-warmup'];

/** Kinds of pages of the core; plugins can add others */
export const PAGE_KINDS = ['category', 'emotion', 'blog', 'manufacturer', 'static', 'product', 'variantswitch', 'productwithnumber', 'productwithcategory', 'form'] as const;

/** Parts of the runs with a text of their own; those of the warm-up also have the names of the kinds of pages */
export const STAGES = ['cleanup', 'article', 'category', 'blog', 'emotion', 'static', 'content', 'supplier', 'contentType', 'plugins', 'shop', 'check', 'clear', 'theme', 'refresh', 'orphans', 'index', 'images'] as const;

/** Pages called at the same time */
export const SPEEDS = [1, 2, 5, 10] as const;

/** One of these is enough, as on the server (MaintenanceKind::rights()). */
export function startRights(kind: CardKind): ReadonlyArray<readonly [string, string]> {
  switch (kind) {
    case 'http-warmup':
      return [['performance', 'update'], ['performance', 'clear']];
    case 'theme-warmup':
      return [['performance', 'update'], ...CLEAR_RIGHTS];
    default:
      return [['performance', 'update']];
  }
}

export function pageCount(kinds: readonly PageKind[], selected: readonly string[]): number {
  return kinds.filter((entry) => selected.includes(entry.kind)).reduce((sum, entry) => sum + entry.count, 0);
}

/** How the latest finished run ended; null: none or not finished. */
export function outcome(run: MaintenanceRun | null): { type: 'success' | 'warning' | 'info'; key: string } | null {
  if (run === null || run.status === 'open') {
    return null;
  }
  if (run.status === 'cancelled') {
    return { type: 'info', key: 'maintenance.result.cancelled' };
  }
  if (run.failed > 0) {
    return { type: 'warning', key: run.kind === 'theme-warmup' ? 'maintenance.result.themesFailed' : 'maintenance.result.pagesFailed' };
  }
  return { type: 'success', key: run.kind === 'categories' && run.removed > 0 ? 'maintenance.result.removed' : 'maintenance.result.done' };
}

/** Text for a refused start, pause or cancellation. */
export function refusalKey(problem: Problem): string {
  if (problem.status === 409 && (problem.code === 'running' || problem.code === 'changed' || problem.code === 'busy' || problem.code === 'closed')) {
    return `maintenance.refused.${problem.code}`;
  }
  return problem.status === 403 ? 'maintenance.refused.forbidden' : problemKey(problem);
}
