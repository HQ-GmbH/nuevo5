// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { isFromFrame, parseLegacyMessage, plainText } from '../src/legacyBridge';

const source = 'nuevo5-legacy';

describe('parseLegacyMessage', () => {
  it('accepts the known messages', () => {
    expect(parseLegacyMessage({ source, type: 'ready' })).toEqual({ type: 'ready' });
    expect(parseLegacyMessage({ source, type: 'session-expired' })).toEqual({ type: 'session-expired' });
    expect(parseLegacyMessage({ source, type: 'dirty', dirty: true })).toEqual({ type: 'dirty', dirty: true });
    expect(parseLegacyMessage({ source, type: 'toast', title: 'Artikel', text: 'Gespeichert' })).toEqual({
      type: 'toast',
      title: 'Artikel',
      text: 'Gespeichert',
    });
  });

  it('ignores other sources, unknown types and wrong shapes', () => {
    expect(parseLegacyMessage(null)).toBeNull();
    expect(parseLegacyMessage('ready')).toBeNull();
    expect(parseLegacyMessage({ type: 'ready' })).toBeNull();
    expect(parseLegacyMessage({ source: 'other', type: 'ready' })).toBeNull();
    expect(parseLegacyMessage({ source, type: 'navigate', url: 'https://example.org' })).toBeNull();
    expect(parseLegacyMessage({ source, type: 'dirty', dirty: 'yes' })).toBeNull();
    expect(parseLegacyMessage({ source, type: 'toast', title: 'x', text: '   ' })).toBeNull();
  });
});

describe('plainText', () => {
  it('removes markup and decodes basic entities', () => {
    expect(plainText('<b>Artikel</b> &amp; Varianten<br/>gespeichert')).toBe('Artikel & Varianten gespeichert');
    expect(plainText('<img src=x onerror=alert(1)>Text')).toBe('Text');
    expect(plainText(42)).toBe('');
    expect(plainText('Kategorie &amp;lt;Neu&amp;gt;')).toBe('Kategorie &lt;Neu&gt;');
  });

  it('shortens long texts', () => {
    expect(plainText('a'.repeat(600))).toHaveLength(500);
  });
});

describe('isFromFrame', () => {
  const frame = {} as Window;
  const other = {} as Window;

  it('requires the own frame and the own origin', () => {
    expect(isFromFrame({ source: frame, origin: 'https://shop.example' }, frame, 'https://shop.example')).toBe(true);
    expect(isFromFrame({ source: other, origin: 'https://shop.example' }, frame, 'https://shop.example')).toBe(false);
    expect(isFromFrame({ source: frame, origin: 'https://evil.example' }, frame, 'https://shop.example')).toBe(false);
    expect(isFromFrame({ source: frame, origin: 'https://shop.example' }, null, 'https://shop.example')).toBe(false);
  });
});
