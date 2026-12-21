// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Compatibility mode (docs/BACKEND-ARCHITEKTUR.md, C1c): Ext JS modules embedded in the new backend.
import type { MenuItem } from './api/types/common';
import { legacyBackendUrl, type AdminConfig } from './config';

/** True if the entry opens something in the classic backend (module or handler of a plugin). */
export function opensLegacyModule(item: MenuItem): boolean {
  return (item.controller !== null && item.action !== null) || item.hasLegacyHandler;
}

/** Depth-first search for a menu entry by its id. */
export function findMenuItem(items: readonly MenuItem[], id: number): MenuItem | null {
  for (const item of items) {
    if (item.id === id) {
      return item;
    }
    const child = findMenuItem(item.children, id);
    if (child !== null) {
      return child;
    }
  }

  return null;
}

/**
 * Page of the classic backend that opens only the module of the menu entry (frame of the compatibility mode).
 * With a record id, modules that support it open that record directly (so far the order module).
 */
export function embeddedModuleUrl(config: AdminConfig, menuId: number, recordId: number | null = null): string {
  const url = `${legacyBackendUrl(config)}?nuevo5Embed=${encodeURIComponent(String(Math.trunc(menuId)))}`;
  return recordId !== null && Number.isInteger(recordId) && recordId > 0 ? `${url}&nuevo5Record=${recordId}` : url;
}

/** Record id from the query of the route ("?record=42"), null unless it is a positive integer. */
export function recordFromQuery(value: unknown): number | null {
  return typeof value === 'string' && /^[1-9][0-9]{0,9}$/.test(value) ? Number.parseInt(value, 10) : null;
}

/** First menu entry that opens the given Ext JS controller, e.g. "PluginManager". */
export function findMenuItemByController(items: readonly MenuItem[], controller: string): MenuItem | null {
  for (const item of items) {
    if (item.controller === controller) {
      return item;
    }
    const child = findMenuItemByController(item.children, controller);
    if (child !== null) {
      return child;
    }
  }

  return null;
}

/**
 * First menu entry that opens the given Ext JS controller and action, e.g. "Article" / "Detail" (the entry "Anlegen",
 * which opens an existing article with a record id) rather than the parent entry "Artikel" of the same controller.
 */
export function findMenuItemByModule(items: readonly MenuItem[], controller: string, action: string): MenuItem | null {
  for (const item of items) {
    if (item.controller === controller && item.action?.toLowerCase() === action.toLowerCase()) {
      return item;
    }
    const child = findMenuItemByModule(item.children, controller, action);
    if (child !== null) {
      return child;
    }
  }

  return null;
}
