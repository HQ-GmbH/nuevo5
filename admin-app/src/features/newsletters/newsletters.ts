// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Newsletters: form state and changes to send, without Vue.
import type { Newsletter, NewsletterElement, NewsletterFields, NewsletterSelection, NewsletterStatus } from '../../api/types/newsletters';

export const LIMITS = { subject: 100, headline: 255, address: 255, content: 1_000_000 } as const;

export const STATUS_COLORS: Record<NewsletterStatus, string> = { draft: 'secondary', paused: 'warning', scheduled: 'info', sending: 'info', sent: 'success' };

/** Placeholders to insert, with the key of their text */
export const PLACEHOLDERS = [
  ['firstName', '{$sUser.firstname}'],
  ['lastName', '{$sUser.lastname}'],
  ['mail', '{$sUser.email}'],
  ['shopName', '{config name=shopName}'],
  ['shopLink', '{$sStart}'],
] as const;

export type NewsletterBody = Partial<NewsletterFields> & { ignoreTemplateErrors?: boolean };

const EMPTY: NewsletterFields = {
  subject: '', headline: '', content: '', senderMail: '', senderName: '', plainText: false, published: false, templateId: 0, shopId: 0, customerGroup: '',
  scheduledAt: null, confirmedOnly: true, customerGroups: [], recipientGroups: [], customerStreams: [], elements: [{ id: null, type: 'text' }],
};
const NAMES = Object.keys(EMPTY) as Array<keyof NewsletterFields>;

/** Form state of a stored newsletter, or of a new one with the defaults of the server. */
export function newsletterState(data: Partial<Newsletter> | null): NewsletterFields {
  const from = { ...EMPTY, ...data };

  return JSON.parse(JSON.stringify(Object.fromEntries(NAMES.map((name) => [name, from[name]])))) as NewsletterFields;
}

/** Fields to send; a cleared input can be null. */
function cleaned(edit: NewsletterFields): NewsletterFields {
  const line = (value: string | null): string => (value ?? '').trim();

  return {
    ...edit, subject: line(edit.subject), headline: line(edit.headline), content: edit.content ?? '', senderMail: line(edit.senderMail), senderName: line(edit.senderName),
    scheduledAt: edit.scheduledAt || null,
  };
}

/** Only the changed fields, all of them for a new newsletter. */
export function newsletterBody(stored: NewsletterFields | null, edit: NewsletterFields): NewsletterBody {
  const now = cleaned(edit);
  const before = stored ? cleaned(stored) : null;

  return Object.fromEntries(NAMES.filter((name) => before === null || JSON.stringify(now[name]) !== JSON.stringify(before[name])).map((name) => [name, now[name]]));
}

/** Code of the voucher for the recipient */
export const VOUCHER_CODE = '{$sVoucher.code}';

/** Most articles of one element, as on the server */
export const MAX_ARTICLES = 50;

/** Articles the shop chooses when sending */
export const AUTOMATIC_ARTICLES = ['random', 'new', 'top'] as const;

/** Elements with a key for the list: new ones have no id yet. */
export function keyedElements(elements: NewsletterElement[]): Array<{ key: string; element: NewsletterElement }> {
  let created = 0;

  return elements.map((element) => ({ key: element.id === null ? `new-${created += 1}` : String(element.id), element }));
}

/** Position and field of a name like "elements.2.headline" */
export function elementField(name: string): { index: number; field: string } | null {
  const match = /^elements\.(\d+)(?:\.(.+))?$/.exec(name);

  return match ? { index: Number(match[1]), field: match[2] ?? '' } : null;
}

/** "2026-05-01 08:30:00" <=> value of an input of type datetime-local */
export function toTimeInput(value: string | null): string {
  return value === null ? '' : value.slice(0, 16).replace(' ', 'T');
}
export function fromTimeInput(value: string | null): string | null {
  return value ? `${value.slice(0, 16).replace('T', ' ')}:00` : null;
}

export function hasSelection(selection: NewsletterSelection): boolean {
  return selection.customerGroups.length + selection.recipientGroups.length + selection.customerStreams.length > 0;
}

/** Share of the delivered newsletters, null if nothing was delivered. */
export function share(part: number, whole: number): number | null {
  return whole > 0 ? Math.round((part / whole) * 1000) / 10 : null;
}
