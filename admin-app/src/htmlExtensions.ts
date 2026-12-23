// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Extensions of the HTML editor (HtmlEditor.vue), written with the packages the editor has anyway: pictures of the media
// manager, tables (prosemirror-tables comes with @tiptap/pm), div, span and the attributes class, id and style.
// Only loaded with the editor. What is kept here must match EDITOR_MARKUP in html.ts.
import { type Attributes, type Editor, Extension, type Extensions, Mark, mergeAttributes, Node } from '@tiptap/core';
import { goToNextCell, tableEditing } from '@tiptap/pm/tables';
import StarterKit from '@tiptap/starter-kit';
import { allowedLink, mediaTagPath, plainTemplateTags, styleDeclarations } from './html';

/** Attributes taken over as they are; missing ones stay missing. */
function plain(...names: string[]): Attributes {
  return Object.fromEntries(names.map((name) => [name, {
    default: null,
    parseHTML: (element: HTMLElement) => element.getAttribute(name),
    renderHTML: (attributes: Record<string, unknown>) => (attributes[name] === null || attributes[name] === undefined ? {} : { [name]: attributes[name] }),
  }]));
}

const style: Attributes = {
  style: {
    ...plain('style').style,
    // read as text: the browser may drop styles of a parsed document
    parseHTML: (element: HTMLElement) => {
      const text = element.getAttribute('style');
      return text !== null && styleDeclarations(text)?.size ? text : null;
    },
  },
};

const KeepAttributes = Extension.create({
  name: 'keepAttributes',
  addGlobalAttributes() {
    return [
      // a new paragraph after Enter does not get the id a second time
      { types: ['paragraph', 'heading', 'bulletList', 'orderedList', 'listItem', 'blockquote'], attributes: { ...plain('class', 'id'), id: { ...plain('id').id, keepOnSplit: false } } },
      { types: ['paragraph', 'heading'], attributes: style },
    ];
  },
});

function hasBlocks(element: HTMLElement): boolean {
  return Array.from(element.children).some((child) => /^(P|H[1-6]|UL|OL|BLOCKQUOTE|PRE|HR|DIV|TABLE)$/.test(child.tagName));
}

/** <div> with paragraphs, lists … in it */
const DivBlock = Node.create({
  name: 'divBlock',
  group: 'block',
  content: 'block+',
  defining: true,
  addAttributes: () => ({ ...plain('class', 'id'), ...style }),
  parseHTML: () => [{ tag: 'div', getAttrs: (element) => (hasBlocks(element) ? null : false) }],
  renderHTML: ({ HTMLAttributes }) => ['div', HTMLAttributes, 0],
});

/** <div> with only text in it; as DivBlock it would get a paragraph */
const DivText = Node.create({
  name: 'divText',
  group: 'block',
  content: 'inline*',
  addAttributes: () => ({ ...plain('class', 'id'), id: { ...plain('id').id, keepOnSplit: false }, ...style }),
  parseHTML: () => [{ tag: 'div', getAttrs: (element) => (hasBlocks(element) ? false : null) }],
  renderHTML: ({ HTMLAttributes }) => ['div', HTMLAttributes, 0],
});

const Span = Mark.create({
  name: 'span',
  excludes: '',
  addAttributes: () => ({ ...plain('class', 'id', 'lang'), ...style }),
  parseHTML: () => [{ tag: 'span' }],
  renderHTML: ({ HTMLAttributes }) => ['span', HTMLAttributes, 0],
});

export interface ImageOptions {
  /** Address to show for a stored src, null if the page cannot show it */
  resolve: (src: string) => Promise<string | null>;
}

/** The stored src is often a template tag of the shop, so the editor shows another address than it stores. */
export const EditorImage = Node.create<ImageOptions>({
  name: 'image',
  group: 'inline',
  inline: true,
  draggable: true,
  addOptions: () => ({ resolve: () => Promise.resolve(null) }),
  addAttributes: () => ({ ...plain('src', 'alt', 'title', 'width', 'height', 'class', 'id', 'data-src'), ...style }),
  parseHTML: () => [{ tag: 'img[src]' }],
  renderHTML: ({ HTMLAttributes }) => ['img', HTMLAttributes],
  addNodeView() {
    return ({ node }) => {
      const dom = document.createElement('span');
      dom.className = 'html-editor__image';
      const { src, alt, width, height, 'data-src': path } = node.attrs as Record<string, string | null>;
      const missing = (): void => {
        dom.textContent = alt || mediaTagPath(src ?? '') || path || src || '';
        dom.classList.add('html-editor__image--missing');
      };
      void this.options.resolve(src ?? '').then((address) => {
        if (address === null) {
          missing();
          return;
        }
        const image = document.createElement('img');
        image.alt = alt ?? '';
        if (width) {
          image.setAttribute('width', width);
        }
        if (height) {
          image.setAttribute('height', height);
        }
        image.addEventListener('error', missing);
        image.src = address;
        dom.replaceChildren(image);
      }, missing);

      return { dom };
    };
  },
});

const cellAttributes = (...names: string[]): Attributes => ({
  ...plain('class', 'id', 'width', ...names),
  ...style,
  ...Object.fromEntries(['colspan', 'rowspan'].map((name) => [name, {
    default: 1,
    parseHTML: (element: HTMLElement) => Math.max(1, Number.parseInt(element.getAttribute(name) ?? '1', 10) || 1),
    renderHTML: (attributes: Record<string, unknown>) => (attributes[name] === 1 ? {} : { [name]: attributes[name] }),
  }])),
  // needed by prosemirror-tables, never stored
  colwidth: { default: null, parseHTML: () => null, renderHTML: () => ({}) },
});

const TABLE_ROLES: Readonly<Record<string, string>> = { table: 'table', tableRow: 'row', tableCell: 'cell', tableHeader: 'header_cell' };

const Table = Node.create({
  name: 'table',
  group: 'block',
  content: 'tableRow+',
  isolating: true,
  extendNodeSchema: (extension) => (TABLE_ROLES[extension.name] ? { tableRole: TABLE_ROLES[extension.name] } : {}),
  addAttributes: () => ({ ...plain('class', 'id', 'border', 'cellpadding', 'cellspacing', 'width'), ...style }),
  parseHTML: () => [{ tag: 'table' }],
  renderHTML: ({ HTMLAttributes }) => ['table', HTMLAttributes, ['tbody', 0]],
  addProseMirrorPlugins: () => [tableEditing()],
  addKeyboardShortcuts() {
    // in the last and the first cell Tab leaves the editor, so the keyboard is not trapped in the table
    return {
      Tab: () => goToNextCell(1)(this.editor.state, this.editor.view.dispatch),
      'Shift-Tab': () => goToNextCell(-1)(this.editor.state, this.editor.view.dispatch),
    };
  },
});

const TableRow = Node.create({
  name: 'tableRow',
  content: '(tableCell | tableHeader)*',
  addAttributes: () => plain('class', 'id', 'valign'),
  parseHTML: () => [{ tag: 'tr' }],
  renderHTML: ({ HTMLAttributes }) => ['tr', HTMLAttributes, 0],
});

const TableCell = Node.create({
  name: 'tableCell',
  content: 'block+',
  isolating: true,
  addAttributes: () => cellAttributes(),
  parseHTML: () => [{ tag: 'td' }],
  renderHTML: ({ HTMLAttributes }) => ['td', mergeAttributes(HTMLAttributes), 0],
});

const TableHeader = Node.create({
  name: 'tableHeader',
  content: 'block+',
  isolating: true,
  addAttributes: () => cellAttributes('scope'),
  parseHTML: () => [{ tag: 'th' }],
  renderHTML: ({ HTMLAttributes }) => ['th', mergeAttributes(HTMLAttributes), 0],
});

export function editorExtensions(resolveImage: ImageOptions['resolve']): Extensions {
  return [
    StarterKit.configure({
      // no empty paragraph appended after lists or quotes: it would end up in the stored value
      trailingNode: false,
      link: {
        openOnClick: false,
        autolink: false,
        linkOnPaste: false,
        // keep links as they are: no target, rel or class added
        HTMLAttributes: { target: null, rel: null, class: null },
        isAllowedUri: (url: string) => allowedLink(url),
      },
    }),
    KeepAttributes, DivBlock, DivText, Span, EditorImage.configure({ resolve: resolveImage }), Table, TableRow, TableCell, TableHeader,
  ];
}

/**
 * The editor always puts a paragraph into list items and table cells. A single one without attributes is taken out
 * again: it would get the margins of a paragraph in the shop.
 */
export function tidyHtml(html: string): string {
  if (!/<(li|td|th)\b/i.test(html)) {
    return html;
  }
  const { body } = new DOMParser().parseFromString(html, 'text/html');
  for (const container of body.querySelectorAll('li, td, th')) {
    const [first, ...rest] = Array.from(container.children);
    if (first?.tagName === 'P' && first.attributes.length === 0 && rest.every((child) => child.tagName === 'UL' || child.tagName === 'OL')) {
      first.replaceWith(...Array.from(first.childNodes));
    }
  }

  return body.innerHTML;
}

/** Content of a new table for insertContent(). */
export function tableContent(rows: number, columns: number, header: boolean): object {
  return {
    type: 'table',
    content: Array.from({ length: rows }, (_row, row) => ({
      type: 'tableRow',
      content: Array.from({ length: columns }, () => (header && row === 0
        ? { type: 'tableHeader', attrs: { scope: 'col' }, content: [{ type: 'paragraph' }] }
        : { type: 'tableCell', content: [{ type: 'paragraph' }] })),
    })),
  };
}

/** Text of the editor as it is stored. A table or <div> without text (e.g. a place for a script) is not "empty". */
export function editorHtml(editor: Pick<Editor, 'isEmpty' | 'getHTML'>): string {
  const html = editor.getHTML();

  return editor.isEmpty && !/<(?:table|div)\b/.test(html) ? '' : plainTemplateTags(tidyHtml(html));
}
