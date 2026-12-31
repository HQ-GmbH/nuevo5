// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { TemplateError } from '../client';

/** Answer of GET and PUT /v1/document-types/logo-text/{shopId}. */
export interface DocumentLogoText {
  shopId: number;
  /** Empty: the name of the shop */
  text: string;
  shopName: string;
  changed: string;
}

/** Entry of GET /v1/document-types. */
export interface DocumentTypeListItem {
  id: number;
  name: string;
  /** Name in the language of the user */
  label: string;
  /** Technical name, null for old types without one */
  key: string | null;
  numbers: string;
  template: string;
  /** Type of the shop */
  delivered: boolean;
  documentCount: number;
  deletable: boolean;
}

export interface DocumentNumberRange {
  name: string;
  description: string;
  /** Next number */
  next: number;
  kind: string;
  /** Document types with this range */
  usedBy: Array<{ id: number; name: string }>;
}

/** Answer of GET /v1/document-types/options. */
export interface DocumentTypeOptions {
  numberRanges: DocumentNumberRange[];
  /** missingIn: names of the shops whose theme does not have the file */
  templates: Array<{ file: string; missingIn: string[] }>;
  placeholders: Array<{ code: string; name: string; example: string }>;
}

export interface DocumentElement {
  name: string;
  /** HTML with Smarty */
  value: string;
  /** CSS */
  style: string;
  /** Element of the core, false: of a plugin */
  standard: boolean;
}

/** Answer of GET, POST and PUT of a document type. */
export interface DocumentType {
  id: number;
  name: string;
  key: string | null;
  numbers: string;
  template: string;
  left: number;
  right: number;
  top: number;
  bottom: number;
  pageBreak: number;
  elements: DocumentElement[];
  delivered: boolean;
  documentCount: number;
  deletable: boolean;
  keyEditable: boolean;
  /** Has the number of the invoice (cancellation without the e-invoice) */
  sharesInvoiceNumber: boolean;
  changed: string;
}

export interface DocumentMargins {
  left: number;
  right: number;
  top: number;
  bottom: number;
}

/** Answer of GET and POST /v1/document-types/{id}/preview. */
export interface DocumentPreview {
  shopId: number;
  /** null if there is an error */
  html: string | null;
  error: TemplateError | null;
  /** In mm; not part of html */
  margins: DocumentMargins;
  /** Settings shown as [name] */
  hiddenSettings: string[];
  unavailableImages: Array<{ url: string; reason: 'host' | 'missing' }>;
  translatedFields: string[];
}
