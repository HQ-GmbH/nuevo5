// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { MigrationFinding } from '../src/api/types/plugins';
import { diffLines, isZipFile, outcomeColor, sortFindings } from '../src/features/plugins/migration';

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
    expect(outcomeColor(null)).toBe('grey');
    expect(isZipFile({ name: 'Plugin.ZIP' })).toBe(true);
    expect(isZipFile({ name: 'plugin.tar.gz' })).toBe(false);
  });
});
