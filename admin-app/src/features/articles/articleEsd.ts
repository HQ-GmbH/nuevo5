// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Downloads (ESD) with serial numbers and the sales statistic of the article page (C3c11).
import type { CustomerSalesChart } from '../../api/types/customers';

export interface EsdVariant {
  id: number;
  number: string;
  text: string;
  main: boolean;
}

/** ESD of a variant (GET /v1/articles/{id}/esd). */
export interface ArticleEsdEntry {
  id: number;
  variant: EsdVariant;
  file: string | null;
  fileExists: boolean;
  hasSerials: boolean;
  added: string | null;
  serials: SerialCounts;
  orders: number;
  lowSerials: boolean;
}

export interface SerialCounts {
  total: number;
  used: number;
  free: number;
}

export interface ArticleEsd {
  esds: ArticleEsdEntry[];
  candidates: EsdVariant[];
  candidatesTotal: number;
  settings: { minSerials: number };
  canSave: boolean;
}

export interface EsdFile {
  name: string;
  size: number | null;
  modified: string | null;
}

export interface EsdSerial {
  id: number;
  serialNumber: string;
  used: boolean;
  assignedAt: string | null;
  order: { id: number; number: string } | null;
}

export interface EsdSerialPage {
  items: EsdSerial[];
  total: number;
  page: number;
  limit: number;
  counts: SerialCounts;
  canSave: boolean;
  canOpenOrders: boolean;
}

/** Sales of an article per month (GET /v1/articles/{id}/statistic). */
export interface ArticleStatistic {
  from: string;
  to: string;
  currency: { name: string; symbol: string };
  months: { month: string; gross: number; net: number; quantity: number; orders: number }[];
  total: { gross: number; net: number; quantity: number; orders: number };
}

/** Most serial numbers the server takes with one request. */
export const MAX_SERIALS = 5000;

/**
 * Serial numbers typed or pasted one per line (any line break), trimmed, without empty lines and duplicates
 * (ignoring case, as the database does), as the Ext JS module split them.
 */
export function parseSerials(text: string): string[] {
  const seen = new Set<string>();
  const result: string[] = [];
  for (const line of text.split(/\r\n|\r|\n/)) {
    const serial = line.trim();
    const key = serial.toLowerCase();
    if (serial === '' || seen.has(key)) {
      continue;
    }
    seen.add(key);
    result.push(serial);
  }
  return result;
}

/** Name and text of a variant for lists: "SW10001 (rot XL)". */
export function variantLabel(variant: EsdVariant): string {
  return variant.text.trim() !== '' ? `${variant.number} (${variant.text})` : variant.number;
}

/** File size for people: 980 B, 1,5 KB, 12 MB. */
export function formatSize(bytes: number | null, locale: string): string {
  if (bytes === null) {
    return '';
  }
  const units = ['B', 'KB', 'MB', 'GB', 'TB'];
  let value = bytes;
  let unit = 0;
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit += 1;
  }
  return `${new Intl.NumberFormat(locale, { maximumFractionDigits: unit === 0 ? 0 : 1 }).format(value)} ${units[unit]}`;
}

/** The statistic in the form of the sales chart of C3a4: amount gross or net, count = quantity sold. */
export function statisticChart(statistic: ArticleStatistic, measure: 'gross' | 'net'): CustomerSalesChart {
  return {
    from: statistic.from,
    to: statistic.to,
    months: statistic.months.map((month) => ({ month: month.month, amount: month[measure], count: month.quantity })),
  };
}
