// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Availability notifications (docs/admin-api/stock-notifications.md)
import type { CronjobSummary } from './common';

/** What happens next: see docs/admin-api/stock-notifications.md */
export type StockNotificationState = 'done' | 'missing' | 'inactive' | 'disabled' | 'waiting' | 'ready';

/** Row of GET /v1/stock-notifications/articles. */
export interface StockNotificationArticle {
  articleNumber: string;
  articleId: number | null;
  article: string | null;
  variant: string | null;
  waiting: number;
  sent: number;
  lastRegistered: string | null;
  stock: number | null;
  state: StockNotificationState;
}

/** Row of GET /v1/stock-notifications. */
export interface StockNotification {
  id: number;
  date: string | null;
  email: string;
  articleNumber: string;
  articleId: number | null;
  article: string | null;
  sent: boolean;
  sentAt: string | null;
  shopId: number | null;
  shop: string | null;
  customer: { id: number; number: string; name: string } | null;
}

/** GET /v1/stock-notifications/overview */
export interface StockNotificationOverview {
  waiting: number;
  sent: number;
  /** Article numbers somebody waits for */
  articles: number;
  cronjob: CronjobSummary | null;
  /** 0: registrations are kept */
  retentionDays: number;
  changed: string;
}
