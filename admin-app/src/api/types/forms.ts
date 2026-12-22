// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { FieldValue } from './common';

/** Row of GET /v1/forms. */
export interface ShopFormListItem {
  id: number;
  name: string;
  /** Recipients, separated by commas */
  email: string;
  active: boolean;
  fieldCount: number;
  /** Empty: every shop */
  shopIds: number[];
  /** Names of the shops */
  shops: string[];
}

export interface ShopFormField {
  id: number;
  /** Two names with a semicolon for the type "text2" */
  name: string;
  label: string;
  type: string;
  class: string;
  value: string;
  note: string;
  errorMessage: string;
  required: boolean;
  position: number;
  changed: string;
}

/** Place in the mail the shop does not replace */
export interface ShopFormMailProblem {
  field: 'emailSubject' | 'emailTemplate';
  code: 'unknown' | 'smarty' | 'html';
  line: number;
  text: string;
  /** What was probably meant */
  suggestion: string | null;
}

/** GET /v1/forms/{id}, also the answer to changes of its fields. */
export interface ShopForm {
  id: number;
  name: string;
  active: boolean;
  email: string;
  emailSubject: string;
  emailTemplate: string;
  /** HTML above the form */
  text: string;
  /** HTML after the form was sent */
  text2: string;
  metaTitle: string;
  metaKeywords: string;
  metaDescription: string;
  shopIds: number[];
  attributes: Record<string, FieldValue>;
  fields: ShopFormField[];
  mailProblems: ShopFormMailProblem[];
  /** Address in every active shop that shows the form; empty for inactive forms */
  addresses: Array<{ shopId: number; shop: string; url: string; seo: boolean }>;
  changed: string;
}

/** POST /v1/forms/{id}/preview */
export interface ShopFormPreview {
  shopId: number;
  title: string;
  html: string;
  /** Empty without a text after sending */
  confirmationHtml: string;
  themeStyles: boolean;
  /** Texts that come from a translation; "fields" for the fields */
  translated: string[];
  mail: {
    from: string;
    to: string[];
    /** null: no field of the type "email" */
    replyTo: string | null;
    subject: string;
    text: string;
    problems: ShopFormMailProblem[];
  };
}

/** POST /v1/forms/delete */
export interface ShopFormDeleteResult {
  deleted: number[];
  notFound: number[];
  inUse: Array<{ id: number; name: string; forceable: boolean }>;
}
