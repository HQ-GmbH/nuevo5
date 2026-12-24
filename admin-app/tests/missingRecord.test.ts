// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Pages of records that do not exist: when they are reported, and that no page of a record forgets it.
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import { ApiError } from '../src/api/client';
import { isMissing } from '../src/missingRecord';

const FEATURES = join(dirname(fileURLToPath(import.meta.url)), '../src/features');
/** Pages with a parameter that also open without it, and a list */
const OPTIONAL = ['ContentEntriesView', 'OrderBatchRunsView', 'PluginConfigView', 'PluginMigrationView'];

const error = (status: number, path: string): ApiError => new ApiError({ type: 'about:blank', title: 'x', status }, path);

describe('record that does not exist', () => {
  it('is the one in the address of the page', () => {
    const route = { params: { id: '5' } };
    expect(isMissing(error(404, '/articles/5?shopId=1'), route)).toBe(true);
    expect(isMissing(error(404, '/articles/4'), route)).toBe(false);
    expect(isMissing(error(404, '/articles/form-options'), route)).toBe(false);
    expect(isMissing(error(500, '/articles/5'), route)).toBe(false);
    expect(isMissing(new Error('x'), route)).toBe(false);
    expect(isMissing(error(404, '/articles/5'), { params: {} })).toBe(false);
  });

  it('is found with every parameter, also with encoded ones', () => {
    const route = { params: { table: 's_user', name: 'größe a' } };
    expect(isMissing(error(404, `/attribute-tables/s_user/fields/${encodeURIComponent('größe a')}`), route)).toBe(true);
    expect(isMissing(error(404, '/attribute-tables/s_user/fields'), route)).toBe(false);
  });

  it('is reported by every page of a record', () => {
    const pages = readdirSync(FEATURES).flatMap((feature) => {
      const file = join(FEATURES, feature, 'module.ts');
      const routes = existsSync(file) ? readFileSync(file, 'utf8').matchAll(/path: ['`][^'`]*:(?:id|name)\b.*?import\('\.\/(\w+)\.vue'\)/g) : [];
      return [...routes].map(([, page = '']) => ({ page, source: readFileSync(join(FEATURES, feature, `${page}.vue`), 'utf8') }));
    });
    expect(pages.length).toBeGreaterThan(40);
    const silent = pages.filter(({ page, source }) => !OPTIONAL.includes(page) && !/missingRecord'|from '\.\/(?:record|useRecordForm)'|RiskRuleEditor/.test(source));
    expect(silent.map(({ page }) => page)).toEqual([]);
  });
});
