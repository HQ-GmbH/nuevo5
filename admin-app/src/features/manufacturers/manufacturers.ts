// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Manufacturers and premium articles: form states and the changes to send, without Vue.
import type { FieldValue, UsagePreview } from '../../api/types/common';
import type { GpsrMissingDetail, Manufacturer, ManufacturerGpsr, Premium } from '../../api/types/manufacturers';

/** Fields of the free text fields that the card "product safety" edits (migration 3030). */
export const GPSR_ATTRIBUTES: readonly string[] = [
  'nuevo5_gpsr_name', 'nuevo5_gpsr_address', 'nuevo5_gpsr_email', 'nuevo5_gpsr_outside_eu', 'nuevo5_gpsr_rp_name', 'nuevo5_gpsr_rp_address', 'nuevo5_gpsr_rp_email',
];

/** Limits of the API, shown as counters */
export const LIMITS = { name: 100, link: 100, metaTitle: 255, metaDescription: 255, metaKeywords: 5000, text: 255, address: 2000 } as const;

const TEXTS = ['name', 'link', 'description', 'metaTitle', 'metaDescription', 'metaKeywords'] as const;
const GPSR_TEXTS = ['tradeName', 'address', 'email', 'responsibleName', 'responsibleAddress', 'responsibleEmail'] as const;
type GpsrText = (typeof GPSR_TEXTS)[number];

export type ManufacturerEdit = Record<(typeof TEXTS)[number], string> & {
  logo: string | null;
  gpsr: Record<GpsrText, string> & { outsideEu: boolean };
  attributes: Record<string, FieldValue>;
};

export type ManufacturerBody = Partial<Record<(typeof TEXTS)[number] | 'logo', string | null>> & {
  gpsr?: Partial<Record<GpsrText, string | null> & { outsideEu: boolean }>;
  attributes?: Record<string, FieldValue>;
};

export function manufacturerState(data: Manufacturer | null): ManufacturerEdit {
  const texts = Object.fromEntries(TEXTS.map((name) => [name, data?.[name] ?? ''])) as Record<(typeof TEXTS)[number], string>;
  const gpsr = Object.fromEntries(GPSR_TEXTS.map((name) => [name, data?.gpsr[name] ?? ''])) as Record<GpsrText, string>;

  return { ...texts, logo: data?.logo ?? null, gpsr: { ...gpsr, outsideEu: data?.gpsr.outsideEu ?? false }, attributes: { ...data?.attributes } };
}

function changed<K extends string>(names: readonly K[], stored: Record<K, string>, edit: Record<K, string | null | undefined>): Partial<Record<K, string | null>> {
  const body: Partial<Record<K, string | null>> = {};
  for (const name of names) {
    // a cleared input can be null
    const value = edit[name] ?? '';
    if (value !== stored[name]) {
      body[name] = value.trim() === '' ? null : value;
    }
  }

  return body;
}

/** Only the changed fields: a stored value that would not be accepted today does not block the others. */
export function manufacturerBody(stored: ManufacturerEdit, edit: ManufacturerEdit): ManufacturerBody {
  const body: ManufacturerBody = changed(TEXTS, stored, edit);
  if (edit.logo !== stored.logo) {
    body.logo = edit.logo;
  }
  const gpsr: ManufacturerBody['gpsr'] = changed(GPSR_TEXTS, stored.gpsr, edit.gpsr);
  if (edit.gpsr.outsideEu !== stored.gpsr.outsideEu) {
    gpsr.outsideEu = edit.gpsr.outsideEu;
  }
  if (Object.keys(gpsr).length > 0) {
    body.gpsr = gpsr;
  }
  const attributes = Object.entries(edit.attributes).filter(([name, value]) => !sameValue(value, stored.attributes[name]));
  if (attributes.length > 0) {
    body.attributes = Object.fromEntries(attributes);
  }

  return body;
}

/** Empty text, empty list, "off" and no value are the same. */
function sameValue(a: FieldValue | undefined, b: FieldValue | undefined): boolean {
  const normal = (value: FieldValue | undefined): FieldValue => (value === undefined || value === '' || value === false || (Array.isArray(value) && value.length === 0) ? null : value);

  return JSON.stringify(normal(a)) === JSON.stringify(normal(b));
}

/** What is still missing in the form, by the rules of the server (Nuevo5\Components\Legal\GpsrCheck). */
export function missingGpsr(gpsr: ManufacturerEdit['gpsr']): GpsrMissingDetail[] {
  const empty = (value: string | null): boolean => (value ?? '').trim() === '';
  const missing: GpsrMissingDetail[] = [];
  if (empty(gpsr.address)) {
    missing.push('address');
  }
  if (empty(gpsr.email)) {
    missing.push('email');
  }
  if (gpsr.outsideEu && (empty(gpsr.responsibleName) || empty(gpsr.responsibleAddress) || empty(gpsr.responsibleEmail))) {
    missing.push('responsiblePerson');
  }

  return missing;
}

export interface GpsrPreview {
  manufacturer: string[];
  responsible: string[];
}

/** Lines as the article page of the shop shows them (themes/Frontend/Bare/frontend/detail/legal_info.tpl). */
export function gpsrPreview(name: string, gpsr: Omit<ManufacturerGpsr, 'outsideEu'>): GpsrPreview {
  const lines = (values: Array<string | null>): string[] => values.map((value) => (value ?? '').trim()).filter((value) => value !== '');

  return {
    manufacturer: lines([gpsr.address, gpsr.email]).length > 0 ? lines([gpsr.tradeName?.trim() || name, gpsr.address, gpsr.email]) : [],
    responsible: lines([gpsr.responsibleName, gpsr.responsibleAddress, gpsr.responsibleEmail]),
  };
}

/** Text of a search result, cut like search engines do. */
export function cut(text: string, length: number): string {
  const value = text.replace(/\s+/gu, ' ').trim();

  return value.length > length ? `${value.slice(0, length).trimEnd()} …` : value;
}

export interface DeletePlan {
  /** Used nowhere */
  free: number[];
  /** Only assignments that are deleted as well */
  assigned: number[];
  blocked: number[];
}

/** What deleting would do with the chosen manufacturers, from GET /v1/usages/manufacturer. */
export function deletePlan(ids: readonly number[], usages: UsagePreview['data']): DeletePlan {
  const plan: DeletePlan = { free: [], assigned: [], blocked: [] };
  for (const id of ids) {
    const found = usages.find((item) => item.id === id);
    if (!found || found.usages.length === 0) {
      plan.free.push(id);
    } else {
      (found.forceable ? plan.assigned : plan.blocked).push(id);
    }
  }

  return plan;
}

/** The API takes up to 100 records at once. */
export function chunks<T>(items: readonly T[], size = 100): T[][] {
  return Array.from({ length: Math.ceil(items.length / size) }, (_, index) => items.slice(index * size, (index + 1) * size));
}

/**
 * Sends the parts one after the other. An error ends it; the answers before it stay in $answers, because these records
 * are deleted already and the page must say so.
 */
export async function sendParts<TPart, TAnswer>(parts: readonly TPart[], send: (part: TPart) => Promise<TAnswer>, answers: TAnswer[]): Promise<void> {
  for (const part of parts) {
    answers.push(await send(part));
  }
}

// Premium articles

export interface PremiumEdit {
  number: string | null;
  exportNumber: string;
  /** 0: all shops */
  shopId: number;
  startPrice: string;
}

export interface PremiumBody {
  number?: string | null;
  exportNumber?: string | null;
  shopId?: number;
  startPrice?: number | string | null;
}

export function premiumState(data: Premium | null, locale: string): PremiumEdit {
  return {
    number: data?.number ?? null,
    // the number of the article is the default and needs no text of its own
    exportNumber: data && data.exportNumber !== data.number ? data.exportNumber : '',
    shopId: data?.shopId ?? 0,
    startPrice: data ? data.startPrice.toFixed(2).replace('.', locale.startsWith('de') ? ',' : '.') : '',
  };
}

/** "49,90", "49.90" and "1.234,50"; null without a valid amount. The last separator is the one of the decimals. */
export function parsePrice(text: string | null): number | null {
  const value = (text ?? '').replace(/[\s']/gu, '');
  const match = /^(\d+|\d{1,3}(?:([.,])\d{3})(?:\2\d{3})*)(?:([.,])(\d{1,2}))?$/u.exec(value);
  if (!match || (match[2] !== undefined && match[2] === match[3])) {
    return null;
  }

  return Number(`${match[1]!.replace(/[.,]/gu, '')}.${match[4] ?? '0'}`);
}

/** Changed fields, for a new entry all of them. An amount that cannot be read is sent as typed, so the field gets the error. */
export function premiumBody(stored: PremiumEdit | null, edit: PremiumEdit): PremiumBody {
  const body: PremiumBody = {};
  if (stored === null || edit.number !== stored.number) {
    body.number = edit.number;
  }
  if ((edit.exportNumber ?? '').trim() !== (stored?.exportNumber ?? '') || (body.number !== undefined && (edit.exportNumber ?? '').trim() === '')) {
    body.exportNumber = (edit.exportNumber ?? '').trim() || null;
  }
  if (stored === null || edit.shopId !== stored.shopId) {
    body.shopId = edit.shopId;
  }
  if (stored === null || edit.startPrice !== stored.startPrice) {
    body.startPrice = (edit.startPrice ?? '').trim() === '' ? null : parsePrice(edit.startPrice) ?? edit.startPrice;
  }

  return body;
}
