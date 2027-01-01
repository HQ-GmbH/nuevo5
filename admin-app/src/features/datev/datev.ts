// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// DATEV export (docs/handbuch/datev-export.md): types of the Admin API (/v1/datev/…) and helpers of the settings page
// and the export page.

import { formatDate } from '../../format';

export type Chart = '' | 'SKR03' | 'SKR04';

export interface AccountEntry {
  account: string;
  taxKey: string;
}

/** Settings as GET /v1/datev/settings returns them. */
export interface DatevSettings {
  active: boolean;
  consultantNumber: string;
  clientNumber: string;
  fiscalYearStart: string;
  accountLength: number;
  chart: Chart;
  dictationCode: string;
  batchLabel: string;
  debtorMode: 'collective' | 'perCustomer';
  collectiveDebtor: string;
  debtorsByCountry: Record<string, string>;
  debtorsByCustomerGroup: Record<string, string>;
  debtorSource: 'customerNumber' | 'offset';
  debtorFrom: string;
  debtorTo: string;
  accounts: Record<string, AccountEntry>;
  creditNotes: 'reduction' | 'revenue';
  multiPurposeVouchers: string[];
  singlePurposeVouchers: string[];
  taxFreeVouchersMultiPurpose: boolean;
  serviceDate: boolean;
  includePdfs: boolean;
  includeDebtors: boolean;
  ossThreshold: number;
  ossWarnPercent: number;
  ossVoluntary: boolean;
  retentionDays: number;
  debtorsOnlyChanged: boolean;
  debtorBankAccount: boolean;
  documentLinks: boolean;
}

export interface DefaultAccount extends AccountEntry {
  label: string;
  source: string;
  note: string;
}

export interface DatevSettingsPayload {
  settings: DatevSettings;
  defaults: Record<'SKR03' | 'SKR04', Record<string, DefaultAccount>>;
  sources: Record<string, string>;
  missingSettings: string[];
  missingAccounts: string[];
}

export type OssStatus = 'ok' | 'warning' | 'reached' | 'previousYear' | 'voluntary';

export interface DatevOss {
  status: OssStatus;
  percent: number;
  thresholdCents: number;
  warnCents: number;
  year: number;
  previousYearCents: number;
  currentYearCents: number;
  countries: { country: string; cents: number; taxRules: boolean }[];
  countriesWithoutTaxRules: string[];
  source: string;
  thresholdEuro: number;
  warnPercent: number;
  voluntary: boolean;
  sellerCountry: string;
}

// Suggested OSS tax rules per EU country (GET /datev/oss/rules): shipped VAT rates compared with the rules of the shop.
export interface DatevOssRule {
  id: number;
  rate: number;
  active: boolean;
  prefilled: boolean;
  name: string;
}

export interface DatevOssRuleGroup {
  taxGroupId: number;
  taxGroupName: string;
  taxGroupRate: number;
  kind: 'standard' | 'reduced';
  expected: number | null;
  suggestions: number[];
  status: 'ok' | 'missing' | 'incomplete' | 'different';
  canApply: boolean;
  rules: { customerGroup: string; rule: DatevOssRule | null }[];
}

export interface DatevOssRules {
  source: string;
  sourceDate: string;
  sellerCountry: string;
  prefilled: number;
  prefilledActive: number;
  applied: boolean;
  countries: { country: string; name: string; standard: number | null; lowerRates: number[]; groups: DatevOssRuleGroup[] }[];
}

/** Rows of the OSS table that need attention: everything except "ok" for the standard group, reduced groups always. */
export function ossRuleRows(rules: DatevOssRules, onlyDifferences: boolean): { country: string; name: string; group: DatevOssRuleGroup }[] {
  const rows: { country: string; name: string; group: DatevOssRuleGroup }[] = [];
  for (const country of rules.countries) {
    for (const group of country.groups) {
      if (!onlyDifferences || group.status !== 'ok') {
        rows.push({ country: country.country, name: country.name, group });
      }
    }
  }
  return rows;
}

export interface DatevStatus {
  active: boolean;
  chart: Chart;
  missingSettings: string[];
  missingAccounts: string[];
  oss: DatevOss;
  openRuns: number;
  lastExport: DatevExport | null;
}

export interface DatevExport {
  id: number;
  runId: number | null;
  from: string;
  to: string;
  createdAt: string;
  userName: string;
  documents: number;
  bookings: number;
  fileName: string;
  sha256: string;
  lockedDocuments: number;
  unlockedAt: string | null;
  unlockedBy: string | null;
  unlockReason: string | null;
}

/** A text as code and values, for other languages than the stored German */
export interface DatevMessage {
  code: string;
  values: Record<string, string | number | null>;
}

export interface DatevLogEntry {
  id: number;
  createdAt: string;
  userName: string;
  action: string;
  details: string;
  /** null for entries from before it was stored */
  message?: DatevMessage | null;
  exportId: number | null;
}

export interface CountAndSum {
  count: number;
  cents: number;
}

export interface NumberRange {
  range: string;
  types: string[];
  checkable: boolean;
  documents: number;
  unreadable: number;
  previous: number | null;
  first: number | null;
  last: number | null;
  missing: number;
  gaps: { from: number; to: number }[];
}

/** What a final export handed over, as stored with it. */
export interface ExportEvidence {
  settings: { consultantNumber: string; clientNumber: string; chart: string };
  files: { key: string; name: string; size: number; sha256: string }[];
  withMessages: number;
  notBooked?: { documents: number; positions: number; amounts?: { currency: string; cents: number }[] };
  missingPdfs: number | null;
  missingEInvoices: number | null;
  comparison: { type: string; name: string; currency: string; shop: CountAndSum; exported: CountAndSum; earlier: CountAndSum; rest: CountAndSum; balanced: boolean }[];
  numberRanges: NumberRange[];
}

export type CountKind = 'documents' | 'bookings';
export type SumKind = 'balance' | 'debit' | 'credit';

export interface ExportConfirmation {
  id: number;
  confirmedOn: string;
  confirmedBy: string;
  countKind: CountKind | null;
  count: number | null;
  countDifference: number | null;
  sumKind: SumKind | null;
  sumCents: number | null;
  sumDifferenceCents: number | null;
  note: string | null;
  userName: string;
}

export interface RelatedExport {
  id: number;
  createdAt: string;
  documents: number;
  reversed: boolean;
}

/** GET /v1/datev/exports/{id} */
export interface DatevExportDetails {
  export: DatevExport;
  evidence: ExportEvidence | null;
  evidenceIntact: boolean | null;
  missing: string[];
  loggedDocuments: number | null;
  files: { key: string; name: string; size: number; sha256: string }[];
  withMessages: number | null;
  totals: { documents: number; bookings: number; debitCents: number | null; creditCents: number | null };
  previousExports: RelatedExport[];
  laterExports: RelatedExport[];
  /** Nobody can say whether they had the same documents: their list is gone */
  uncertainExports: { id: number; createdAt: string; reversed: boolean }[];
  log: DatevLogEntry[];
  logTotal: number;
  confirmations: ExportConfirmation[];
}

/** Files of an export; if its run was deleted, the booking batch is still known by name and checksum. */
export function exportFiles(details: Pick<DatevExportDetails, 'export' | 'evidence' | 'files'>): { key: string; name: string; size: number | null; sha256: string }[] {
  const files = details.evidence?.files ?? details.files;
  return files.length > 0 || details.export.fileName === '' ? files : [{ key: 'extf', name: details.export.fileName, size: null, sha256: details.export.sha256 }];
}

/** GET /v1/datev/exports/{id}/check */
export interface ExportCheck {
  ok: boolean;
  documents: number;
  files: number;
  findings: { code: string; name: string }[];
  more: number;
}

export type RunKind = 'preview' | 'trial' | 'final';

export interface RunAccount {
  account: string;
  taxKey: string;
  slot: string;
  case: string;
  rate: number;
  debitCents: number;
  creditCents: number;
  count: number;
}

/** Position that is not booked because its amount is 0.00 */
export interface ZeroPosition {
  type: string;
  number: string;
  position: number;
  code: string;
  name: string;
  quantity: number;
}

export interface DatevRun {
  id: number;
  kind: RunKind;
  status: 'open' | 'done' | 'failed' | 'cancelled';
  from: string;
  to: string;
  options: { pdfs?: boolean; debtors?: boolean };
  userName: string;
  createdAt: string | null;
  finishedAt: string | null;
  total: number;
  processed: number;
  summary: { states: Record<string, number>; accounts: RunAccount[]; bookings: number; debitCents: number; creditCents: number; zeroPositions?: { count: number; list: ZeroPosition[] }; gaps?: { type: string; from: number; to: number }[]; debtors?: { written: number; unchanged: number }; eInvoices?: { files: number; missing: number } };
  /** Keys: extf (further ones extf_2, …), positions, pdfs, xmls, debtors */
  files: { key: string; name: string; type: string; size: number; sha256: string }[];
  message: string | null;
  exportId: number | null;
  /** The common background worker continues the run */
  background: boolean;
  /** Why the worker stopped the run */
  backgroundError: string | null;
}

export interface RunItem {
  documentId: number;
  type: string | null;
  number: string;
  date: string | null;
  orderId: number | null;
  orderNumber: string | null;
  state: string;
  typeName?: string | null;
  amountCents?: number | null;
  currency?: string | null;
  leftReason?: 'type' | 'late' | null;
  bookings: Record<string, unknown>[];
  errors: string[];
  warnings: string[];
  /** In the order of warnings, null for those without code */
  warningCodes?: (DatevMessage | null)[];
}

/** Purposes and cases of the account slots, in the order of the settings page. */
export const PURPOSES = ['revenue', 'shipping', 'discount', 'credit'] as const;
export const CASES = ['domestic', 'oss', 'intraCommunity', 'export', 'exempt', 'reverseChargeEu', 'reverseChargeDomestic'] as const;
export const SINGLE_SLOTS = ['voucher.multiPurpose', 'voucher.singlePurpose', 'rounding.income', 'rounding.expense'] as const;

export interface SlotInfo {
  purpose: string;
  case: string;
  rate: string | null;
  country: string | null;
}

/** Parts of an account slot ("revenue.domestic.19", "credit.oss.FR", "voucher.multiPurpose"); null if unknown. */
export function parseSlot(slot: string): SlotInfo | null {
  let match = /^(revenue|shipping|discount|credit)\.domestic\.(\d{1,2}(?:\.\d{1,2})?)$/.exec(slot);
  if (match) {
    return { purpose: match[1]!, case: 'domestic', rate: match[2]!, country: null };
  }
  match = /^(revenue|shipping|discount|credit)\.oss(?:\.([A-Z]{2}))?$/.exec(slot);
  if (match) {
    return { purpose: match[1]!, case: 'oss', rate: null, country: match[2] ?? null };
  }
  match = /^(revenue|shipping|discount|credit)\.(intraCommunity|export|exempt|reverseChargeEu|reverseChargeDomestic)$/.exec(slot);
  if (match) {
    return { purpose: match[1]!, case: match[2]!, rate: null, country: null };
  }
  if ((SINGLE_SLOTS as readonly string[]).includes(slot)) {
    const [purpose, kind] = slot.split('.');
    return { purpose: purpose!, case: kind!, rate: null, country: null };
  }
  return null;
}

type Translate = (key: string, values: Record<string, string>) => string;

/** Text of an entry or hint in the language of the user; without a known code the stored German one. */
export function messageText(message: DatevMessage | null | undefined, stored: string, locale: string, t: Translate, te: (key: string) => boolean): string {
  const key = `datev.message.${message?.code ?? ''}`;
  if (!message || !te(key)) {
    return stored;
  }
  const values = Object.fromEntries(Object.entries(message.values).map(([name, value]) => [
    name,
    typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) ? formatDate(value, locale) : typeof value === 'number' ? value.toLocaleString(locale, { useGrouping: false }) : (value ?? ''),
  ]));
  if (message.code === 'confirmation') {
    const { count, countKind, sumCents, sumKind } = message.values;
    values.reported = [
      count === null || count === undefined ? '' : `${count} ${t(`datev.proof.kind.${countKind}`, {})}`,
      typeof sumCents === 'number' ? `${t(`datev.proof.kind.${sumKind}`, {})} ${euro(sumCents, locale)}` : '',
    ].filter(Boolean).join(', ');
  }
  return t(key, values);
}

/** Names the shop itself has as user of an entry */
const SYSTEM_USERS: Record<string, string> = { Konsole: 'datev.user.console', 'Automatisches Aufräumen': 'datev.user.cleanup' };

export function userLabel(name: string, t: Translate): string {
  return SYSTEM_USERS[name] ? t(SYSTEM_USERS[name]!, {}) : name;
}

/** Tax case of an account slot as text, without its purpose: "Domestic 19 %". */
export function caseLabel(slot: string, t: Translate): string {
  const info = parseSlot(slot);
  if (info === null) {
    return slot;
  }
  return info.case === 'oss' && info.country !== null
    ? t('datev.case.ossCountry', { country: info.country })
    : t(`datev.case.${info.case}`, { rate: info.rate ?? '' });
}

/** Text of an account slot where slots of several purposes stand together: "Shipping: Domestic 19 %". */
export function fullSlotLabel(slot: string, t: Translate): string {
  const info = parseSlot(slot);
  return info === null || (SINGLE_SLOTS as readonly string[]).includes(slot) ? caseLabel(slot, t) : `${t(`datev.purpose.${info.purpose}`, {})}: ${caseLabel(slot, t)}`;
}

/**
 * Account slots for the settings page per purpose: the slots with a default of the chart, the slots of the settings
 * and, for the domestic case, the rates 19 and 7; sorted by case, rate (descending) and country.
 */
export function slotsFor(purpose: string, settings: DatevSettings, defaults: Record<string, DefaultAccount>): string[] {
  const slots = new Set<string>([`${purpose}.domestic.19`, `${purpose}.domestic.7`]);
  for (const slot of [...Object.keys(defaults), ...Object.keys(settings.accounts)]) {
    if (parseSlot(slot)?.purpose === purpose) {
      slots.add(slot);
    }
  }
  for (const kind of CASES) {
    if (kind !== 'domestic') {
      slots.add(`${purpose}.${kind}`);
    }
  }
  const order = (slot: string): [number, number, string] => {
    const info = parseSlot(slot);
    return [CASES.indexOf((info?.case ?? 'domestic') as (typeof CASES)[number]), -Number(info?.rate ?? 0), info?.country ?? ''];
  };
  return [...slots].sort((a, b) => {
    const [ca, ra, xa] = order(a);
    const [cb, rb, xb] = order(b);
    return ca - cb || ra - rb || xa.localeCompare(xb);
  });
}

/** Slots whose account differs from the default of the chart (own changes, kept when the chart is switched). */
export function ownAccounts(settings: DatevSettings, defaults: Record<string, DefaultAccount>): string[] {
  return Object.entries(settings.accounts)
    .filter(([slot, entry]) => {
      const fallback = defaults[slot];
      return entry.account !== '' && (fallback === undefined || fallback.account.padEnd(settings.accountLength, '0') !== entry.account || fallback.taxKey !== entry.taxKey);
    })
    .map(([slot]) => slot)
    .sort();
}

/**
 * Accounts after choosing a chart: empty slots get the defaults (four digits, filled up with zeros to the account
 * length, as the server does); with replace all accounts are replaced.
 */
export function applyChart(accounts: Record<string, AccountEntry>, defaults: Record<string, DefaultAccount>, accountLength: number, replace: boolean): Record<string, AccountEntry> {
  const result: Record<string, AccountEntry> = replace ? {} : { ...accounts };
  for (const [slot, entry] of Object.entries(defaults)) {
    if (entry.account === '') {
      continue;
    }
    if (replace || !result[slot] || result[slot]!.account === '') {
      result[slot] = { account: entry.account.padEnd(accountLength, '0'), taxKey: entry.taxKey };
    }
  }
  return result;
}

/**
 * Accounts after switching the chart: the defaults of the new chart; with keepOwn the own entries (accounts that differ
 * from the defaults of the old chart) stay.
 */
export function switchChart(
  settings: DatevSettings,
  oldDefaults: Record<string, DefaultAccount>,
  newDefaults: Record<string, DefaultAccount>,
  keepOwn: boolean,
): Record<string, AccountEntry> {
  const result = applyChart({}, newDefaults, settings.accountLength, true);
  if (keepOwn) {
    for (const slot of ownAccounts(settings, oldDefaults)) {
      result[slot] = { ...settings.accounts[slot]! };
    }
  }
  return result;
}

/** Message key for an error code of the settings (422). */
export function errorKey(code: string): string {
  const known = ['unknown', 'type', 'range', 'format', 'personal_length', 'debtor_range', 'ledger_length', 'choice', 'required'];
  return `datev.error.${known.includes(code) ? code : 'type'}`;
}

/** Errors of a 422 answer by field ("accounts.revenue.domestic.19" stays as it is). */
export function errorsByField(errors: readonly { field: string; code: string }[]): Record<string, string> {
  const result: Record<string, string> = {};
  for (const error of errors) {
    result[error.field] ??= errorKey(error.code);
  }
  return result;
}

/** Checks at the field, before saving (the server checks again). Returns a message key or null. */
export function checkField(field: string, value: string, settings: Pick<DatevSettings, 'accountLength' | 'debtorFrom' | 'debtorTo'>): string | null {
  const v = value.trim();
  switch (field) {
    case 'consultantNumber':
      return /^(?:|[1-9][0-9]{3,6})$/.test(v) ? null : 'datev.error.consultantNumber';
    case 'clientNumber':
      return /^(?:|[1-9][0-9]{0,4})$/.test(v) ? null : 'datev.error.clientNumber';
    case 'fiscalYearStart': {
      const match = /^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/.exec(v);
      if (!match) {
        return 'datev.error.fiscalYearStart';
      }
      const date = new Date(Date.UTC(2001, Number(match[1]) - 1, Number(match[2])));
      return date.getUTCDate() === Number(match[2]) ? null : 'datev.error.fiscalYearStart';
    }
    case 'dictationCode':
      return /^[A-Za-z0-9]{0,2}$/.test(v) ? null : 'datev.error.dictationCode';
    case 'batchLabel':
      return /^[\p{L}\p{N} /._-]{0,30}$/u.test(v) ? null : 'datev.error.batchLabel';
    case 'ledger':
      return v === '' || (/^\d+$/.test(v) && v.length === settings.accountLength) ? null : 'datev.error.ledger_length';
    case 'debtor':
      if (v === '') {
        return null;
      }
      return /^\d+$/.test(v) && v.length === settings.accountLength + 1 && Number(v) >= Number(settings.debtorFrom) && Number(v) <= Number(settings.debtorTo)
        ? null
        : 'datev.error.debtor_range';
    case 'debtorBound':
      return /^[1-9]\d+$/.test(v) && v.length === settings.accountLength + 1 ? null : 'datev.error.personal_length';
    case 'taxKey':
      return /^\d{0,4}$/.test(v) ? null : 'datev.error.taxKey';
    default:
      return null;
  }
}

/** Euro amount from cents, German format. */
export function euro(cents: number, locale = 'de-DE'): string {
  return new Intl.NumberFormat(locale, { style: 'currency', currency: 'EUR' }).format(cents / 100);
}

/**
 * Cents of an amount as people type it: "1.234,50", "1234.50", "-12,5 €"; the last separator with one or two digits
 * after it is the decimal one. Null if it is no amount.
 */
export function centsOf(text: string): number | null {
  const match = /^([+-]?)(\d{1,3}(?:[.,' ]\d{3})+|\d+)(?:[.,](\d{1,2}))?$/.exec(text.replace(/€|EUR/g, '').replace(/[\u00a0\u202f]/g, ' ').replace(/^[−–]/, '-').trim());
  if (!match) {
    return null;
  }
  const cents = Number(match[2]!.replace(/\D/g, '')) * 100 + Number((match[3] ?? '').padEnd(2, '0'));
  return match[1] === '-' && cents !== 0 ? -cents : cents;
}

/** Missing numbers of all ranges as text with the name of the document type, and how many there are if not all are named. */
export function missingNumbers(ranges: readonly NumberRange[], typeName: (type: string) => string): { list: string; missing: number; complete: boolean } {
  const gaps = ranges.flatMap((range) => range.gaps);
  const missing = ranges.reduce((sum, range) => sum + range.missing, 0);
  return {
    list: ranges
      .filter((range) => range.gaps.length > 0)
      .map((range) => `${range.types.map(typeName).join('/')} ${range.gaps.map((gap) => (gap.from === gap.to ? String(gap.from) : `${gap.from}–${gap.to}`)).join(', ')}`)
      .join('; '),
    missing,
    complete: gaps.reduce((sum, gap) => sum + gap.to - gap.from + 1, 0) >= missing,
  };
}

/** Numbers that could not be checked: with letters, or from ranges that other things share. */
export function uncheckedNumbers(ranges: readonly NumberRange[]): number {
  return ranges.reduce((sum, range) => sum + (range.checkable ? range.unreadable : range.documents), 0);
}

/** Colour of the OSS bar. */
export function ossColor(status: OssStatus): 'success' | 'warning' | 'error' | 'info' {
  switch (status) {
    case 'ok':
      return 'success';
    case 'warning':
      return 'warning';
    case 'voluntary':
      return 'info';
    default:
      return 'error';
  }
}

/** Whether the OSS status needs a hint on the start page. */
export function ossNeedsHint(status: OssStatus): boolean {
  return status === 'warning' || status === 'reached' || status === 'previousYear';
}

/** The previous calendar month as period (first and last day, YYYY-MM-DD). */
export function previousMonth(today: Date = new Date()): { from: string; to: string } {
  const first = new Date(Date.UTC(today.getFullYear(), today.getMonth() - 1, 1));
  const last = new Date(Date.UTC(today.getFullYear(), today.getMonth(), 0));
  return { from: first.toISOString().slice(0, 10), to: last.toISOString().slice(0, 10) };
}

/** Progress of a run in percent (0–100). */
export function progress(run: Pick<DatevRun, 'total' | 'processed' | 'status'>): number {
  if (run.status !== 'open' || run.total === 0) {
    return run.status === 'open' ? 0 : 100;
  }
  return Math.min(100, Math.round((run.processed / run.total) * 100));
}

/** Text lines (one per line, trimmed, without duplicates) to a list, e.g. voucher codes. */
export function lines(text: string): string[] {
  return [...new Set(text.split(/\r?\n|,/).map((line) => line.trim()).filter((line) => line !== ''))];
}
