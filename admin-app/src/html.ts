// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception

// HTML fields (C2e): decides whether a stored value can be opened in the visual editor without losing
// markup. The editor only knows the elements below; anything else (iframe, script, event attributes,
// comments …) would be dropped, so such values are edited as source code only. unsupportedMarkup() works on
// the text and never parses the value into a document; sameMarkup() then compares the value with what the
// editor makes of it, for elements that are allowed but nested in a way the editor does not know.

const BLOCK = ['class', 'id', 'style'] as const;

/** Elements the visual editor keeps, with the attributes it keeps on them (style: only STYLE_PROPERTIES). */
export const EDITOR_MARKUP: Readonly<Record<string, readonly string[]>> = {
  p: BLOCK, h1: BLOCK, h2: BLOCK, h3: BLOCK, h4: BLOCK, h5: BLOCK, h6: BLOCK, div: BLOCK,
  ul: ['class', 'id'], ol: ['class', 'id', 'start'], li: ['class', 'id'], blockquote: ['class', 'id'],
  br: [], strong: [], b: [], em: [], i: [], u: [], s: [], strike: [], del: [], code: [], pre: [], hr: [],
  a: ['href', 'target', 'rel', 'title', 'class'],
  span: ['class', 'id', 'lang', 'style'],
  img: ['src', 'alt', 'title', 'width', 'height', 'class', 'id', 'data-src', 'style'],
  table: ['class', 'id', 'style', 'border', 'cellpadding', 'cellspacing', 'width'],
  tbody: [], tr: ['class', 'id', 'valign'],
  td: ['class', 'id', 'style', 'colspan', 'rowspan', 'width'],
  th: ['class', 'id', 'style', 'colspan', 'rowspan', 'width', 'scope'],
};

/** Style properties the editor keeps; colours and shorthands are left out, because browsers rewrite their values. */
const STYLE_PROPERTIES = ['text-align', 'vertical-align', 'width', 'height', 'float', 'font-size'];

/** Declarations of a style attribute, null if it contains something the editor does not keep. */
export function styleDeclarations(style: string): Map<string, string> | null {
  const result = new Map<string, string>();
  for (const part of style.split(';')) {
    if (part.trim() === '') {
      continue;
    }
    const [name = '', value = '', ...rest] = part.split(':').map((item) => item.trim().toLowerCase());
    if (rest.length > 0 || !STYLE_PROPERTIES.includes(name) || !/^[a-z0-9.%-]+$/.test(value)) {
      return null;
    }
    result.set(name, value);
  }

  return result;
}

/** Style attribute with a property set or (null) removed; null if nothing is left. */
export function withStyle(style: string | null, name: string, value: string | null): string | null {
  const declarations = styleDeclarations(style ?? '') ?? new Map<string, string>();
  declarations.delete(name);
  if (value !== null) {
    declarations.set(name, value);
  }

  return declarations.size === 0 ? null : [...declarations].map(([property, text]) => `${property}: ${text};`).join(' ');
}

const MEDIA_TAG = /^\{media path=(['"])(media\/[^'"{}<>\\]+)\1\}$/;

/** Path of a file in the template tag the shop resolves, e.g. "media/image/a.jpg"; null for another address. */
export function mediaTagPath(src: string): string | null {
  return MEDIA_TAG.exec(src.trim())?.[2] ?? null;
}

/**
 * Attributes of a picture of the media manager as the editor of the classic backend stores them, so both editors can
 * open the text. $id: unique within the text.
 */
export function mediaImage(path: string, id: string): { src: string; 'data-src': string; class: string; id: string } {
  const name = `tinymce-editor-image-${id}`;

  return { src: `{media path='${path}'}`, 'data-src': path, class: `tinymce-editor-image ${name}`, id: name };
}

function allowedSource(src: string): boolean {
  return mediaTagPath(src) !== null || (allowedLink(src) && !/^(mailto|tel):/i.test(src));
}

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
      if (!allowed.includes(attributeName) || (attributeName === 'href' && !allowedLink(value))
        || (attributeName === 'src' && !allowedSource(value)) || (attributeName === 'style' && styleDeclarations(value) === null)) {
        found.add(`${attributeName} (${name})`);
      }
    }
  }
  // a "<" that does not start a tag the pattern understood
  const text = html.replace(/<!--[\s\S]*?-->/g, '').replace(TAG, '');
  if (/<[A-Za-z/]/.test(text)) {
    found.add('<…>');
  }
  // the editor would write &gt; and &amp; into a template tag such as {if $a > 1 && $b}
  if (/\{[^{}\s](?:[^{}]*[<>]|[^{}]*&(?!(?:#?\w+);))[^{}]*\}/.test(text)) {
    found.add('{…}');
  }
  // the browser moves text between the rows and cells, e.g. {foreach}, in front of the table
  if (/(?:<(?:table|tbody|tr)\b[^<>]*>|<\/(?:tbody|tr|td|th)\s*>)\s*[^<\s]/i.test(html)) {
    found.add('{…} (table)');
  }

  return [...found];
}

/** Undoes the escaping of the editor inside template tags: {if $a > 1 && $b} stays as it was typed. */
export function plainTemplateTags(html: string): string {
  return html.replace(/\{[^{}\s<>][^{}<>]*\}/g, (tag) => tag.replace(/&nbsp;|\u00a0/g, ' ').replace(/&gt;/g, '>').replace(/&lt;(?=[\s=])/g, '<').replace(/&amp;&amp;/g, '&&'));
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

/** What sameMarkup() needs of a DOM node, so it can be tested without a browser. */
export interface MarkupNode {
  nodeType: number;
  nodeName: string;
  nodeValue: string | null;
  childNodes: ArrayLike<MarkupNode>;
  attributes?: ArrayLike<{ name: string; value: string }>;
}

const TEXT_BLOCKS = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre'];
const CONTAINERS = ['ul', 'ol', 'li', 'blockquote', 'div', 'table', 'tbody', 'tr', 'td', 'th'];
/** Text directly in these is the same as one paragraph in them. */
const IMPLIED_PARAGRAPH = ['#root', 'li', 'blockquote', 'td', 'th'];
const SAME_ELEMENT: Readonly<Record<string, string>> = { b: 'strong', i: 'em', strike: 's', del: 's' };
/** Attributes that say nothing: the editor leaves them out. */
const DEFAULTS: Readonly<Record<string, string>> = { start: '1', colspan: '1', rowspan: '1', class: '', id: '', style: '' };

function attributeText(node: MarkupNode): string {
  return Array.from(node.attributes ?? [])
    .map(({ name, value }) => [name.toLowerCase(), name.toLowerCase() === 'style' ? [...(styleDeclarations(value) ?? [])].map((part) => part.join(':')).sort().join(';') : value])
    .filter(([name = '', value]) => DEFAULTS[name] !== value)
    .map(([name, value]) => `${name}=${JSON.stringify(value)}`)
    .sort()
    .join(' ');
}

/** Structure and text of a document as a list; differences without meaning (order of nested marks, line breaks) are gone. */
function describe(root: MarkupNode): string[] {
  const result: string[] = [];
  let run: Array<{ text: string; marks: string }> = [];

  const flush = (container: string): void => {
    const keep = container === 'pre';
    let parts = run;
    run = [];
    if (!keep) {
      parts = parts.map((part) => ({ ...part, text: part.text.replace(/[ \t\r\n\f]+/g, ' ') }));
      // spaces at the edges of a block, around line breaks and after another space are not shown
      parts = parts.map((part, index) => {
        const before = parts.slice(0, index).map((item) => item.text).join('');
        const start = before === '' || before.endsWith(' ') || before.endsWith('\n');
        const end = index === parts.length - 1 || parts[index + 1]!.text === '\n';
        const text = part.text === '\n' ? part.text : start ? part.text.replace(/^ /, '') : part.text;
        return { ...part, text: end && text !== '\n' ? text.replace(/ $/, '') : text };
      }).filter((part) => part.text !== '');
    }
    const merged: typeof parts = [];
    for (const part of parts) {
      const last = merged.at(-1);
      if (last && last.marks === part.marks) {
        last.text += part.text;
      } else {
        merged.push({ ...part });
      }
    }
    if (merged.length === 0) {
      return;
    }
    const texts = merged.map((part) => `${part.marks}|${part.text}`);
    result.push(...(IMPLIED_PARAGRAPH.includes(container) ? ['<p>', ...texts, '</p>'] : texts));
  };

  const walk = (node: MarkupNode, container: string, marks: readonly string[]): void => {
    for (const child of Array.from(node.childNodes)) {
      const name = SAME_ELEMENT[child.nodeName.toLowerCase()] ?? child.nodeName.toLowerCase();
      const markText = [...new Set(marks)].sort().join(',');
      if (child.nodeType === 3) {
        run.push({ text: child.nodeValue ?? '', marks: markText });
      } else if (child.nodeType !== 1) {
        result.push(`#${child.nodeType}`);
      } else if (name === 'br') {
        run.push({ text: '\n', marks: '' });
      } else if (name === 'img') {
        run.push({ text: `<img ${attributeText(child)}>`, marks: markText });
      } else if (TEXT_BLOCKS.includes(name) || CONTAINERS.includes(name) || name === 'hr') {
        flush(container);
        const attributes = attributeText(child);
        result.push(attributes === '' ? `<${name}>` : `<${name} ${attributes}>`);
        const length = result.length;
        walk(child, name, marks);
        flush(name);
        if (result.length === length && IMPLIED_PARAGRAPH.includes(name)) {
          result.push('<p>', '</p>');
        }
        result.push(`</${name}>`);
      } else {
        const attributes = attributeText(child);
        // <pre> and <pre><code> are the same for the editor
        walk(child, container, container === 'pre' && name === 'code' && attributes === '' ? marks : [...marks, attributes === '' ? name : `${name} ${attributes}`]);
      }
    }
  };
  walk(root, '#root', []);
  flush('#root');

  return result;
}

/** Whether two documents show the same with the same markup, e.g. a value and what the editor makes of it. */
export function sameMarkup(a: MarkupNode, b: MarkupNode): boolean {
  const first = describe(a);
  const second = describe(b);

  return first.length === second.length && first.every((item, index) => item === second[index]);
}
