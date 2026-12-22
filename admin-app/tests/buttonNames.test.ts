// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// A button with its own aria-label needs its visible text in it, otherwise voice control does not find it (WCAG 2.5.3).
import { describe, expect, it } from 'vitest';
import contentTypes from '../src/features/content-types/i18n';
import shopPages from '../src/features/shop-pages/i18n';

describe.each(['de', 'en'] as const)('names of buttons (%s)', (locale) => {
  it('contain the visible text', () => {
    const types = contentTypes[locale].contentTypes.list;
    const pages = shopPages[locale].shopPages;

    expect(types.openEntriesOf).toContain(types.openEntries);
    expect(pages.createInGroup).toContain(pages.create);
    expect(pages.groups.edit).toContain(pages.groups.editShort);
  });
});
