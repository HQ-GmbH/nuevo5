// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Product exports: form state, changes to send, templates and preview, without Vue.
import type { FieldValue } from '../../api/types/common';
import type { ProductExport } from '../../api/types/product-exports';
import type { CodeVariable } from '../../code';
import { INTERVAL_PRESETS, intervalParts } from '../../forms';
import { parsePrice } from '../manufacturers/manufacturers';

export const LIMITS = { name: 255, fileName: 200, partnerId: 255, sql: 65535, blocked: 50000 } as const;

export const TEMPLATES = ['header', 'body', 'footer'] as const;
export type TemplateName = (typeof TEMPLATES)[number];

/** formatID of the shop: separator between the fields of a line */
export const FORMATS = { 1: 'csv', 2: 'tab', 3: 'xml', 4: 'pipe' } as const;
const SEPARATORS: Record<number, string> = { 1: ';', 2: '\t', 4: '|' };

export const ONLY_CRON = -1;
export const LIVE = 0;

/** Numbers and amounts are texts as the user types them; line breaks of the templates are \n */
export interface ExportEdit {
  name: string;
  active: boolean;
  fileName: string;
  formatId: number;
  encodingId: number;
  /** Seconds, or an own interval in minutes */
  interval: number | 'custom';
  minutes: string;
  shopId: number | null;
  categoryId: number | null;
  customerGroupId: number | null;
  currencyId: number | null;
  partnerId: string;
  allVariants: boolean;
  activeOnly: boolean;
  withImageOnly: boolean;
  aboveMinStock: boolean;
  minStock: string;
  minPrice: string;
  limit: string;
  ownFilter: string;
  header: string;
  body: string;
  footer: string;
  blockedCategoryIds: number[];
  blockedManufacturerIds: number[];
  blockedArticleIds: number[];
  attributes: Record<string, FieldValue>;
}

export type ExportBody = Record<string, FieldValue | number[] | Record<string, FieldValue>>;

/** Text as a text area has it: the browser knows only \n. */
export function plainLines(text: string): string {
  return text.replace(/\r\n?/g, '\n');
}

/**
 * Gives the edited text the line breaks the stored one has. Portals can depend on them, and a text area turns all of
 * them into \n. Unchanged lines at the start and the end keep theirs, new ones get the most frequent one.
 */
export function restoreLineBreaks(stored: string, edited: string): string {
  if (!stored.includes('\r')) {
    return edited;
  }
  if (plainLines(stored) === edited) {
    return stored;
  }
  const breaks: string[] = stored.match(/\r\n|\r|\n/g) ?? [];
  const before = plainLines(stored).split('\n');
  const after = edited.split('\n');
  const usual = ['\r\n', '\n', '\r'].reduce((best, next) => (breaks.filter((item) => item === next).length > breaks.filter((item) => item === best).length ? next : best));
  let start = 0;
  while (start < Math.min(before.length, after.length) && before[start] === after[start]) {
    start++;
  }
  let end = 0;
  while (end < Math.min(before.length, after.length) - start && before[before.length - 1 - end] === after[after.length - 1 - end]) {
    end++;
  }
  // the break after line i: counted from the start or, in the unchanged end, from the last line
  return after.map((line, i) => {
    if (i === after.length - 1) {
      return line;
    }
    const kept = i < start ? breaks[i] : i >= after.length - 1 - end ? breaks[breaks.length - (after.length - 1 - i)] : undefined;

    return line + (kept ?? usual);
  }).join('');
}

function numberText(value: number | null | undefined, locale: string): string {
  return value === null || value === undefined ? '' : String(value).replace('.', locale.startsWith('de') ? ',' : '.');
}

function isPreset(seconds: number): boolean {
  return seconds === ONLY_CRON || (INTERVAL_PRESETS as readonly number[]).includes(seconds);
}

export function exportState(data: ProductExport | null, locale: string): ExportEdit {
  const interval = data?.interval ?? 86400;

  return {
    name: data?.name ?? '',
    active: data?.active ?? false,
    fileName: data?.fileName ?? '',
    formatId: data?.formatId ?? 1,
    encodingId: data?.encodingId ?? 2,
    interval: isPreset(interval) ? interval : 'custom',
    minutes: isPreset(interval) ? '' : numberText(Math.round(interval / 0.6) / 100, locale),
    shopId: data?.shopId ?? null,
    categoryId: data?.categoryId ?? null,
    customerGroupId: data?.customerGroupId ?? null,
    currencyId: data?.currencyId ?? null,
    partnerId: data?.partnerId ?? '',
    allVariants: data?.allVariants ?? false,
    activeOnly: data?.activeOnly ?? true,
    withImageOnly: data?.withImageOnly ?? false,
    aboveMinStock: data?.aboveMinStock ?? false,
    minStock: numberText(data?.minStock, locale),
    minPrice: numberText(data?.minPrice, locale),
    limit: numberText(data?.limit, locale),
    ownFilter: plainLines(data?.ownFilter ?? ''),
    header: plainLines(data?.header ?? ''),
    body: plainLines(data?.body ?? ''),
    footer: plainLines(data?.footer ?? ''),
    blockedCategoryIds: [...(data?.blockedCategoryIds ?? [])],
    blockedManufacturerIds: [...(data?.blockedManufacturerIds ?? [])],
    blockedArticleIds: [...(data?.blockedArticleIds ?? [])],
    attributes: { ...data?.attributes },
  };
}

/** What cannot be read is sent as typed, so that the field gets the error. 0 means "no limit" in the shop. */
function amountOf(text: string | null): FieldValue {
  const value = (text ?? '').trim();

  return value === '' || value === '0' ? null : parsePrice(value) ?? value;
}

function countOf(text: string | null): FieldValue {
  const value = (text ?? '').trim();

  return /^\d{1,9}$/.test(value) ? Number(value) || null : value === '' ? null : value;
}

function secondsOf(edit: ExportEdit): FieldValue {
  if (edit.interval !== 'custom') {
    return edit.interval;
  }
  const minutes = parsePrice(edit.minutes ?? '');

  return minutes === null ? null : Math.round(minutes * 60);
}

function fields(edit: ExportEdit): ExportBody {
  return {
    name: (edit.name ?? '').trim(),
    active: edit.active,
    fileName: (edit.fileName ?? '').trim(),
    formatId: edit.formatId,
    encodingId: edit.encodingId,
    interval: secondsOf(edit),
    shopId: edit.shopId,
    categoryId: edit.categoryId,
    customerGroupId: edit.customerGroupId,
    currencyId: edit.currencyId,
    partnerId: (edit.partnerId ?? '').trim(),
    allVariants: edit.allVariants,
    activeOnly: edit.activeOnly,
    withImageOnly: edit.withImageOnly,
    aboveMinStock: edit.aboveMinStock,
    minStock: countOf(edit.minStock),
    minPrice: amountOf(edit.minPrice),
    limit: countOf(edit.limit),
    ownFilter: edit.ownFilter.trim() === '' ? null : edit.ownFilter,
    header: edit.header,
    body: edit.body,
    footer: edit.footer,
    blockedCategoryIds: edit.blockedCategoryIds,
    blockedManufacturerIds: edit.blockedManufacturerIds,
    blockedArticleIds: edit.blockedArticleIds,
  };
}

/**
 * Only the changed fields: what is not sent stays as it is, so no filter gets lost, and a stored value that would not
 * be accepted today does not block the others.
 */
export function exportBody(data: ProductExport | null, stored: ExportEdit, edit: ExportEdit): ExportBody {
  const now = fields(edit);
  const before = fields(stored);
  const required = data === null ? ['name', 'fileName'] : [];
  const body: ExportBody = Object.fromEntries(Object.entries(now).filter(([name, value]) => required.includes(name) || JSON.stringify(value) !== JSON.stringify(before[name])));
  for (const name of TEMPLATES) {
    if (name in body && data !== null) {
      body[name] = restoreLineBreaks(data[name], edit[name]);
    }
  }
  const attributes = Object.entries(edit.attributes).filter(([name, value]) => data === null || JSON.stringify(value) !== JSON.stringify(stored.attributes[name]));
  if (attributes.length > 0) {
    body.attributes = Object.fromEntries(attributes);
  }

  return body;
}

/** "2 Stunden"; the special intervals have texts of their own. */
export function durationText(seconds: number, locale: string): string {
  const { count, unit } = intervalParts(seconds);

  return new Intl.NumberFormat(locale, { style: 'unit', unit: unit.slice(0, -1), unitDisplay: 'long' }).format(count);
}

/** Extension a portal expects for the format. */
export function fileExtension(formatId: number): string {
  return formatId === 3 ? 'xml' : formatId === 1 ? 'csv' : 'txt';
}

/** Small template that works, to start with. */
export function exampleTemplates(formatId: number): Record<TemplateName, string> {
  if (formatId === 3) {
    return {
      header: '<?xml version="1.0" encoding="{#EN#}"?>\n<products>\n',
      body: '  <product>\n    <id>{$sArticle.ordernumber|escape}</id>\n    <name>{$sArticle.name|escape}</name>\n    <price>{$sArticle.price|escape:"number"}</price>\n    <link>{$sArticle.articleID|link:$sArticle.name|escape}</link>\n  </product>\n',
      footer: '</products>\n',
    };
  }

  return {
    header: 'id{#S#}name{#S#}price{#S#}link{#S#}image{#L#}',
    body: '{$sArticle.ordernumber|escape}{#S#}{$sArticle.name|escape}{#S#}{$sArticle.price|escape:"number"}{#S#}{$sArticle.articleID|link:$sArticle.name|escape}{#S#}{$sArticle.image|image:1|escape}{#L#}',
    footer: '',
  };
}

/** What can be inserted into a template. The labels are the texts "productExports.variable.<key>". */
const VARIABLES: Record<string, Record<string, string>> = {
  article: {
    ordernumber: '{$sArticle.ordernumber|escape}',
    name: '{$sArticle.name|escape}',
    additionaltext: '{$sArticle.additionaltext|escape}',
    description: '{$sArticle.description|escape}',
    descriptionLong: '{$sArticle.description_long|strip_tags|strip|trim|html_entity_decode|escape}',
    supplier: '{$sArticle.supplier|escape}',
    suppliernumber: '{$sArticle.suppliernumber|escape}',
    ean: '{$sArticle.ean|escape}',
    category: '{$sArticle.articleID|category:">"|escape}',
    weight: '{$sArticle.weight}',
    attribute: '{$sArticle.attr1|escape}',
    articleId: '{$sArticle.articleID}',
    mainnumber: '{$sArticle.mainnumber|escape}',
  },
  price: {
    price: '{$sArticle.price|escape:"number"}',
    netprice: '{$sArticle.netprice|escape:"number"}',
    pseudoprice: '{$sArticle.pseudoprice|escape:"number"}',
    lowestPrice: '{$sArticle.nuevo5_lowest_price_30_days|escape:"number"}',
    tax: '{$sArticle.tax}',
    currency: '{$sCurrency.currency}',
    purchaseunit: '{$sArticle.purchaseunit}',
    unit: '{$sArticle.unit|escape}',
  },
  delivery: {
    instock: '{$sArticle.instock}',
    available: '{if $sArticle.instock > 0}1{else}0{/if}',
    shippingtime: '{$sArticle.shippingtime}',
    shippingcost: '{$sArticle|@shippingcost:"prepayment":"de"|escape:"number"}',
  },
  link: {
    link: '{$sArticle.articleID|link:$sArticle.name|escape}',
    image: '{$sArticle.image|image:1|escape}',
    shopName: '{$sConfig.sSHOPNAME|escape}',
  },
  gpsr: {
    gpsrManufacturer: '{$sArticle.nuevo5_gpsr.manufacturer|escape}',
    gpsrAddress: '{$sArticle.nuevo5_gpsr.address|escape}',
    gpsrEmail: '{$sArticle.nuevo5_gpsr.email|escape}',
    gpsrWarnings: '{$sArticle.nuevo5_gpsr.warnings|escape}',
  },
  sign: {
    separator: '{#S#}',
    lineEnd: '{#L#}',
    quote: '{#F#}',
    encoding: '{#EN#}',
    bom: '{#BOM#}',
  },
};

/** Header and footer have no article. */
export function templateVariables(template: TemplateName, label: (key: string) => string, group: (key: string) => string): CodeVariable[] {
  return Object.entries(VARIABLES).flatMap(([name, items]) => Object.entries(items)
    .filter(([, value]) => template === 'body' || !value.includes('$sArticle'))
    .map(([key, value]) => ({ value, label: label(key), group: group(name) })));
}

/** Rows of a file with separators, for the preview as a table; null for XML. */
export function previewRows(output: string, formatId: number): string[][] | null {
  const separator = SEPARATORS[formatId];
  if (separator === undefined) {
    return null;
  }
  const rows: string[][] = [];
  let row: string[] = [];
  let cell = '';
  let quoted = false;
  const text = plainLines(output.replace(/^\uFEFF/, ''));
  for (let i = 0; i < text.length; i++) {
    const sign = text[i]!;
    if (quoted) {
      if (sign === '"' && text[i + 1] === '"') {
        cell += '"';
        i++;
      } else if (sign === '"') {
        quoted = false;
      } else {
        cell += sign;
      }
    } else if (sign === '"' && cell === '' && formatId === 1) {
      quoted = true;
    } else if (sign === separator) {
      row.push(cell);
      cell = '';
    } else if (sign === '\n') {
      rows.push([...row, cell]);
      row = [];
      cell = '';
    } else {
      cell += sign;
    }
  }
  if (cell !== '' || row.length > 0) {
    rows.push([...row, cell]);
  }

  return rows;
}

/** Rows with another number of cells than the first one: portals refuse such files. Empty rows do not count. */
export function unevenRows(rows: readonly string[][]): number[] {
  const filled = rows.map((row, index) => ({ index, size: row.length, empty: row.length === 1 && row[0]?.trim() === '' })).filter((row) => !row.empty);

  return filled.filter((row) => row.size !== filled[0]?.size).map((row) => row.index + 1);
}

/** Tabs, spaces and line breaks as visible signs. */
export function visibleSpaces(text: string): string {
  return text.replace(/ /g, '·').replace(/\t/g, '→\t').replace(/\r\n?|\n/g, (sign) => `${sign === '\n' ? '¶' : '↵'}\n`);
}
