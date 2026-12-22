// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Keyboard shortcuts of the frame: Ctrl+K for the search and those of the classic backend (Ctrl+Alt+letter), which come
// with the entries of the menu.
import type { NavEntry } from './navigation';

type KeyEvent = Pick<KeyboardEvent, 'altKey' | 'code' | 'ctrlKey' | 'getModifierState' | 'key' | 'metaKey' | 'repeat' | 'shiftKey'>;

/** Letter of "STRG + ALT + N", null for anything else. */
export function shortcutLetter(shortcut: string | null): string | null {
  return /^\s*(?:strg|ctrl)\s*\+\s*alt\s*\+\s*([a-z])\s*$/i.exec(shortcut ?? '')?.[1]?.toLowerCase() ?? null;
}

/** Letter of a press of Ctrl+Alt+letter, else null. AltGr is reported as Ctrl+Alt by Windows, but types a character. */
export function pressedLetter(event: KeyEvent): string | null {
  if (!event.ctrlKey || !event.altKey || event.metaKey || event.shiftKey || event.repeat || event.getModifierState('AltGraph')) {
    return null;
  }

  // macOS sends another character with Alt, therefore also the position of the key
  return /^[a-z]$/i.test(event.key) ? event.key.toLowerCase() : /^Key([A-Z])$/.exec(event.code)?.[1]?.toLowerCase() ?? null;
}

/** Ctrl+K, on macOS also Cmd+K. */
export function isSearchShortcut(event: KeyEvent): boolean {
  return event.key.toLowerCase() === 'k' && (event.ctrlKey !== event.metaKey) && !event.altKey && !event.shiftKey && !event.repeat;
}

/** Entry of the menu with this letter. */
export function entryByLetter(entries: readonly NavEntry[], letter: string): NavEntry | null {
  return entries.find((entry) => shortcutLetter(entry.shortcut) === letter) ?? null;
}

/** Clearing caches: X as in the header, T (templates) and F (front end) of the classic backend open the same question. */
export const CLEAR_LETTERS: readonly string[] = ['x', 't', 'f'];
