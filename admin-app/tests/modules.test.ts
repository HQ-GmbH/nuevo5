// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { MenuItem } from '../src/api/types';
import { pluginPageRoute, PLUGIN_PAGES } from '../src/modules';

function item(controller: string | null): MenuItem {
  return { id: 1, label: 'Entry', icon: null, controller, action: 'index', shortcut: null, target: 'legacy', hasLegacyHandler: false, children: [] };
}

describe('plugin pages', () => {
  it('links the menu entry of the enterprise search to its Vue page', () => {
    expect(pluginPageRoute(item('HQGmbHEnterpriseSearch'))).toBe('hq-enterprise-search');
    expect(PLUGIN_PAGES.HQGmbHEnterpriseSearch).toBe('hq-enterprise-search');
  });

  it('leaves other entries to the compatibility mode', () => {
    expect(pluginPageRoute(item('Order'))).toBeNull();
    expect(pluginPageRoute(item(null))).toBeNull();
    expect(pluginPageRoute(item('toString'))).toBeNull();
    expect(pluginPageRoute(item('constructor'), {})).toBeNull();
  });
});
