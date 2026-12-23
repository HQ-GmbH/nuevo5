// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Headings of all pages (docs/backend/shell.md): the size follows from the level, and every card title has a level.
import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

const sources = import.meta.glob<string>('../src/**/*.vue', { eager: true, query: '?raw', import: 'default' });

function files(pattern: RegExp): string[] {
  return Object.entries(sources).filter(([, source]) => pattern.test(source.replace(/<!--[\s\S]*?-->/g, ''))).map(([file]) => file);
}

describe('headings', () => {
  it('uses no size classes, which Vuetify no longer has', () => {
    expect(files(/\btext-(?:h[1-6]|subtitle-[12]|overline)\b/)).toEqual([]);
  });

  it('gives every title of a card a level', () => {
    // with buttons beside it, the heading is inside: a heading must not contain buttons
    expect(files(/<v-card\b[^>]*\s:?title=/)).toEqual([]);
    expect(files(/<v-card-title\b(?![^>]*\s:?tag=)[^>]*>(?!\s*<h[2-4]\b)/)).toEqual([]);
  });

  it('gives the title of a notice the look of a card title', () => {
    const css = readFileSync(new URL('../src/styles/backend.css', import.meta.url), 'utf8');
    const rule = /^\.v-alert-title \{([^}]*)\}/m.exec(css)?.[1];
    expect(rule).toContain('font-family: var(--v-font-heading)');
    expect(rule).toContain('font-size: 1.125rem');
    expect(rule).toContain('font-weight: 600');
  });
});
