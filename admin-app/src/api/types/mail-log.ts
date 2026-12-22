// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Mail log (docs/admin-api/mail-log.md)
import type { CronjobSummary } from './common';

/** Row of GET /v1/mail-log. */
export interface MailLogEntry {
  id: number;
  sentAt: string | null;
  subject: string;
  sender: string;
  recipients: string[];
  templateId: number | null;
  /** Technical name of the mail template */
  template: string | null;
  shopId: number | null;
  shop: string | null;
  /** null without the right to see orders */
  orderId: number | null;
  orderNumber: string | null;
}

export interface MailLogLink {
  text: string;
  /** With dots instead of secrets */
  url: string;
  /** Works like a password */
  secret: boolean;
}

export interface MailLogAttachment {
  name: string;
  /** Document of the order, or a file the template attaches today */
  source: 'document' | 'template';
  available: boolean;
}

/** GET /v1/mail-log/{id} */
export interface MailLogMail extends MailLogEntry {
  html: string | null;
  text: string | null;
  links: MailLogLink[];
  /** Can only be sent again to its original recipients */
  secretLinks: boolean;
  attachments: MailLogAttachment[];
}

/** GET /v1/mail-log/settings */
export interface MailLogSettings {
  active: boolean;
  /** Kinds of mails that are not logged */
  skipped: string[];
  kinds: string[];
  maximumAgeInDays: number;
  /** Cron job that deletes old entries */
  cleanup: CronjobSummary | null;
  entries: number;
  oldest: string | null;
  changed: string;
}
