// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Compatibility mode (docs/BACKEND-ARCHITEKTUR.md, C1c): messages from the embedded Ext JS backend to the frame of
// the new backend (window.postMessage). The Ext JS side is backend/index/controller/main.js (postToHost).

/** Marker of every message, so that messages of other scripts in the frame are ignored. */
export const LEGACY_MESSAGE_SOURCE = 'nuevo5-legacy';

export type LegacyMessage =
  | { type: 'ready' }
  | { type: 'dirty'; dirty: boolean }
  | { type: 'toast'; title: string; text: string }
  | { type: 'session-expired' };

const MAX_TEXT = 500;

/** Plain text of a toast: Ext JS growl messages may contain markup, the new backend shows text only. */
export function plainText(value: unknown): string {
  if (typeof value !== 'string') {
    return '';
  }
  const text = value
    .replace(/<br\s*\/?>/gi, ' ')
    .replace(/<[^>]*>/g, '')
    .replace(/&nbsp;/g, ' ')
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&quot;/g, '"')
    // last, otherwise "&amp;lt;" would become "<"
    .replace(/&amp;/g, '&')
    .replace(/\s+/g, ' ')
    .trim();

  return text.length > MAX_TEXT ? `${text.slice(0, MAX_TEXT - 1)}…` : text;
}

/** Checks the shape of a message; anything unknown gives null. */
export function parseLegacyMessage(data: unknown): LegacyMessage | null {
  if (typeof data !== 'object' || data === null) {
    return null;
  }
  const message = data as Record<string, unknown>;
  if (message.source !== LEGACY_MESSAGE_SOURCE) {
    return null;
  }
  switch (message.type) {
    case 'ready':
      return { type: 'ready' };
    case 'session-expired':
      return { type: 'session-expired' };
    case 'dirty':
      return typeof message.dirty === 'boolean' ? { type: 'dirty', dirty: message.dirty } : null;
    case 'toast': {
      const text = plainText(message.text);
      return text === '' ? null : { type: 'toast', title: plainText(message.title), text };
    }
    default:
      return null;
  }
}

/**
 * Only messages of the own frame, from the own origin (the classic backend runs on the same origin; it may only be
 * framed by it, X-Frame-Options SAMEORIGIN).
 */
export function isFromFrame(
  event: Pick<MessageEvent, 'origin' | 'source'>,
  frame: Window | null | undefined,
  origin: string,
): boolean {
  return frame !== null && frame !== undefined && event.source === frame && event.origin === origin;
}
