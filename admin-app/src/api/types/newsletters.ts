// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Newsletters (docs/admin-api/newsletters.md)
import type { TemplateError } from '../client';
import type { Run } from './common';

export type NewsletterStatus = 'draft' | 'paused' | 'scheduled' | 'sending' | 'sent';

/** Row of GET /v1/newsletters. */
export interface NewsletterListItem {
  id: number;
  subject: string;
  status: NewsletterStatus;
  createdOn: string | null;
  scheduledAt: string | null;
  shopId: number;
  shop: string | null;
  senderMail: string;
  recipients: number;
  read: number;
  clicked: number;
  orders: number;
  revenue: number;
  published: boolean;
}

export interface NewsletterDeliveryCounts {
  sent: number;
  failed: number;
  skipped: number;
  unclear: number;
}

/** Whom a newsletter goes to. */
export interface NewsletterSelection {
  customerGroups: string[];
  recipientGroups: number[];
  customerStreams: number[];
}

/** An article of a newsletter: a chosen one or one the shop chooses when sending */
export interface NewsletterArticle {
  /** "fix" has a number; "random", "new" and "top" are chosen by the shop; others come from plugins */
  mode: string;
  number: string;
  /** Name when it was added; only for display */
  name: string;
}

export interface NewsletterArticles {
  id: number | null;
  type: 'articles';
  headline: string;
  articles: NewsletterArticle[];
}

export interface NewsletterVoucher {
  id: number | null;
  type: 'voucher';
  voucherId: number | null;
  headline: string;
  content: string;
}

/** Contents in their order. "text" stands for headline and content of the newsletter, "other" can only be moved. */
export type NewsletterElement = { id: number | null; type: 'text' } | NewsletterArticles | NewsletterVoucher | { id: number; type: 'other'; kind: string };

export interface NewsletterFields extends NewsletterSelection {
  subject: string;
  headline: string;
  content: string;
  senderMail: string;
  senderName: string;
  plainText: boolean;
  published: boolean;
  templateId: number;
  shopId: number;
  customerGroup: string;
  scheduledAt: string | null;
  /** Leave out addresses without a confirmed subscription */
  confirmedOnly: boolean;
  elements: NewsletterElement[];
}

/** Answer of GET, POST and PUT /v1/newsletters/{id}. */
export interface Newsletter extends NewsletterFields {
  id: number;
  status: NewsletterStatus;
  createdOn: string | null;
  /** Kinds of further contents that are not edited here, e.g. "ctLinks" */
  otherContents: string[];
  run: Run | null;
  statistics: {
    recipients: number;
    /** null: sent before the deliveries were recorded */
    deliveries: NewsletterDeliveryCounts | null;
    /** Since then only sums: the newsletter cannot be sent again */
    summedAt: string | null;
    read: number;
    clicked: number;
    tracking: boolean;
    orders: number;
    revenue: number;
  };
  changed: string;
}

export interface NewsletterSender {
  id: number;
  email: string;
  name: string;
}

export interface NewsletterGroup {
  id: number;
  name: string;
  recipients: number;
}

/** GET /v1/newsletters/form-options */
export interface NewsletterFormOptions {
  templates: Array<{ id: number; name: string }>;
  senders: NewsletterSender[];
  customerGroups: Array<{ key: string; name: string }>;
  recipientGroups: Array<{ id: number; name: string }>;
  currency: string | null;
  defaults: Partial<NewsletterFields>;
  tracking: boolean;
}

/** POST /v1/newsletters/recipient-count */
export interface NewsletterRecipientCount {
  total: number;
  unconfirmed: number;
  /** Addresses of the selection left out by confirmedOnly */
  excluded: number;
}

/** POST /v1/newsletters/preview */
export interface NewsletterPreview {
  subject: string | null;
  fromMail: string | null;
  fromName: string | null;
  text: string | null;
  /** null for a newsletter without HTML */
  html: string | null;
  hiddenSettings: string[];
  error: TemplateError | null;
}

/** Row of GET /v1/newsletters/recipients. */
export interface NewsletterRecipient {
  id: number;
  email: string;
  name: string | null;
  isCustomer: boolean;
  customerId: number | null;
  groupId: number | null;
  group: string | null;
  confirmed: boolean;
  confirmedAt: string | null;
  addedAt: string | null;
  lastNewsletterId: number | null;
  lastNewsletter: string | null;
}
