// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { MigrationFinding } from '../src/api/types/plugins';
import texts from '../src/features/plugins/i18n';
import { diffLines, isZipFile, licenceText, migrationProblem, outcomeColor, runErrorKey, sortFindings } from '../src/features/plugins/migration';

function finding(outcome: MigrationFinding['outcome'], file: string, line: number): MigrationFinding {
  return {
    rule: 'r', title: 't', step: 'D1', severity: 'error', outcome, file, line,
    subject: null, message: 'm', hint: null, documentation: null, fixable: false, code: null,
  };
}

describe('plugin migration', () => {
  it('sorts findings by outcome, file and line', () => {
    const sorted = sortFindings([
      finding('works', 'a.php', 1),
      finding('blocked', 'b.php', 9),
      finding('adaptable', 'a.php', 3),
      finding('blocked', 'b.php', 2),
    ]);
    expect(sorted.map((f) => `${f.outcome}:${f.file}:${f.line}`)).toEqual([
      'blocked:b.php:2', 'blocked:b.php:9', 'adaptable:a.php:3', 'works:a.php:1',
    ]);
  });

  it('classifies diff lines', () => {
    const lines = diffLines('--- a/x.php\n+++ b/x.php\n@@ -1,2 +1,2 @@\n keep\n-old\n+new\n');
    expect(lines.map((l) => l.type)).toEqual(['meta', 'meta', 'hunk', 'context', 'remove', 'add']);
    expect(lines[4]?.text).toBe('-old');
  });

  it('maps outcomes to colours and accepts only ZIP files', () => {
    expect(outcomeColor('blocked')).toBe('error');
    expect(outcomeColor(null)).toBe('secondary');
    expect(isZipFile({ name: 'Plugin.ZIP' })).toBe(true);
    expect(isZipFile({ name: 'plugin.tar.gz' })).toBe(false);
  });

  it('names the licence with its source', () => {
    expect(licenceText({ 'plugin.xml': 'MIT', LICENSE: 'unbekannt' })).toBe('MIT (plugin.xml), unbekannt (LICENSE)');
    expect(licenceText([])).toBeNull();
    expect(licenceText(undefined)).toBeNull();
  });

  it('has a text in both languages for every refusal, so that the sentence of the server is not needed', () => {
    const problem = { type: 'about:blank', title: 'Problem', status: 422 };
    for (const [code, german] of Object.entries(texts.de.migration.problem)) {
      expect(migrationProblem({ ...problem, code, reason: 'custom/plugins' })).toEqual([`migration.problem.${code}`, { reason: 'custom/plugins' }]);
      expect(texts.en.migration.problem[code as keyof typeof texts.en.migration.problem]).not.toBe(german);
    }
    for (const code of ['install_failed', 'not_installable'] as const) {
      expect(texts.de.migration.problem[code]).toContain('{reason}');
      expect(texts.en.migration.problem[code]).toContain('{reason}');
    }
    expect(migrationProblem({ ...problem, code: 'archive_invalid', archive: { reason: 'link', entry: 'a/b' } })).toEqual(['archive.link', { entry: 'a/b' }]);
    expect(migrationProblem({ ...problem, code: 'other' })).toBeNull();
    expect([runErrorKey('aborted'), runErrorKey('user_locked'), runErrorKey(null)]).toEqual(['migration.problem.aborted', 'migration.runError', 'migration.runError']);
  });
});
