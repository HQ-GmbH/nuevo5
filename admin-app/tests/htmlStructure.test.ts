// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { mediaImage, mediaTagPath, type MarkupNode, sameMarkup, styleDeclarations, unsupportedMarkup, withStyle } from '../src/html';
import { editorHtml } from '../src/htmlExtensions';

type Child = MarkupNode | string;
/** Element for the comparison, which needs no browser: el('p', 'text', el('b', 'x')) */
function el(name: string, ...content: Array<Child | { [attribute: string]: string }>): MarkupNode {
  const isNode = (item: unknown): item is MarkupNode => typeof item === 'object' && item !== null && 'nodeType' in item;
  const attributes = content.filter((item) => typeof item !== 'string' && !isNode(item)).flatMap((item) => Object.entries(item as Record<string, string>).map(([key, value]) => ({ name: key, value })));
  const childNodes = content.filter((item) => typeof item === 'string' || isNode(item)).map((item) => (typeof item === 'string' ? { nodeType: 3, nodeName: '#text', nodeValue: item, childNodes: [] } : item as MarkupNode));
  return { nodeType: 1, nodeName: name.toUpperCase(), nodeValue: null, childNodes, attributes };
}
const body = (...content: Child[]): MarkupNode => el('body', ...content);

describe('sameMarkup', () => {
  it('ignores differences that mean nothing', () => {
    expect(sameMarkup(body('Text'), body(el('p', 'Text')))).toBe(true);
    expect(sameMarkup(body(el('ul', '\n  ', el('li', 'a'), '\n')), body(el('ul', el('li', el('p', 'a')))))).toBe(true);
    expect(sameMarkup(body(el('p', el('b', el('i', 'x')))), body(el('p', el('em', el('strong', 'x')))))).toBe(true);
    expect(sameMarkup(body(el('p', 'a \n b ')), body(el('p', 'a b')))).toBe(true);
    expect(sameMarkup(body(el('p', { style: 'text-align:center' }, 'a')), body(el('p', { style: 'text-align: center;' }, 'a')))).toBe(true);
    expect(sameMarkup(body(el('td', { colspan: '1' })), body(el('td', el('p'))))).toBe(true);
  });

  it('finds lost elements, attributes, marks and text', () => {
    expect(sameMarkup(body(el('div', el('p', 'a'))), body(el('p', 'a')))).toBe(false);
    expect(sameMarkup(body(el('p', { class: 'x' }, 'a')), body(el('p', 'a')))).toBe(false);
    expect(sameMarkup(body(el('p', el('code', el('b', 'a')))), body(el('p', el('code', 'a'))))).toBe(false);
    expect(sameMarkup(body(el('p', 'a', el('br'), 'b')), body(el('p', 'ab')))).toBe(false);
    expect(sameMarkup(body(el('p', 'a\u00a0b')), body(el('p', 'a b')))).toBe(false);
    expect(sameMarkup(body(el('div', 'a')), body(el('div', el('p', 'a'))))).toBe(false);
    expect(sameMarkup(body(el('pre', 'a  b')), body(el('pre', el('code', 'a b'))))).toBe(false);
  });
});

describe('pictures and styles', () => {
  it('stores pictures like the classic backend', () => {
    const image = mediaImage('media/image/a.jpg', '1f');
    expect(image).toEqual({ src: "{media path='media/image/a.jpg'}", 'data-src': 'media/image/a.jpg', class: 'tinymce-editor-image tinymce-editor-image-1f', id: 'tinymce-editor-image-1f' });
    expect(mediaTagPath(image.src)).toBe('media/image/a.jpg');
    expect(unsupportedMarkup(`<p><img id="${image.id}" class="${image.class}" src="${image.src}" data-src="${image['data-src']}" alt="x"></p>`)).toEqual([]);
  });

  it('accepts no scheme that could run code as source', () => {
    expect(mediaTagPath("{media path='media/a.jpg'}{$x}")).toBeNull();
    for (const src of ['javascript:alert(1)', 'data:image/svg+xml,x', 'mailto:a@example.org']) {
      expect(unsupportedMarkup(`<img src="${src}">`), src).toEqual(['src (img)']);
    }
    expect(unsupportedMarkup('<img src="/a.png" onerror="x()">')).toEqual(['onerror (img)']);
  });

  it('keeps font sizes and the alignment of rows, as in the footer of documents', () => {
    expect(unsupportedMarkup('<table width="100%" border="0"><tbody><tr valign="top"><td style="width: 25%;"><p><span style="font-size: xx-small;">Demo GmbH<br /></span></p></td></tr></tbody></table>')).toEqual([]);
    expect(unsupportedMarkup('<span style="font-size: 9px; color: red;">x</span>')).toEqual(['style (span)']);
  });

  it('keeps only styles the browser gives back unchanged', () => {
    expect([...styleDeclarations('text-align: Center; width:50%')!]).toEqual([['text-align', 'center'], ['width', '50%']]);
    expect(styleDeclarations('color: red')).toBeNull();
    expect(styleDeclarations('width: url(x)')).toBeNull();
    expect(withStyle('width: 50%;', 'text-align', 'right')).toBe('width: 50%; text-align: right;');
    expect(withStyle('text-align: right', 'text-align', null)).toBeNull();
  });
});

describe('editorHtml', () => {
  it('stores nothing for an empty text, but keeps a place without text', () => {
    const editor = (html: string) => ({ isEmpty: true, getHTML: () => html });
    expect(editorHtml(editor('<p></p>'))).toBe('');
    expect(editorHtml(editor('<p></p><div id="map"></div>'))).toBe('<p></p><div id="map"></div>');
  });
});
