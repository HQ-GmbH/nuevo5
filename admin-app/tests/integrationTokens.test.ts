// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { IntegrationToken } from '../src/api/types/integration-tokens';
import { dateAfter, formatDateTime, tokenStatus } from '../src/features/integration-tokens/integrationTokens';

function token(overrides: Partial<IntegrationToken> = {}): IntegrationToken {
  return {
    id: 1,
    name: 'ERP',
    prefix: 'nv5at_abcdefgh',
    role: { id: 1, name: 'local_admins' },
    createdBy: 1,
    createdAt: '2026-12-01T10:00:00+01:00',
    expiresAt: null,
    revokedAt: null,
    lastUsedAt: null,
    ...overrides,
  };
}

describe('integration tokens', () => {
  const now = new Date('2026-12-17T12:00:00+01:00');

  it('derives the status', () => {
    expect(tokenStatus(token(), now)).toBe('active');
    expect(tokenStatus(token({ expiresAt: '2026-12-31T23:59:59+01:00' }), now)).toBe('active');
    expect(tokenStatus(token({ expiresAt: '2026-12-16T23:59:59+01:00' }), now)).toBe('expired');
    expect(tokenStatus(token({ expiresAt: '2026-12-16T23:59:59+01:00', revokedAt: '2026-12-10T08:00:00+01:00' }), now)).toBe('revoked');
  });

  it('computes local dates', () => {
    expect(dateAfter(365, new Date(2026, 11, 17))).toBe('2027-12-17');
    expect(dateAfter(1, new Date(2026, 11, 31))).toBe('2027-01-01');
  });

  it('formats empty dates', () => {
    expect(formatDateTime(null, 'de')).toBe('–');
    expect(formatDateTime('2026-12-17T12:00:00Z', 'de')).toContain('2026');
  });
});
