// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Functions of the document pages, without Vue (tests/document-settings.test.ts)
import type { FieldError, Problem } from '../../api/client';
import type { TranslationData } from '../../api/types/common';
import type { DocumentMargins, DocumentNumberRange, DocumentType } from '../../api/types/document-settings';
import { mediaTagPath } from '../../html';

export const LIMITS = { name: 255, key: 64, text: 200_000 } as const;
export const MARGINS = ['top', 'right', 'bottom', 'left'] as const;
const NUMBERS = [...MARGINS, 'pageBreak'] as const;

export type Area = 'general' | 'page' | 'logo' | 'sender' | 'recipient' | 'company' | 'title' | 'positions' | 'total' | 'info' | 'footer' | 'other';

export interface AreaInfo {
  /** Element whose text the page templates print */
  text: string | null;
  /** Elements that only have a layout; shown in the additional view */
  layout: readonly string[];
  /** Where the page templates of the shop print the area */
  selector: string | null;
}

/** Areas of a document in reading order; every element of the core belongs to exactly one. */
export const AREAS: Readonly<Record<Area, AreaInfo>> = {
  general: { text: null, layout: [], selector: null },
  page: { text: null, layout: ['Body'], selector: null },
  logo: { text: 'Logo', layout: [], selector: '#head_logo' },
  sender: { text: 'Header_Sender', layout: [], selector: '#head_sender .sender' },
  recipient: { text: null, layout: ['Header', 'Header_Box_Left', 'Header_Recipient'], selector: '#head_left' },
  company: { text: 'Header_Box_Right', layout: [], selector: '#head_right' },
  title: { text: null, layout: ['Header_Box_Bottom'], selector: '#head_bottom' },
  positions: { text: null, layout: ['Content', 'Td_Head', 'Td', 'Td_Name', 'Td_Line'], selector: '#content' },
  total: { text: null, layout: ['Content_Amount'], selector: '#amount' },
  info: { text: 'Content_Info', layout: [], selector: '#info' },
  footer: { text: 'Footer', layout: [], selector: '#footer' },
  other: { text: null, layout: [], selector: null },
};

/** Area with an element; elements of plugins are in "other". */
export function areaOf(element: string): Area {
  const found = (Object.entries(AREAS) as Array<[Area, AreaInfo]>).find(([, { text, layout }]) => text === element || layout.includes(element));

  return found?.[0] ?? 'other';
}

export interface ElementEdit {
  value: string;
  style: string;
}

export interface DocumentTypeEdit {
  name: string;
  key: string;
  numbers: string;
  template: string;
  /** Number fields give text while something is typed */
  top: number | string;
  right: number | string;
  bottom: number | string;
  left: number | string;
  pageBreak: number | string;
  elements: Record<string, ElementEdit>;
}

export interface DocumentTypeBody {
  name?: string;
  key?: string;
  numbers?: string;
  template?: string;
  top?: number | null;
  right?: number | null;
  bottom?: number | null;
  left?: number | null;
  pageBreak?: number | null;
  elements?: Record<string, Partial<ElementEdit>>;
  ignoreTemplateErrors?: boolean;
}

export function typeState(type: DocumentType | null): DocumentTypeEdit {
  return {
    name: type?.name ?? '',
    key: type?.key ?? '',
    numbers: type?.numbers ?? '',
    template: type?.template ?? '',
    top: type?.top ?? 0,
    right: type?.right ?? 0,
    bottom: type?.bottom ?? 0,
    left: type?.left ?? 0,
    pageBreak: type?.pageBreak ?? 1,
    elements: Object.fromEntries((type?.elements ?? []).map(({ name, value, style }) => [name, { value, style }])),
  };
}

/** Whole number of a number field, null for anything else. */
export function wholeNumber(value: number | string): number | null {
  const text = String(value).trim();

  return /^\d{1,6}$/.test(text) ? Number(text) : null;
}

/** Only what was changed, so that nobody else's change of another area is overwritten. */
export function typeBody(stored: DocumentTypeEdit, edit: DocumentTypeEdit): DocumentTypeBody {
  const body: DocumentTypeBody = {};
  for (const field of ['name', 'key', 'numbers', 'template'] as const) {
    if (edit[field] !== stored[field]) {
      body[field] = edit[field];
    }
  }
  for (const field of NUMBERS) {
    if (String(edit[field]).trim() !== String(stored[field])) {
      body[field] = wholeNumber(edit[field]);
    }
  }
  const elements: Record<string, Partial<ElementEdit>> = {};
  for (const [name, element] of Object.entries(edit.elements)) {
    const before = stored.elements[name];
    const changes: Partial<ElementEdit> = {
      ...(element.value !== before?.value ? { value: element.value } : {}),
      ...(element.style !== before?.style ? { style: element.style } : {}),
    };
    if (Object.keys(changes).length > 0) {
      elements[name] = changes;
    }
  }
  if (Object.keys(elements).length > 0) {
    body.elements = elements;
  }

  return body;
}

/** Values for the preview: without fields that are empty or being typed, so the preview does not stop for them. */
export function previewValues(body: DocumentTypeBody): Omit<DocumentTypeBody, 'ignoreTemplateErrors' | 'key'> {
  const { ignoreTemplateErrors: _ignored, key: _key, ...values } = body;

  return Object.fromEntries(Object.entries(values).filter(([, value]) => value !== null && (typeof value !== 'string' || value.trim() !== '')));
}

/** Texts of a shop by "<element>_Value" and "<element>_Style" and the name of the type; null: as in the default shop. */
export type TranslationTexts = Record<string, string | null>;

export function translationState(data: TranslationData | null): TranslationTexts {
  return Object.fromEntries(Object.entries(data?.values ?? {}).map(([name, { value }]) => [name, typeof value === 'string' && value !== '' ? value : null]));
}

/** Changed texts; an empty one goes back to the default shop, as in the shop. */
export function translationBody(stored: TranslationTexts, edit: TranslationTexts): TranslationTexts {
  const own = (text: string | null | undefined): string | null => (text === undefined || text === null || text === '' ? null : text);

  return Object.fromEntries(Object.entries(edit).filter(([name, text]) => own(text) !== own(stored[name])).map(([name, text]) => [name, own(text)]));
}

/** What the preview needs of them: everything but the name. */
export function previewTranslation(body: TranslationTexts): TranslationTexts {
  return Object.fromEntries(Object.entries(body).filter(([name]) => /_(?:Value|Style)$/.test(name)));
}

/** Element and part of an error, e.g. "elements.Footer.value"; null if it belongs to no element. */
export function elementOfField(field: string): { element: string; part: 'value' | 'style' } | null {
  const match = /^(?:values\.)?elements\.(.+)\.(value|style)$/.exec(field);

  return match ? { element: match[1]!, part: match[2] as 'value' | 'style' } : null;
}

/** Areas with fields the server does not accept, in reading order. */
export function areasOfErrors(problem: Pick<Problem, 'errors'>): Area[] {
  const found = new Set((problem.errors ?? []).map(({ field }): Area => {
    const place = elementOfField(field);
    const name = field.replace(/^values\./, '');

    return place ? areaOf(place.element) : (NUMBERS as readonly string[]).includes(name) ? 'page' : 'general';
  }));

  return (Object.keys(AREAS) as Area[]).filter((area) => found.has(area));
}

/** Suggestion for the technical name: "Proforma-Rechnung für B2B" => "proforma_rechnung_fuer_b2b" */
export function suggestedKey(name: string): string {
  return name.toLowerCase()
    .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^[^a-z]+|_+$/g, '')
    .slice(0, LIMITS.key);
}

/** Names of the other types that count in the same number range. */
export function sharedWith(ranges: readonly DocumentNumberRange[], range: string, id: number | null): string[] {
  return (ranges.find(({ name }) => name === range)?.usedBy ?? []).filter((type) => type.id !== id).map(({ name }) => name);
}

/** Kind of a range the shop itself takes numbers from for something else than documents, e.g. "orders"; null: none. */
export function foreignRange(ranges: readonly DocumentNumberRange[], range: string | null): 'customers' | 'orders' | 'articles' | null {
  const kind = ranges.find(({ name }) => name === range)?.kind;

  return kind === 'customers' || kind === 'orders' || kind === 'articles' ? kind : null;
}

/** Errors of the preview for texts of a shop with the names of the translation, e.g. "values.Footer_Style". */
export function translationErrors(problem: Pick<Problem, 'errors'>): FieldError[] {
  return (problem.errors ?? []).map(({ field, code }) => ({ field: field.replace(/^translation\./, 'values.'), code }));
}

export interface LogoEdit {
  /** Path in the media manager, null: no logo */
  path: string | null;
  /** Height in mm */
  height: number;
}

export const LOGO_HEIGHT = { default: 15, min: 3, max: 80 } as const;

/** The logo if the text is only one picture of the media manager as logoHtml() writes it; null: something else. */
export function logoOf(html: string): LogoEdit | null {
  if (html.trim() === '') {
    return { path: null, height: LOGO_HEIGHT.default };
  }
  const match = /^\s*<p>\s*<img src="([^"]*)" alt="" style="height: (\d{1,2})mm;" ?\/?>\s*<\/p>\s*$/.exec(html);
  const path = match ? mediaTagPath(match[1]!) : null;

  return path === null ? null : { path, height: Number(match![2]) };
}

export function logoHtml({ path, height }: LogoEdit): string {
  const size = Math.min(LOGO_HEIGHT.max, Math.max(LOGO_HEIGHT.min, Math.round(height) || LOGO_HEIGHT.default));

  return path === null ? '' : `<p><img src="{media path='${path}'}" alt="" style="height: ${size}mm;" /></p>`;
}

/** Width and height of an A4 page in CSS pixels, with the space around it. */
export const SHEET = { width: 794, height: 1123, gap: 16 } as const;

/** In the PDF a box with a height grows with its content, in the browser the content would cover the next box. */
function growingBoxes(html: string): string {
  return html.replace(/(<style\b[^>]*>)([\s\S]*?)(<\/style>)/gi, (_all, open: string, css: string, close: string) => open + css.replace(/(^|[;{\s])height\s*:/gi, '$1min-height:') + close);
}

const PAGE_BREAK = /<pagebreak\b[^>]*>(?:\s*<\/pagebreak>)?/gi;

/** Number of pages the template asks for; a long page can still become several in the PDF. */
export function pageCount(html: string): number {
  return (html.match(PAGE_BREAK)?.length ?? 0) + 1;
}

/**
 * The document on sheets of paper, as the browser alone would show one endless page without margins. The selected area
 * gets a frame. "transform" makes the sheet the reference of "position: fixed", which the footer uses in the PDF.
 */
export function paperDocument(html: string, margins: DocumentMargins, zoom: number, area: Area | null): string {
  const mm = (value: number): string => `${Math.min(100, Math.max(0, Number(value) || 0))}mm`;
  const selector = area === null ? null : AREAS[area].selector;
  const frame = [
    'html{background:#d5d9db}',
    'body{margin:0!important;width:auto!important}',
    `.n5-sheets{zoom:${Math.min(2, Math.max(0.2, zoom)).toFixed(3)};width:${SHEET.width + 2 * SHEET.gap}px;margin:0 auto}`,
    `.n5-sheet{box-sizing:border-box;width:210mm;min-height:297mm;margin:0 ${SHEET.gap}px;padding:${mm(margins.top)} ${mm(margins.right)} ${mm(margins.bottom)} ${mm(margins.left)};background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.4);overflow:hidden}`,
    `.n5-gap{height:${SHEET.gap}px}`,
    `.n5-area{position:relative;transform:translate(0);min-height:calc(297mm - ${mm(margins.top)} - ${mm(margins.bottom)})}`,
    ...(selector === null ? [] : [`${selector}{outline:3px solid #0B6E69;outline-offset:3px}`]),
  ].join('\n');
  const open = '<div class="n5-gap"></div><div class="n5-sheet"><div class="n5-area">';
  const close = '</div></div>';
  const content = growingBoxes(html);
  const start = /<body\b[^>]*>/i.exec(content);
  const from = start ? start.index + start[0].length : 0;
  const last = content.toLowerCase().lastIndexOf('</body');
  const to = last >= from ? last : content.length;
  const pages = content.slice(from, to).split(PAGE_BREAK).map((page) => open + page + close).join('');

  return `${content.slice(0, from)}<style>${frame}</style><div class="n5-sheets">${pages}<div class="n5-gap"></div></div>${content.slice(to)}`;
}
