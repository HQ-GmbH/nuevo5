// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception

/** Answer of POST /v1/auth/login and GET /v1/me (docs/admin-api/openapi.yaml, schema Session). */
export interface SessionData {
  user: {
    id: number;
    username: string;
    name: string;
    email: string;
    locale: string | null;
    role: { id: number; name: string } | null;
  };
  csrfToken: string;
  paths: { admin: string; adminApi: string; legacyBackend: string };
}

/** Entry of GET /v1/menu (schema MenuItem). */
export interface MenuItem {
  id: number;
  label: string;
  icon: string | null;
  controller: string | null;
  action: string | null;
  shortcut: string | null;
  target: 'legacy';
  hasLegacyHandler: boolean;
  children: MenuItem[];
}
