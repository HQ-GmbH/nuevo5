// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { MenuItem } from '../src/api/types/common';
import { parseConfig } from '../src/config';
import { embeddedModuleUrl, findMenuItem, findMenuItemByModule, opensLegacyModule, recordFromQuery } from '../src/legacy';

function item(id: number, overrides: Partial<MenuItem> = {}): MenuItem {
  return {
    id,
    label: `Entry ${id}`,
    icon: null,
    controller: null,
    action: null,
    shortcut: null,
    target: 'legacy',
    hasLegacyHandler: false,
    children: [],
    ...overrides,
  };
}

describe('compatibility mode', () => {
  it('knows which entries open a module', () => {
    expect(opensLegacyModule(item(1, { controller: 'Order', action: 'Index' }))).toBe(true);
    expect(opensLegacyModule(item(2, { hasLegacyHandler: true }))).toBe(true);
    expect(opensLegacyModule(item(3, { controller: 'Order' }))).toBe(false);
    expect(opensLegacyModule(item(4))).toBe(false);
  });

  it('finds nested entries', () => {
    const menu = [item(1, { children: [item(2), item(3, { children: [item(4)] })] }), item(5)];
    expect(findMenuItem(menu, 4)?.label).toBe('Entry 4');
    expect(findMenuItem(menu, 5)?.id).toBe(5);
    expect(findMenuItem(menu, 9)).toBeNull();
  });

  it('finds an entry by controller and action', () => {
    const menu = [item(1, { controller: 'Article', children: [item(2, { controller: 'Article', action: 'Detail' }), item(66, { controller: 'ArticleList', action: 'Index' })] })];
    expect(findMenuItemByModule(menu, 'Article', 'Detail')?.id).toBe(2);
    expect(findMenuItemByModule(menu, 'Article', 'detail')?.id).toBe(2);
    expect(findMenuItemByModule(menu, 'ArticleList', 'Index')?.id).toBe(66);
    expect(findMenuItemByModule(menu, 'Article', 'Index')).toBeNull();
  });

  it('builds the frame URL below the base URL', () => {
    const config = parseConfig('{"baseUrl":"/shop","adminPath":"admin","apiPath":"admin-api","legacyBackendPath":"backend"}');
    expect(embeddedModuleUrl(config, 42)).toBe('/shop/backend/?nuevo5Embed=42');
    expect(embeddedModuleUrl(config, 22, 7)).toBe('/shop/backend/?nuevo5Embed=22&nuevo5Record=7');
    expect(embeddedModuleUrl(config, 22, 0)).toBe('/shop/backend/?nuevo5Embed=22');
  });

  it('accepts only positive integers as record id', () => {
    expect(recordFromQuery('15')).toBe(15);
    for (const value of ['0', '-1', '1.5', '1e3', '15&x=1', '', undefined, ['15']]) {
      expect(recordFromQuery(value)).toBeNull();
    }
  });
});
