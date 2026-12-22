// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { TemplateError } from '../client';
import type { FieldValue, Medium } from './common';

export type MailTemplateGroup = 'orderStatus' | 'paymentStatus' | 'system' | 'document' | 'user';

/** Entry of GET /v1/mail-templates. */
export interface MailTemplateListItem {
  id: number;
  /** Name the shop finds the template by, e.g. "sORDER" */
  name: string;
  group: MailTemplateGroup;
  /** Name of the state or document type */
  label: string | null;
  subject: string;
  isHtml: boolean;
  /** Changed or created in the backend */
  edited: boolean;
  attachments: number;
  deletable: boolean;
}

/** Answer of GET, POST and PUT /v1/mail-templates/{id}. */
export interface MailTemplate {
  id: number;
  name: string;
  group: MailTemplateGroup;
  label: string | null;
  fromMail: string;
  fromName: string;
  subject: string;
  content: string;
  contentHtml: string;
  isHtml: boolean;
  edited: boolean;
  nameEditable: boolean;
  deletable: boolean;
  attributes: Record<string, FieldValue>;
  changed: string;
}

/** Answer of GET and POST /v1/mail-templates/{id}/preview; the texts are null with an error. */
export interface MailTemplatePreview {
  shopId: number;
  subject: string | null;
  fromMail: string | null;
  fromName: string | null;
  text: string | null;
  /** null for a mail without HTML */
  html: string | null;
  /** Settings of the shop the preview does not show */
  hiddenSettings: string[];
  /** Fields the translation of the shop was used for */
  translatedFields: string[];
  error: TemplateError | null;
}

/** Entry of GET /v1/mail-templates/{id}/variables. */
export interface MailTemplateVariable {
  path: string;
  kind: 'value' | 'list' | 'setting';
  example: string;
  insert: string;
  group: string;
}

export interface MailTemplateAttachment {
  id: number;
  /** null: all shops */
  shopId: number | null;
  shop: string | null;
  /** null: the file no longer exists */
  medium: Medium | null;
}

/** Answer of POST /v1/mail-templates/delete. */
export interface MailTemplateDeleteResult {
  deleted: number[];
  notFound: number[];
  refused: Array<{ id: number; name: string; code: string }>;
}
