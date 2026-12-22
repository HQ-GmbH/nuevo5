// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Mail log without Vue: recipients of a mail sent again and the form of the settings.
import type { MailLogSettings } from '../../api/types/mail-log';

/** Limits of the API */
export const MAX_RECIPIENTS = 10;
export const MAX_AGE = 36500;

export interface MailLogSettingsEdit {
  active: boolean;
  /** Kinds of mails that are logged; the API stores the others */
  logged: string[];
  age: string;
  cleanupActive: boolean;
}

export interface MailLogSettingsBody {
  active: boolean;
  skipped: string[];
  maximumAgeInDays: number | null;
  cleanupActive?: boolean;
}

export function settingsState(data: MailLogSettings | null): MailLogSettingsEdit {
  return {
    active: data?.active ?? false,
    logged: (data?.kinds ?? []).filter((kind) => !data?.skipped.includes(kind)),
    age: String(data?.maximumAgeInDays ?? ''),
    cleanupActive: data?.cleanup?.active ?? false,
  };
}

/** An age that is no whole number becomes null, so that the API names the field. */
export function settingsBody(data: MailLogSettings, edit: MailLogSettingsEdit): MailLogSettingsBody {
  const age = String(edit.age ?? '').trim();

  return {
    active: edit.active,
    skipped: data.kinds.filter((kind) => !edit.logged.includes(kind)),
    maximumAgeInDays: /^\d{1,6}$/.test(age) ? Number(age) : null,
    ...(data.cleanup !== null ? { cleanupActive: edit.cleanupActive } : {}),
  };
}

export function sameSettings(a: MailLogSettingsEdit, b: MailLogSettingsEdit): boolean {
  return a.active === b.active && String(a.age ?? '').trim() === String(b.age ?? '').trim() && a.cleanupActive === b.cleanupActive && [...a.logged].sort().join() === [...b.logged].sort().join();
}

/** Addresses as typed, separated by comma, semicolon, space or line break; each once. */
export function parseRecipients(text: string): string[] {
  const found = new Map<string, string>();
  for (const address of text.split(/[\s,;]+/)) {
    if (address !== '' && !found.has(address.toLowerCase())) {
      found.set(address.toLowerCase(), address);
    }
  }

  return [...found.values()];
}

/** Roughly an address; the API checks it exactly. */
export function looksLikeAddress(value: string): boolean {
  return /^[^\s@]+@[^\s@]+$/.test(value);
}
