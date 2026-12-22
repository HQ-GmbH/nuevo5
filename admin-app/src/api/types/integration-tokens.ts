// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
/** Entry of GET /v1/integration-tokens (schema IntegrationToken). */
export interface IntegrationToken {
  id: number;
  name: string;
  prefix: string;
  role: { id: number; name: string | null };
  createdBy: number | null;
  createdAt: string;
  expiresAt: string | null;
  revokedAt: string | null;
  lastUsedAt: string | null;
}

/** Answer of POST /v1/integration-tokens: the token is only in this answer. */
export interface CreatedIntegrationToken {
  id: number;
  token: string;
  expiresAt: string | null;
}

/** Entry of GET /v1/roles. */
export interface BackendRole {
  id: number;
  name: string;
  description: string;
  enabled: boolean;
  admin: boolean;
  /** The signed-in user has all rights of the role and may use it; missing with an older server */
  editable?: boolean;
}
