// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Text snippets (docs/admin-api/snippets.md)
import type { TemplateError } from '../client';

/** Shop and language */
export interface SnippetSetKey {
  shopId: number;
  localeId: number;
}

export interface SnippetSet extends SnippetSetKey {
  shop: string;
  locale: string;
  language: string;
  /** false: not the language of the shop, but texts for shops and backend users with this language */
  shopLanguage: boolean;
}

export interface SnippetOptions {
  sets: SnippetSet[];
  base: SnippetSetKey;
  maxText: number;
}

export interface SnippetText {
  id: number;
  namespace: string;
  name: string;
  /** The text the shop shows */
  text: string | null;
  own: string | null;
  inherited: string | null;
  empty: boolean;
  translated: boolean;
  customized: boolean;
  source: SnippetSetKey | null;
  updated: string | null;
  changed: string;
}

export interface SnippetVariant extends SnippetSetKey {
  own: string | null;
  inherited: string | null;
  inheritedFrom: SnippetSetKey | null;
  customized: boolean;
  changed: string;
}

export interface SnippetVariants {
  namespace: string;
  name: string;
  values: SnippetVariant[];
}

export interface SnippetValue extends SnippetSetKey {
  namespace: string;
  name: string;
  text: string | null;
  changed: string | null;
}

export interface SnippetSaved {
  saved: number;
  removed: number;
  unchanged: number;
  cachesCleared: boolean;
}

export interface SnippetCheck {
  errors: TemplateError[];
}

export type SnippetPlan = 'new' | 'change' | 'unchanged' | 'rejected';

export interface SnippetImport {
  id: number;
  status: 'checking' | 'checked' | 'open' | 'done';
  file: string;
  sets: SnippetSetKey[];
  ignored: string[];
  cachesCleared: boolean | null;
  total: number;
  counts: Record<SnippetPlan | 'open' | 'saved' | 'failed', number>;
  createdAt: string | null;
  finishedAt: string | null;
  userName: string;
  background: boolean;
  backgroundError: string | null;
}

export interface SnippetImportText extends SnippetSetKey {
  line: number;
  namespace: string;
  name: string;
  text: string | null;
  before: string | null;
  plan: SnippetPlan | null;
  problem: { code: string; line: number | null; message: string | null } | null;
}

export interface SnippetImportRows {
  items: SnippetImportText[];
  total: number;
  page: number;
  limit: number;
}
