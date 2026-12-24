// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// <v-list> has the role "list": links in it need a list item around them, lines between the entries stay hidden from
// screen readers (axe: aria-required-children).
import { describe, expect, it } from 'vitest';

const templates = import.meta.glob<string>('../src/**/*.vue', { query: '?raw', import: 'default', eager: true });
const ATTRIBUTES = '(?:"[^"]*"|[^">])*';

describe('lists of menus', () => {
  it('contain only list items', () => {
    const wrong: string[] = [];
    let links = 0;
    for (const [file, source] of Object.entries(templates)) {
      for (const [list] of source.matchAll(/<v-list(?=[\s>])[\s\S]*?<\/v-list>/g)) {
        for (const match of list.matchAll(new RegExp(`<v-list-item(?=\\s)${ATTRIBUTES}>`, 'g'))) {
          if (/\s:?(?:to|href)=/.test(match[0])) {
            links += 1;
            if (!new RegExp(`<div(?=\\s)${ATTRIBUTES}\\srole="listitem"${ATTRIBUTES}>\\s*$`).test(list.slice(0, match.index))) {
              wrong.push(`${file}: ${match[0].slice(0, 80)}`);
            }
          }
        }
        for (const [divider] of list.matchAll(new RegExp(`<v-divider${ATTRIBUTES}>`, 'g'))) {
          if (!divider.includes('aria-hidden="true"')) {
            wrong.push(`${file}: ${divider}`);
          }
        }
      }
    }
    expect(links).toBeGreaterThan(5);
    expect(wrong).toEqual([]);
  });
});
