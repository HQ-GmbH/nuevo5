// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Editing of code in a text area (CodeField.vue): indenting, and variables to insert. Without Vue, so it can be tested.

export interface TextEdit {
  /** Part of the text to replace */
  start: number;
  end: number;
  text: string;
  /** Selection afterwards */
  selectionStart: number;
  selectionEnd: number;
}

export const INDENT = '  ';

/** Variable or snippet offered by the field, e.g. { value: '{$sOrder.ordernumber}', label: 'Bestellnummer' }. */
export interface CodeVariable {
  value: string;
  label: string;
  /** Heading in the list */
  group?: string;
}

export function lineCount(text: string): number {
  return text.split('\n').length;
}

/** Line and column of a position, both from 1. */
export function positionOf(text: string, offset: number): { line: number; column: number } {
  const before = text.slice(0, offset);

  return { line: lineCount(before), column: offset - before.lastIndexOf('\n') };
}

/** Offset of the start of a line (from 1), at most the last one: for a message of the server that names a line. */
export function offsetOfLine(text: string, line: number): number {
  const lines = text.split('\n');

  return lines.slice(0, Math.max(0, Math.min(line, lines.length) - 1)).reduce((sum, item) => sum + item.length + 1, 0);
}

export function insertText(start: number, end: number, text: string): TextEdit {
  return { start, end, text, selectionStart: start + text.length, selectionEnd: start + text.length };
}

/** Tab: without selected lines two spaces, else every selected line is indented. */
export function indent(text: string, start: number, end: number): TextEdit {
  if (!text.slice(start, end).includes('\n')) {
    return insertText(start, end, INDENT);
  }
  const from = text.lastIndexOf('\n', start - 1) + 1;
  const last = lastSelected(text, start, end);
  const lines = text.slice(from, last).split('\n').map((line) => (line === '' ? line : INDENT + line));
  const result = lines.join('\n');

  return { start: from, end: last, text: result, selectionStart: from, selectionEnd: from + result.length };
}

/** Shift+Tab: takes one step (or a tab character) from the start of every selected line; null if there is none. */
export function outdent(text: string, start: number, end: number): TextEdit | null {
  const from = text.lastIndexOf('\n', start - 1) + 1;
  const last = lastSelected(text, start, end);
  const before = text.slice(from, last);
  const result = before.split('\n').map((line) => line.replace(/^(\t| {1,2})/, '')).join('\n');
  if (result === before) {
    return null;
  }
  if (start === end) {
    const cursor = Math.max(from, start - (before.length - result.length));
    return { start: from, end: last, text: result, selectionStart: cursor, selectionEnd: cursor };
  }

  return { start: from, end: last, text: result, selectionStart: from, selectionEnd: from + result.length };
}

/** End of the last line of the selection; a line of which only the start is selected does not belong to it. */
function lastSelected(text: string, start: number, end: number): number {
  const inside = end > start && text[end - 1] === '\n' ? end - 1 : end;
  const lineEnd = text.indexOf('\n', inside);

  return lineEnd === -1 ? text.length : lineEnd;
}

/** Enter: keeps the indentation of the line. */
export function newLine(text: string, start: number, end: number): TextEdit {
  const line = text.slice(text.lastIndexOf('\n', start - 1) + 1, start);

  return insertText(start, end, `\n${/^[ \t]*/.exec(line)?.[0] ?? ''}`);
}

/** Variables that match the search in label or value, by heading in the order of the list. */
export function variableGroups(variables: readonly CodeVariable[], search: string): Array<{ group: string; items: CodeVariable[] }> {
  const text = search.trim().toLowerCase();
  const groups = new Map<string, CodeVariable[]>();
  for (const variable of variables) {
    if (text === '' || variable.label.toLowerCase().includes(text) || variable.value.toLowerCase().includes(text)) {
      const name = variable.group ?? '';
      groups.set(name, [...(groups.get(name) ?? []), variable]);
    }
  }

  return [...groups].map(([group, items]) => ({ group, items }));
}
