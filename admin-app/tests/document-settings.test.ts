// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, type ComponentInternalInstance, createRenderer, h, nextTick, reactive, ssrContextKey } from 'vue';
import type { AdminApiClient } from '../src/api/client';
import type { TranslationData } from '../src/api/types/common';
import type { DocumentPreview as Preview, DocumentType } from '../src/api/types/document-settings';
import DocumentPreview from '../src/features/document-settings/DocumentPreview.vue';
import {
  areaOf, AREAS, areasOfErrors, elementOfField, foreignRange, logoHtml, logoOf, pageCount, paperDocument, previewTranslation, previewValues, sharedWith, suggestedKey,
  translationBody, translationState, typeBody, typeState, wholeNumber,
} from '../src/features/document-settings/documentTypes';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { MODULES } from '../src/modules';
import { useSessionStore } from '../src/stores/session';

// Elements of the core (engine/Nuevo5/Components/Document/DocumentTypes.php)
const CORE = [
  'Body', 'Logo', 'Header_Recipient', 'Header', 'Header_Sender', 'Header_Box_Left', 'Header_Box_Right', 'Header_Box_Bottom', 'Content', 'Td', 'Td_Name',
  'Td_Line', 'Td_Head', 'Footer', 'Content_Amount', 'Content_Info',
];

const type: DocumentType = {
  id: 1, name: 'Rechnung', key: 'invoice', numbers: 'doc_0', template: 'index.tpl', left: 25, right: 10, top: 20, bottom: 20, pageBreak: 10,
  elements: [{ name: 'Logo', value: '', style: 'height: 20mm;', standard: true }, { name: 'Footer', value: '<p>a</p>', style: '', standard: true }],
  delivered: true, documentCount: 0, deletable: false, keyEditable: false, sharesInvoiceNumber: false, changed: 'x',
};

describe('areas of a document', () => {
  it('has every element of the core exactly once, and those of plugins in "other"', () => {
    const elements = Object.values(AREAS).flatMap(({ text, layout }) => [...(text === null ? [] : [text]), ...layout]);
    expect([...elements].sort()).toEqual([...CORE].sort());
    expect(areaOf('Header_Box_Right')).toBe('company');
    expect(areaOf('Td_Name')).toBe('positions');
    expect(areaOf('My_Plugin')).toBe('other');
  });

  it('names the areas of errors', () => {
    expect(elementOfField('values.elements.My.Box.value')).toEqual({ element: 'My.Box', part: 'value' });
    expect(elementOfField('template')).toBeNull();
    expect(areasOfErrors({ errors: [{ field: 'elements.Footer.style', code: 'invalid' }, { field: 'values.left', code: 'max' }, { field: 'name', code: 'required' }] })).toEqual(['general', 'page', 'footer']);
  });

  it('opens from the basic settings', () => {
    expect(MODULES.find(({ name }) => name === 'document-settings')?.settingsPages).toEqual([{ form: 'Document', route: 'document-types' }]);
  });
});

describe('what is sent', () => {
  it('has only the changed fields and elements', () => {
    const stored = typeState(type);
    const edit = typeState(type);
    expect(typeBody(stored, edit)).toEqual({});
    edit.left = '25';
    edit.top = '15';
    edit.elements.Footer!.value = '<p>b</p>';
    expect(typeBody(stored, edit)).toEqual({ top: 15, elements: { Footer: { value: '<p>b</p>' } } });
  });

  it('keeps half typed input away from the preview', () => {
    const edit = typeState(type);
    edit.left = '';
    edit.name = ' ';
    edit.pageBreak = '1.5';
    const body = typeBody(typeState(type), edit);
    expect(body).toEqual({ left: null, name: ' ', pageBreak: null });
    expect(previewValues(body)).toEqual({});
    expect(wholeNumber('-3')).toBeNull();
  });

  it('sends texts of a shop, and null for the text of the default shop', () => {
    const value = (own: string | null) => ({ original: 'x', fallback: null, value: own });
    const stored = translationState({ changed: null, shopId: 2, canSave: true, attributes: {}, values: { name: value('Invoice'), Footer_Value: value(null), Logo_Value: value('l') } } as TranslationData);
    expect(translationBody(stored, { ...stored })).toEqual({});
    const body = translationBody(stored, { ...stored, name: '', Footer_Value: 'New', Logo_Value: null });
    expect(body).toEqual({ name: null, Footer_Value: 'New', Logo_Value: null });
    expect(previewTranslation(body)).toEqual({ Footer_Value: 'New', Logo_Value: null });
    // switched on, but nothing typed
    expect(translationBody(stored, { ...stored, Footer_Value: '' })).toEqual({});
  });
});

describe('new document type', () => {
  it('suggests a technical name the server accepts', () => {
    expect(suggestedKey('Proforma-Rechnung für B2B')).toBe('proforma_rechnung_fuer_b2b');
    expect(suggestedKey('2. Mahnung!')).toBe('mahnung');
    expect(suggestedKey('été')).toBe('ete');
    expect(suggestedKey('x'.repeat(100))).toHaveLength(64);
  });

  it('warns about types with the same number range', () => {
    const ranges = [{ name: 'doc_0', description: '', next: 1, kind: 'documents', usedBy: [{ id: 1, name: 'Rechnung' }, { id: 4, name: 'Storno' }] }];
    expect(sharedWith(ranges, 'doc_0', 1)).toEqual(['Storno']);
    expect(sharedWith(ranges, 'doc_9', null)).toEqual([]);
    expect(foreignRange(ranges, 'doc_0')).toBeNull();
    expect(foreignRange([{ name: 'invoice', description: 'Bestellungen', next: 1, kind: 'orders', usedBy: [] }], 'invoice')).toBe('orders');
    expect(foreignRange(ranges, null)).toBeNull();
  });
});

describe('logo', () => {
  it('reads what it writes', () => {
    const logo = { path: 'media/image/logo.png', height: 22 };
    expect(logoOf(logoHtml(logo))).toEqual(logo);
    expect(logoHtml({ path: null, height: 10 })).toBe('');
    expect(logoOf('  ')).toMatchObject({ path: null });
    expect(logoHtml({ path: 'media/image/logo.png', height: 500 })).toContain('height: 80mm;');
  });

  it('leaves everything else to the text editor', () => {
    const html = logoHtml({ path: 'media/image/logo.png', height: 22 });
    for (const text of ['<p>Firma</p>', `${html}<p>x</p>`, '<p><img src="https://example.org/a.png" alt="" style="height: 15mm;" /></p>', html.replace('alt=""', 'alt="Firma"')]) {
      expect(logoOf(text), text).toBeNull();
    }
  });
});

describe('paper of the preview', () => {
  const html = '<html><head><style>body{font-size:11px}</style></head><body class="a"><div id="footer">1</div><pagebreak /><div id="footer">2</div></body></html>';

  it('puts every page on a sheet with the margins, without losing the document', () => {
    const paper = paperDocument(html, { left: 25, right: 10, top: 20, bottom: 15 }, 0.5, 'footer');
    expect(pageCount(html)).toBe(2);
    expect(paper.match(/class="n5-sheet"/g)).toHaveLength(2);
    expect(paper).toContain('padding:20mm 10mm 15mm 25mm');
    expect(paper).toContain('#footer{outline');
    expect(paper).not.toContain('<pagebreak');
    expect(paper.startsWith('<html><head><style>body{font-size:11px}</style></head><body class="a"><style>')).toBe(true);
    expect(paper.endsWith('</body></html>')).toBe(true);
  });

  it('lets boxes grow as in the PDF, but keeps the height of pictures', () => {
    const paper = paperDocument('<html><head><style>#a{line-height:1;height: 10mm}</style></head><body><img style="height: 15mm;"></body></html>', { left: 0, right: 0, top: 0, bottom: 0 }, 1, null);
    expect(paper).toContain('#a{line-height:1;min-height: 10mm}');
    expect(paper).toContain('<img style="height: 15mm;">');
  });

  it('also shows a template without body', () => {
    const paper = paperDocument('<p>x</p>', { left: 0, right: 0, top: 0, bottom: 0 }, 1, 'general');
    expect(paper).toContain('<div class="n5-area"><p>x</p></div>');
    expect(paper).not.toContain('outline');
  });
});

/** Shows nothing */
const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined,
  insert: () => undefined, remove: () => undefined, parentNode: element, nextSibling: () => null, patchProp: () => undefined,
});

function mount<T>(component: Component, props: Record<string, unknown>): { state: T; unmount: () => void } {
  let instance: ComponentInternalInstance | null = null;
  const app = createApp({ render: () => h(component, { ...props, onVnodeMounted: (node: { component: ComponentInternalInstance | null }) => { instance = node.component; } }) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(i18n).mount(element());

  return { state: (instance as unknown as { setupState: T }).setupState, unmount: () => app.unmount() };
}

describe('requests of the preview', () => {
  beforeEach(async () => {
    vi.useFakeTimers();
    vi.stubGlobal('ResizeObserver', class {
      observe(): void {}
      disconnect(): void {}
    });
    vi.stubGlobal('document', { querySelector: () => null });
    vi.stubGlobal('window', { location: { origin: 'https://shop.example' } });
    setActivePinia(createPinia());
    i18n.global.locale.value = 'de';
    await loadSharedMessages();
    await loadModuleMessages('document-settings');
  });
  afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
  });

  it('reads the stored document, sends unsaved input after a pause, and keeps the last good preview', async () => {
    const answer: Preview = { shopId: 1, html: '<body>good</body>', error: null, margins: { left: 1, right: 1, top: 1, bottom: 1 }, hiddenSettings: [], unavailableImages: [], translatedFields: [] };
    const broken: Preview = { ...answer, html: null, error: { field: 'elements.Footer.value', code: 'syntax', line: 2, message: 'x' } };
    const request = vi.fn().mockResolvedValueOnce(answer).mockResolvedValue(broken);
    vi.spyOn(useSessionStore(), 'api').mockReturnValue({ request } as unknown as AdminApiClient);
    const props = reactive({ typeId: 1, shopId: 3, values: {}, translation: {}, version: 1, area: 'footer' });
    const { state, unmount } = mount<{ paper: string; failed: { text: string } | null }>(DocumentPreview, props);
    await vi.advanceTimersByTimeAsync(0);
    expect(request.mock.calls).toEqual([['GET', '/document-types/1/preview?shopId=3']]);

    props.values = { top: 1 };
    await nextTick();
    props.values = { elements: { Footer: { value: '{if' } } };
    await nextTick();
    expect(request).toHaveBeenCalledTimes(1);
    await vi.advanceTimersByTimeAsync(700);
    expect(request).toHaveBeenCalledTimes(2);
    expect(request.mock.calls[1]).toEqual(['POST', '/document-types/1/preview', { shopId: 3, multiplePages: false, values: { elements: { Footer: { value: '{if' } } }, translation: {} }]);
    expect(state.paper).toContain('good');
    expect(state.failed?.text).toContain('Fußzeile');
    expect(state.failed?.text).toContain('Zeile 2');
    unmount();
  });
});
