// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception

// HTML fields (C2e): decides whether a stored value can be opened in the visual editor without losing
// markup. The editor only knows the elements below; anything else (div, span, img, script, style or
// class attributes, comments …) would be dropped, so such values are edited as source code only.
// The check works on the text and never parses the value into a document.

/** Elements the visual editor keeps, with the attributes it keeps on them. */
export const EDITOR_MARKUP: Readonly<Record<string, readonly string[]>> = {
  p: [], br: [], strong: [], b: [], em: [], i: [], u: [], s: [], strike: [], del: [],
  h1: [], h2: [], h3: [], h4: [], h5: [], h6: [],
  ul: [], ol: ['start'], li: [], blockquote: [], code: [], pre: [], hr: [],
  a: ['href', 'target', 'rel'],
};

const TAG = /<\s*(\/?)\s*([A-Za-z][A-Za-z0-9-]*)((?:[^>"']|"[^"]*"|'[^']*')*)>/g;
const ATTRIBUTE = /([^\s=/>"']+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>"']+)))?/g;

/**
 * Markup in the value the visual editor cannot keep, e.g. ["<div>", "class (p)", "<!-- -->"]; empty if
 * the value can be edited visually. Unusual syntax (a lone "<", comments, CDATA, doctype) counts as
 * not supported, so in case of doubt the field stays in source mode.
 */
export function unsupportedMarkup(html: string): string[] {
  const found = new Set<string>();
  if (/<!--/.test(html)) {
    found.add('<!-- -->');
  }
  if (/<[!?]/.test(html.replace(/<!--[\s\S]*?-->/g, ''))) {
    found.add('<!…>');
  }
  for (const match of html.matchAll(TAG)) {
    const [, closing = '', rawName = '', attributes = ''] = match;
    const name = rawName.toLowerCase();
    const allowed = EDITOR_MARKUP[name];
    if (allowed === undefined) {
      found.add(`<${name}>`);
      continue;
    }
    if (closing) {
      continue;
    }
    for (const attribute of attributes.replace(/\/\s*$/, '').matchAll(ATTRIBUTE)) {
      const attributeName = (attribute[1] ?? '').toLowerCase();
      const value = decodeEntities(attribute[2] ?? attribute[3] ?? attribute[4] ?? '');
      if (!allowed.includes(attributeName) || (attributeName === 'href' && !allowedLink(value))) {
        found.add(`${attributeName} (${name})`);
      }
    }
  }
  // a "<" that does not start a tag the pattern understood
  const text = html.replace(/<!--[\s\S]*?-->/g, '').replace(TAG, '');
  if (/<[A-Za-z/]/.test(text)) {
    found.add('<…>');
  }

  return [...found];
}

/** Link targets the editor accepts: web, mail and phone links and paths within the shop. */
export function allowedLink(href: string): boolean {
  const value = href.trim();
  if (value === '' || /[\s\u0000-\u001f\u007f<>"]/.test(value)) {
    return false;
  }
  if (/^(https?:\/\/|mailto:|tel:)/i.test(value)) {
    return true;
  }
  // relative: "/path", "path", "#anchor", "?query" – but nothing with its own scheme ("javascript:")
  return !/^[A-Za-z][A-Za-z0-9+.-]*:/.test(value) && !value.startsWith('//');
}

/** Decodes the character references a browser would decode in an attribute value. */
function decodeEntities(value: string): string {
  return value.replace(/&(#x[0-9a-f]+|#[0-9]+|[a-z]+);?/gi, (entity, code: string) => {
    if (code[0] === '#') {
      const point = code[1] === 'x' || code[1] === 'X' ? parseInt(code.slice(2), 16) : parseInt(code.slice(1), 10);
      return point > 0 && point <= 0x10ffff ? String.fromCodePoint(point) : '\uFFFD';
    }
    const named: Record<string, string> = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", colon: ':', tab: '\t', newline: '\n' };
    return named[code.toLowerCase()] ?? entity;
  });
}
