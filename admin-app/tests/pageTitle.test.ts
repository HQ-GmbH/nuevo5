// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { headingText } from '../src/pageTitle';

/** Heading of PageHeader.vue: the name, a mark like "new view" and the part of the record */
class Chip {
  classList = { contains: (name: string) => name === 'v-chip' };
  textContent = 'Neue Ansicht';
}
const page = (name: string, part: string | null): ParentNode => ({ querySelector: () => ({ childNodes: [{ textContent: name }, new Chip()], getAttribute: () => part }) }) as unknown as ParentNode;

describe('name of the page', () => {
  beforeEach(() => vi.stubGlobal('Element', Chip));
  afterEach(() => vi.unstubAllGlobals());

  it('is the heading without its marks', () => {
    expect([headingText(page('  Winter \n sale ', null)), headingText({ querySelector: () => null } as unknown as ParentNode)]).toEqual(['Winter sale', '']);
  });

  it('tells several pages of one record apart', () => {
    expect([headingText(page('Winter', 'Einstellungen')), headingText(page('Winter', 'Freie Flächen')), headingText(page('', 'Einstellungen'))]).toEqual(['Einstellungen: Winter', 'Freie Flächen: Winter', '']);
  });
});
