// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Variants without a picture and pictures without a file (docs/admin-api/missing-images.md)

/** Row of GET /v1/missing-images/variants. */
export interface VariantWithoutImage {
  id: number;
  articleId: number;
  article: string;
  variant: string | null;
  number: string;
  manufacturer: string | null;
  /** The shop shows a picture of the article instead */
  articleImage: boolean;
  othersHaveImage: boolean;
}

/** Row of GET /v1/missing-images/originals. */
export interface ImageWithoutFile {
  id: number;
  articleId: number;
  article: string;
  number: string | null;
  active: boolean;
  cover: boolean;
  path: string | null;
  reason: 'no_record' | 'no_file';
}
