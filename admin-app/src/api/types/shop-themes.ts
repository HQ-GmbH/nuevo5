// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception

/** Schema ShopThemeUse; "documents": templates of the PDF documents */
export interface ShopThemeUse {
  shopId: number;
  shopName: string;
  kind: 'storefront' | 'documents';
}

/** Schema ShopTheme. */
export interface ShopTheme {
  id: number;
  key: string;
  name: string;
  description: string;
  author: string;
  license: string;
  parentId: number | null;
  parentName: string | null;
  bundled: boolean;
  plugin: string | null;
  directory: string | null;
  available: boolean;
  supported: boolean;
  configurable: boolean;
  hasImage: boolean;
  usedBy: ShopThemeUse[];
  childNames: string[];
  deletable: boolean;
}

/** Schema ShopThemeShop. */
export interface ShopThemeShop {
  id: number;
  name: string;
  active: boolean;
  default: boolean;
  themeId: number | null;
  documentThemeId: number | null;
  changed: string;
}

/** Schema ShopThemeList. */
export interface ShopThemeList {
  data: ShopTheme[];
  shops: ShopThemeShop[];
  unregistered: string[];
  filesBlocked: 'disabled' | 'not_writable' | null;
}

export interface ShopThemeCompiled {
  compiledShopIds: number[];
  cachesCleared: boolean;
}

/** Schema ShopThemeUpload. */
export interface ShopThemeUpload extends ShopThemeCompiled {
  theme: ShopTheme;
  replaced: boolean;
}

/** Schema ShopThemeSettings. */
export interface ShopThemeSettings {
  forceCompile: boolean;
  createSourceMap: boolean;
  compressCss: boolean;
  compressJs: boolean;
  reloadSnippets: boolean;
  changed: string;
}

export type ThemeFieldType = 'text' | 'textarea' | 'html' | 'checkbox' | 'number' | 'length' | 'date' | 'color' | 'media' | 'select';

/** Schema ShopThemeConfigField. */
export interface ThemeField {
  name: string;
  type: ThemeFieldType;
  unit: 'px' | 'em' | '%' | null;
  label: string;
  support: string | null;
  help: string | null;
  required: boolean;
  default: unknown;
  options: Array<{ value: unknown; text: string }>;
  maxLength: number | null;
  min: number | null;
  max: number | null;
}

export interface ThemeFieldGroup {
  name: string;
  title: string | null;
  section: string | null;
  fields: ThemeField[];
}

export interface ThemeTab {
  name: string;
  title: string | null;
  groups: ThemeFieldGroup[];
}

/** Schema ShopThemeContrast. */
export interface ThemeContrast {
  foreground: string;
  background: string;
  foregroundColor: string;
  backgroundColor: string;
  ratio: number;
  minimum: number;
}

export interface ThemeColors {
  colors: Record<string, string>;
  contrast: ThemeContrast[];
}

/** Schema ShopThemeConfig. */
export interface ShopThemeConfig extends ThemeColors {
  id: number;
  key: string;
  name: string;
  shopId: number;
  usage: 'active' | 'inherited' | 'none';
  tabs: ThemeTab[];
  /** null: the default of the field applies */
  values: Record<string, unknown>;
  info: string | null;
  hasConfigSets: boolean;
  changed: string;
}

/** Schema ShopThemeConfigSet. */
export interface ThemeConfigSet {
  theme: string;
  name: string;
  description: string;
  values: Record<string, unknown>;
  colors: string[];
}
