// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Reviews of articles (docs/admin-api/reviews.md)

/** Row of GET /v1/reviews. */
export interface ReviewListItem {
  id: number;
  date: string | null;
  /** Visible in the shop */
  active: boolean;
  points: number;
  headline: string;
  comment: string;
  author: string;
  articleId: number;
  article: string | null;
  shopId: number | null;
  shop: string | null;
  /** Verified purchase, set by the shop only */
  verified: boolean;
  answered: boolean;
}

/** GET /v1/reviews/{id} */
export interface Review extends ReviewListItem {
  articleActive: boolean;
  email: string;
  /** HTML */
  answer: string | null;
  answerDate: string | null;
  /** null without a customer or without the right to see customers */
  customer: { id: number; number: string; name: string } | null;
  /** Order that proves the purchase; null without the right to see orders */
  order: { id: number; number: string; date: string | null } | null;
  changed: string;
}

export interface ReviewApproveResult {
  changed: number[];
  notFound: number[];
}

export interface ReviewDeleteResult {
  deleted: number[];
  notFound: number[];
}
