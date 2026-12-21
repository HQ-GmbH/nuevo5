// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Plugin migration (M1c2): helpers for the report and the diff view. Everything is shown as text, never as HTML.
import type { MigrationFinding, MigrationOutcome } from '../../api/types/plugins';

export const OUTCOMES: readonly MigrationOutcome[] = ['blocked', 'adaptable', 'works'];

/** Vuetify color of an outcome. */
export function outcomeColor(outcome: MigrationOutcome | null): string {
  switch (outcome) {
    case 'blocked':
      return 'error';
    case 'adaptable':
      return 'warning';
    case 'works':
      return 'success';
    default:
      return 'grey';
  }
}

/** Findings with the worst outcome first, then by file and line. */
export function sortFindings(findings: readonly MigrationFinding[]): MigrationFinding[] {
  return [...findings].sort((a, b) =>
    OUTCOMES.indexOf(a.outcome) - OUTCOMES.indexOf(b.outcome)
    || a.file.localeCompare(b.file)
    || a.line - b.line);
}

export type DiffLineType = 'meta' | 'hunk' | 'add' | 'remove' | 'context';

export interface DiffLine {
  type: DiffLineType;
  text: string;
}

/** Lines of a unified diff with their kind, for colouring. */
export function diffLines(diff: string): DiffLine[] {
  const lines = diff.endsWith('\n') ? diff.slice(0, -1).split('\n') : diff.split('\n');
  return lines.map((text) => {
    if (text.startsWith('--- ') || text.startsWith('+++ ') || text.startsWith('\\')) {
      return { type: 'meta', text };
    }
    if (text.startsWith('@@')) {
      return { type: 'hunk', text };
    }
    if (text.startsWith('+')) {
      return { type: 'add', text };
    }
    if (text.startsWith('-')) {
      return { type: 'remove', text };
    }
    return { type: 'context', text };
  });
}

/** Accepts only ZIP files by name, before the upload (the server checks again). */
export function isZipFile(file: { name: string }): boolean {
  return /\.zip$/i.test(file.name);
}
