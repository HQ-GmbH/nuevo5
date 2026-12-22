// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Why the server refused a ZIP file (plugins, themes, plugin migration): one text for every reason of "archive_invalid".
import type { Problem } from './api/client';

const REASONS: readonly string[] = [
  'unreadable', 'too_many_entries', 'too_large', 'file_too_large', 'path', 'duplicate', 'encrypted', 'link', 'name_conflict', 'not_writable',
];

/** Text key with values; null: another problem */
export function archiveProblem(problem: Problem): [string, Record<string, string>] | null {
  if (problem.code !== 'archive_invalid') {
    return null;
  }
  const { reason, entry } = problem.archive ?? { reason: '', entry: null };

  return [`archive.${REASONS.includes(reason) ? reason : 'invalid'}`, { entry: entry ?? '–' }];
}
