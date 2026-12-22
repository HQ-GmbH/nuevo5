// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Modules of the new backend: every folder src/features/<module>/ with a module.ts is a module (docs/BACKEND-ARCHITEKTUR.md,
// "Neues Modul anlegen"). The router, the menu and the texts read this list, so a new module changes no shared file.
import type { Component } from 'vue';

/**
 * Page of a module, shown inside layouts/ShellLayout.vue (head, menu). Pages are always loaded on demand, so they are
 * not part of the initial bundle.
 */
export interface ModuleRoute {
  path: string;
  /** Unique name, used by links, classicPages and navPages */
  name: string;
  component: () => Promise<{ default: Component }>;
  /** Passes the parameters of the path to the page as props */
  props?: boolean;
  /** Uses the whole width, for wide tables */
  fluid?: boolean;
}

/** Entry of the classic menu that a page of the new backend replaces. */
export interface ClassicPage {
  controller: string;
  /**
   * Omitted only for the entry of a plugin: then every action of the controller. The menu lists an entry of a plugin
   * only while the plugin is installed and active, so the page appears and disappears with it.
   */
  action?: string;
  route: string;
  /**
   * The page does not cover the whole module yet: the menu shows the page, and behind it the entry of the classic module,
   * marked as such. Remove the flag to drop the classic entry.
   */
  preview?: true;
}

/** Main areas of the menu, in the order of navigation.ts. Plugins with a main entry of their own get areas after them. */
export type AreaId = 'orders' | 'articles' | 'customers' | 'content' | 'marketing' | 'reports' | 'settings';

/** Groups of the area "settings"; "documents" and "access" exist only on the page "all settings". */
export type SettingsGroup = 'shop' | 'sales' | 'documents' | 'access' | 'plugins' | 'system';

/**
 * Place of a page in the main menu. The texts are in navTexts: "nav.pages.<route>" with "label", "hint" (one short line)
 * and, if the page has moved, "was" (place or name in the classic backend, also found by the search).
 */
export interface NavPage {
  /** Name of a page that opens without parameter */
  route: string;
  area: AreaId;
  /** Only and always in "settings", except for the page of all settings itself */
  group?: SettingsGroup;
  /** Other group on the page "all settings" */
  overview?: SettingsGroup;
  /** Order inside the area or group, ascending */
  order: number;
  /**
   * The page is shown while the role sees the classic entry it replaces (classicPages). A page without such an entry
   * names the rights of its endpoints here, one of them is enough; both together: either way.
   */
  rights?: ReadonlyArray<readonly [resource: string, privilege: string]>;
  /** Only for roles with admin rights */
  adminOnly?: true;
  /** false: not in the menu, but on the page "all settings" and in the search */
  listed?: false;
}

/** Page of the module for an area of the settings (docs/backend/settings.md). */
export interface SettingsPageLink {
  /** Name of the area: of the form (s_core_config_forms.name) or of the SettingsPage on the server */
  form: string;
  route: string;
}

export type Messages = Record<string, unknown>;
export type ModuleMessages = { de: Messages; en: Messages };

/** Default export of src/features/<module>/module.ts. That file is in the initial bundle: import only types there. */
export interface AdminModule {
  routes: readonly ModuleRoute[];
  classicPages?: readonly ClassicPage[];
  /** Page for the menu entries of the content types; it gets the name of the type as parameter "name" */
  contentTypePage?: string;
  /** Places of the pages in the main menu; every route of classicPages needs one */
  navPages?: readonly NavPage[];
  /** Pages that the settings open instead of the classic backend */
  settingsPages?: readonly SettingsPageLink[];
  /** Texts of navPages; part of the initial bundle, as the menu needs them before the module is opened */
  navTexts?: ModuleMessages;
  /** Text files of the pages, loaded with the first page of the module; also those of shared components and other modules */
  messages?: ReadonlyArray<() => Promise<{ default: ModuleMessages }>>;
}

export interface RegisteredModule extends AdminModule {
  /** Name of the folder */
  name: string;
}

const files = import.meta.glob<AdminModule>('./features/*/module.ts', { eager: true, import: 'default' });

export const MODULES: readonly RegisteredModule[] = Object.entries(files)
  .map(([path, module]) => ({ ...module, name: path.split('/').at(-2) ?? path }))
  .sort((a, b) => (a.name < b.name ? -1 : 1));
