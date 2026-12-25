// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Titles in the scripts of the shop theme are texts. The scripts run here without a page, see themeRangeSlider.test.ts.
import { describe, expect, it } from 'vitest';

const sources = import.meta.glob<string>([
  '../../themes/Frontend/Responsive/frontend/_public/src/js/jquery.image-zoom.js',
  '../../themes/Frontend/Responsive/frontend/_public/src/js/jquery.last-seen-products.js',
  '../../themes/Frontend/Responsive/frontend/_public/src/js/jquery.modal.js',
], { query: '?raw', import: 'default', eager: true });

type Plugin = Record<string, (...args: unknown[]) => unknown> & { [key: string]: unknown };
interface Element { tag: string; options: unknown }

/** Runs a script with a minimal jQuery and returns its plugin or, for the modal window, $.modal. */
function load(name: string): Plugin {
  const source = Object.entries(sources).find(([path]) => path.endsWith(name))?.[1] ?? '';
  let plugin: Plugin = {};
  const jQuery = Object.assign((tag: string, options: unknown): Element => ({ tag, options }), {
    plugin: (_name: string, definition: Plugin) => { plugin = definition; },
    isFunction: (value: unknown) => typeof value === 'function',
    publish: () => undefined,
    fn: {},
    modal: undefined as Plugin | undefined,
  });
  const page = {
    createDocumentFragment: () => { const nodes: unknown[] = []; return { nodes, appendChild: (node: unknown) => nodes.push(node) }; },
    createTextNode: (text: string) => ({ text }),
  };
  // eslint-disable-next-line @typescript-eslint/no-implied-eval
  new Function('jQuery', 'window', 'document', source)(jQuery, {}, page);

  return jQuery.modal ?? plugin;
}

// The theme is missing where only the backend is checked
describe.skipIf(Object.keys(sources).length === 0)('titles in the shop theme', () => {
  it('shows the title of the zoomed image as text', () => {
    const added: Element[] = [];
    const $title = { length: 1, empty: () => $title, append: (element: Element) => { added.push(element); return $title; }, stop: () => $title, fadeIn: () => $title, fadeOut: () => $title };
    const plugin = load('jquery.image-zoom.js');
    plugin.setImageTitle?.call({ ...plugin, opts: { showTitle: true }, $title, imageTitle: 'A < B & C' });
    expect(added).toEqual([{ tag: '<span>', options: { text: 'A < B & C' } }]);
  });

  it('keeps names of products seen last', () => {
    const plugin = load('jquery.last-seen-products.js');
    expect(plugin.getPlainText?.('Müller 5" x 3')).toBe('Müller 5" x 3');
    expect(plugin.getPlainText?.(null)).toBe('');
  });

  it('accepts texts, elements and functions as title of a modal window', () => {
    const modal = load('jquery.modal.js');
    const element = { nodeType: 1 };
    expect(modal.prepareTitle?.(element)).toBe(element);
    expect(modal.prepareTitle?.('Hinweis')).toMatchObject({ nodes: [{ text: 'Hinweis' }] });
    expect(modal.prepareTitle?.(7)).toMatchObject({ nodes: [{ text: '7' }] });
    expect(modal.prepareTitle?.(undefined)).toMatchObject({ nodes: [] });
  });
});
