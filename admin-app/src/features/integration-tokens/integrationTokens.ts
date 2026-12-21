// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Access tokens of integrations (docs/BACKEND-ARCHITEKTUR.md, C1d).
import type { IntegrationToken } from '../../api/types/integration-tokens';

export type TokenStatus = 'active' | 'expired' | 'revoked';

export function tokenStatus(token: IntegrationToken, now: Date = new Date()): TokenStatus {
  if (token.revokedAt !== null) {
    return 'revoked';
  }
  if (token.expiresAt !== null && new Date(token.expiresAt).getTime() <= now.getTime()) {
    return 'expired';
  }

  return 'active';
}

/** Local date "YYYY-MM-DD", days after the given day (default expiry of a new token: one year). */
export function dateAfter(days: number, from: Date = new Date()): string {
  const date = new Date(from.getFullYear(), from.getMonth(), from.getDate() + days);
  const pad = (value: number): string => String(value).padStart(2, '0');

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function formatDateTime(value: string | null, locale: string): string {
  if (value === null) {
    return '–';
  }

  return new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
}
