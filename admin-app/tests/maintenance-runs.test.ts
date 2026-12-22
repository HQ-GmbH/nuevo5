// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { MaintenanceKind, MaintenanceRun } from '../src/api/types/maintenance-runs';
import texts from '../src/features/maintenance-runs/i18n';
import { GROUPS, outcome, PAGE_KINDS, pageCount, PER_SHOP, refusalKey, SPEEDS, STAGES, startRights } from '../src/features/maintenance-runs/maintenance';
import module from '../src/features/caches/module';
import backgroundRuns from '../src/i18n/backgroundRuns';

const run = (changes: Partial<MaintenanceRun> = {}): MaintenanceRun => ({
  id: 1, kind: 'seo', shopId: null, status: 'done', background: false, backgroundError: null, done: 1, total: 1, stage: null, failed: 0, removed: 0, failedShopIds: [], createdAt: '2026-12-22 10:00:00', finishedAt: '2026-12-22 10:01:00', ...changes,
});
const kinds = GROUPS.flatMap((group) => group.kinds);

describe('maintenance runs', () => {
  it('shows every kind once, with its texts', () => {
    expect(new Set(kinds).size).toBe(kinds.length);
    expect(Object.keys(texts.de.maintenance.kind).sort()).toEqual([...kinds].sort());
    for (const group of GROUPS) {
      expect(texts.de.maintenance.group).toHaveProperty(group.name);
      expect(texts.de.maintenance.group).toHaveProperty(`${group.name}Text`);
    }
    // The warm-up asks its own question with the number of pages
    const withoutQuestion = Object.entries(texts.de.maintenance.kind).filter(([, text]) => !('confirm' in text)).map(([kind]) => kind);
    expect(withoutQuestion).toEqual(['http-warmup']);
  });

  it('names stages, kinds of pages and speeds', () => {
    expect(Object.keys(texts.de.maintenance.stage).sort()).toEqual([...STAGES].sort());
    expect(Object.keys(texts.de.maintenance.page).sort()).toEqual([...PAGE_KINDS].sort());
    expect(Object.keys(texts.de.maintenance.speed).map(Number)).toEqual([...SPEEDS]);
  });

  it('explains why a run stopped', () => {
    for (const code of ['shop_address', 'shop_unreachable', 'shop_certificate', 'shop_password', 'shop_maintenance', 'shop_redirect', 'shop_error', 'sitemap_locked']) {
      expect(backgroundRuns.de.backgroundRuns.errors).toHaveProperty(code);
      expect(backgroundRuns.en.backgroundRuns.errors).toHaveProperty(code);
    }
  });

  it('knows who may start what', () => {
    expect(startRights('seo')).toEqual([['performance', 'update']]);
    expect(startRights('categories')).toEqual([['performance', 'update']]);
    expect(startRights('http-warmup')).toContainEqual(['performance', 'clear']);
    expect(startRights('theme-warmup')).toContainEqual(['theme', 'changeTheme']);
    expect(PER_SHOP).not.toContain('topseller');
  });

  it('counts the chosen pages', () => {
    const pages = [{ kind: 'category', count: 3, selected: true }, { kind: 'product', count: 40, selected: true }];
    expect(pageCount(pages, ['product'])).toBe(40);
    expect(pageCount(pages, [])).toBe(0);
  });

  it('tells how the last run ended', () => {
    expect(outcome(null)).toBeNull();
    expect(outcome(run({ status: 'open' }))).toBeNull();
    expect(outcome(run())).toEqual({ type: 'success', key: 'maintenance.result.done' });
    expect(outcome(run({ status: 'cancelled' }))?.key).toBe('maintenance.result.cancelled');
    expect(outcome(run({ kind: 'http-warmup', failed: 2 }))).toEqual({ type: 'warning', key: 'maintenance.result.pagesFailed' });
    expect(outcome(run({ kind: 'theme-warmup', failed: 1 }))?.key).toBe('maintenance.result.themesFailed');
    expect(outcome(run({ kind: 'categories', removed: 4 }))?.key).toBe('maintenance.result.removed');
  });

  it('explains a refusal', () => {
    const problem = (status: number, code?: string): Parameters<typeof refusalKey>[0] => ({ type: 'about:blank', title: '', status, code });
    for (const code of ['running', 'changed', 'busy', 'closed'] as const) {
      expect(refusalKey(problem(409, code))).toBe(`maintenance.refused.${code}`);
      expect(texts.de.maintenance.refused).toHaveProperty(code);
    }
    expect(refusalKey(problem(403))).toBe('maintenance.refused.forbidden');
    expect(refusalKey(problem(0))).toBe('save.offline');
  });

  it('covers all kinds of the API', () => {
    const all: Record<MaintenanceKind, true> = { seo: true, sitemap: true, topseller: true, 'similar-shown': true, 'also-bought': true, 'http-warmup': true, 'theme-warmup': true, categories: true, 'image-files': true };
    expect(kinds.filter((kind) => kind !== 'search').sort()).toEqual(Object.keys(all).sort());
  });

  it('replaces the classic menu entry, which is no preview any more', () => {
    expect(module.classicPages).toEqual([{ controller: 'Performance', action: 'Index', route: 'caches' }]);
  });
});
