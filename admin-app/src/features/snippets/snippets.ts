// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Text snippets: names of areas and sets, hints on texts, changes to send. Without Vue, so it can be tested.
import type { Problem } from '../../api/client';
import type { SnippetSet, SnippetSetKey, SnippetText, SnippetValue } from '../../api/types/snippets';
import type { TreeNode } from '../../trees';

/** Texts per request (PUT /v1/snippets/values takes more) and rows the list can choose at once */
export const MAX_SELECTION = 100;

export function setKey(set: SnippetSetKey): string {
  return `${set.shopId}-${set.localeId}`;
}

export function sameSet(a: SnippetSetKey, b: SnippetSetKey): boolean {
  return a.shopId === b.shopId && a.localeId === b.localeId;
}

/** Areas with an understandable name (i18n "snippets.area"); the key is the namespace with "_" instead of "/". */
export const NAMED_AREAS: readonly string[] = [
  'frontend', 'frontend/account', 'frontend/address', 'frontend/basket', 'frontend/blog', 'frontend/checkout', 'frontend/compare',
  'frontend/cookie_consent', 'frontend/custom', 'frontend/detail', 'frontend/error', 'frontend/forms', 'frontend/home', 'frontend/index', 'frontend/listing',
  'frontend/newsletter', 'frontend/note', 'frontend/plugins', 'frontend/register', 'frontend/search', 'frontend/sitemap', 'frontend/tellafriend',
  'frontend/withdrawal', 'widgets', 'themes', 'documents', 'newsletter', 'backend',
];

/** Order on the first level: what shop owners look for comes first, the texts of the backend last. */
const FIRST_LEVEL = ['frontend', 'widgets', 'themes', 'documents', 'newsletter'];

export function areaKey(namespace: string): string | null {
  return NAMED_AREAS.includes(namespace) ? namespace.replace('/', '_') : null;
}

/** The part of a namespace that has a name, e.g. "frontend/checkout" for "frontend/checkout/cart_item"; null: none. */
export function namedArea(namespace: string): string | null {
  const parts = namespace.split('/');
  for (let length = parts.length; length > 0; length -= 1) {
    const candidate = parts.slice(0, length).join('/');
    if (NAMED_AREAS.includes(candidate)) {
      return candidate;
    }
  }
  return null;
}

export interface AreaNode extends TreeNode {
  namespace: string;
  /** Snippets here and below */
  count: number;
}

/** Nodes of all namespaces by the namespace above them ("" for the first level). The IDs only tell nodes apart. */
export function areaTree(namespaces: ReadonlyArray<{ namespace: string; count: number }>, label: (namespace: string, part: string) => string): Map<string, AreaNode[]> {
  const nodes = new Map<string, AreaNode>();
  const children = new Map<string, AreaNode[]>();
  for (const { namespace, count } of namespaces) {
    if (namespace === '') {
      continue;
    }
    const parts = namespace.split('/');
    for (let length = 1; length <= parts.length; length += 1) {
      const path = parts.slice(0, length).join('/');
      // the database does not tell upper and lower case apart
      const id = path.toLowerCase();
      let node = nodes.get(id);
      if (node === undefined) {
        node = { id: nodes.size + 1, name: label(path, parts[length - 1] ?? ''), childCount: 0, namespace: path, count: 0 };
        nodes.set(id, node);
        const parent = parts.slice(0, length - 1).join('/').toLowerCase();
        children.set(parent, [...children.get(parent) ?? [], node]);
        const above = nodes.get(parent);
        if (above !== undefined) {
          above.childCount += 1;
        }
      }
      node.count += count;
    }
  }
  const rank = (node: AreaNode): number => {
    const index = FIRST_LEVEL.indexOf(node.namespace);
    return index >= 0 ? index : node.namespace === 'backend' ? FIRST_LEVEL.length + 1 : FIRST_LEVEL.length;
  };
  for (const [parent, items] of children) {
    items.sort((a, b) => (parent === '' ? rank(a) - rank(b) : 0) || a.name.localeCompare(b.name));
  }

  return children;
}

/** Line of the choice of shop and language, e.g. "Demoshop: Deutsch (Deutschland)" */
export function setTitle(set: SnippetSet): string {
  return `${set.shop}: ${set.language}`;
}

const PLACEHOLDER = /\{(?!\/|if\b|else|elseif\b|foreach|literal|assign)[^{}\s][^{}]*\}|%[a-zA-Z][a-zA-Z0-9_]*%|%[sd](?![a-zA-Z0-9])|\[\d+\]/g;

/** Placeholders the shop fills in, e.g. "{$sShopname}" or "%s" */
export function placeholders(text: string): string[] {
  return [...new Set(text.match(PLACEHOLDER) ?? [])];
}

export interface TextHint {
  code: 'placeholders' | 'quote' | 'lineBreak';
  names: string;
}

/**
 * What is allowed, but probably not meant: placeholders of the default text that are missing, and characters that can
 * break a page of the classic backend, whose texts are part of its scripts.
 */
export function textHints(namespace: string, text: string, reference: string | null): TextHint[] {
  if (text === '' || text === reference) {
    return [];
  }
  const hints: TextHint[] = [];
  const present = placeholders(text);
  const missing = placeholders(reference ?? '').filter((name) => !present.includes(name));
  if (missing.length > 0) {
    hints.push({ code: 'placeholders', names: missing.join(', ') });
  }
  if (/^backend(\/|$)/i.test(namespace)) {
    const quote = /(?<!\\)'/;
    if (quote.test(text) && !quote.test(reference ?? '')) {
      hints.push({ code: 'quote', names: '' });
    }
    if (text.includes('\n') && !(reference ?? '').includes('\n')) {
      hints.push({ code: 'lineBreak', names: '' });
    }
  }

  return hints;
}

export function hasHtml(text: string): boolean {
  return /<[a-z][^>]*>/i.test(text);
}

/** One text field: a snippet in one set. */
export interface TextEntry extends SnippetSetKey {
  namespace: string;
  name: string;
  /** Heading of the field */
  title: string;
  /** Text of the set, null without one */
  own: string | null;
  inherited: string | null;
  customized: boolean;
  changed: string;
  /** The base text: it cannot fall back to another one */
  base: boolean;
}

export function entryOfRow(row: SnippetText, set: SnippetSetKey, title: string, base: SnippetSetKey): TextEntry {
  return { ...set, namespace: row.namespace, name: row.name, title, own: row.own, inherited: row.inherited, customized: row.customized, changed: row.changed, base: sameSet(set, base) };
}

/**
 * Changed texts of a form; index: place in the form, to show errors at the right field. An emptied field goes back to the
 * default text, except for the base text, which may be empty.
 */
export function changedValues(entries: readonly TextEntry[], texts: readonly string[]): Array<{ index: number; value: SnippetValue }> {
  return entries.flatMap((entry, index) => {
    const text = texts[index] ?? '';
    if (text === (entry.own ?? '')) {
      return [];
    }
    return [{ index, value: { namespace: entry.namespace, name: entry.name, shopId: entry.shopId, localeId: entry.localeId, text: text === '' && !entry.base ? null : text, changed: entry.changed } }];
  });
}

/** Errors of an answer to PUT /v1/snippets/values by the place of the text in the request. */
export function valueErrors(problem: Problem): Map<number, { code: string; line: number | null; message: string | null }> {
  const result = new Map<number, { code: string; line: number | null; message: string | null }>();
  for (const error of problem.errors ?? []) {
    const index = /^items\.(\d+)\./.exec(error.field)?.[1];
    if (index !== undefined) {
      const detail = problem.templateErrors?.find((item) => item.field === error.field);
      result.set(Number(index), { code: error.code, line: detail?.line ?? null, message: detail?.message ?? null });
    }
  }
  return result;
}

export function exportPath(options: { format: 'csv' | 'xlsx'; sets: readonly string[]; namespace: string | null; customized: boolean }): string {
  const query = new URLSearchParams({ format: options.format });
  options.sets.forEach((set) => query.append('sets[]', set));
  if (options.namespace !== null) {
    query.set('namespace', options.namespace);
  }
  if (options.customized) {
    query.set('customized', '1');
  }

  return `/snippets/export?${query}`;
}

// Choices remembered in the browser

export function stored(key: string): string | null {
  try {
    return localStorage.getItem(`nuevo5.snippets.${key}`);
  } catch {
    return null;
  }
}

export function store(key: string, value: string): void {
  try {
    localStorage.setItem(`nuevo5.snippets.${key}`, value);
  } catch {
    // storage is full or forbidden: the choice holds until the page is left
  }
}
