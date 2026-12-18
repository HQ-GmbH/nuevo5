// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception

/**
 * Settings the server writes into the page (Nuevo5\AdminApi\Http\AdminPageHandler) as JSON,
 * so the backend uses no fixed paths (docs/BACKEND-ARCHITEKTUR.md, "Eigener Pfad").
 */
export interface AdminConfig {
  /** Base URL of the installation without trailing slash, e.g. "" or "/shop". */
  baseUrl: string;
  /** Path of the new backend, e.g. "admin". */
  adminPath: string;
  /** Path of the Admin API, e.g. "admin-api". */
  apiPath: string;
  /** Path of the Ext JS backend. */
  legacyBackendPath: string;
}

const DEFAULTS: AdminConfig = { baseUrl: '', adminPath: 'admin', apiPath: 'admin-api', legacyBackendPath: 'backend' };

const SEGMENT = /^[a-z0-9][a-z0-9-]{0,62}$/;

export function parseConfig(json: string | null | undefined): AdminConfig {
  if (!json) {
    return { ...DEFAULTS };
  }
  let raw: unknown;
  try {
    raw = JSON.parse(json);
  } catch {
    return { ...DEFAULTS };
  }
  if (typeof raw !== 'object' || raw === null) {
    return { ...DEFAULTS };
  }
  const value = raw as Record<string, unknown>;
  const segment = (key: keyof AdminConfig): string => {
    const candidate = value[key];
    return typeof candidate === 'string' && SEGMENT.test(candidate) ? candidate : DEFAULTS[key];
  };
  const baseUrl = typeof value.baseUrl === 'string' && /^(\/[^\s"'<>]*)?$/.test(value.baseUrl)
    ? value.baseUrl.replace(/\/+$/, '')
    : '';

  return {
    baseUrl,
    adminPath: segment('adminPath'),
    apiPath: segment('apiPath'),
    legacyBackendPath: segment('legacyBackendPath'),
  };
}

export function readConfig(): AdminConfig {
  return parseConfig(document.getElementById('nuevo5-admin-config')?.textContent);
}

export function apiUrl(config: AdminConfig, path: string): string {
  return `${config.baseUrl}/${config.apiPath}/v1${path}`;
}

export function legacyBackendUrl(config: AdminConfig): string {
  return `${config.baseUrl}/${config.legacyBackendPath}/`;
}

/** Licence texts of the npm packages bundled into the built backend (written by the build). */
export function thirdPartyLicensesUrl(config: AdminConfig): string {
  return `${config.baseUrl}/web/admin/THIRD-PARTY-LICENSES.txt`;
}
