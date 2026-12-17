// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { apiUrl, legacyBackendUrl, parseConfig } from '../src/config';

describe('parseConfig', () => {
  it('uses defaults without config', () => {
    expect(parseConfig(null)).toEqual({ baseUrl: '', adminPath: 'admin', apiPath: 'admin-api', legacyBackendPath: 'backend' });
    expect(parseConfig('{broken')).toEqual(parseConfig(null));
  });

  it('reads configured paths and base URL', () => {
    const config = parseConfig('{"baseUrl":"/shop/","adminPath":"verwaltung","apiPath":"verwaltung-api","legacyBackendPath":"backend"}');
    expect(config.baseUrl).toBe('/shop');
    expect(apiUrl(config, '/me')).toBe('/shop/verwaltung-api/v1/me');
    expect(legacyBackendUrl(config)).toBe('/shop/backend/');
  });

  it('rejects unsafe values', () => {
    const config = parseConfig('{"baseUrl":"https://evil.example","adminPath":"../x","apiPath":"A B"}');
    expect(config.baseUrl).toBe('');
    expect(config.adminPath).toBe('admin');
    expect(config.apiPath).toBe('admin-api');
  });
});
