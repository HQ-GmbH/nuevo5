// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it, vi } from 'vitest';
import { AdminApiClient, ApiError, type Fetch } from '../src/api/client';
import { parseConfig } from '../src/config';

function json(status: number, body: unknown, type = 'application/json'): Response {
  return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': type } });
}

describe('AdminApiClient', () => {
  const config = parseConfig('{"baseUrl":"/shop"}');

  it('sends JSON and the CSRF token only on writing requests', async () => {
    const calls: Array<[string, RequestInit | undefined]> = [];
    const fetchImpl: Fetch = async (input, init) => {
      calls.push([input, init]);
      return json(200, { ok: true });
    };
    const client = new AdminApiClient(config, fetchImpl);
    client.setCsrfToken('token-1');

    await client.get('/me');
    await client.post('/auth/logout');
    await client.post('/auth/login', { username: 'a', password: 'b' });

    expect(calls[0]?.[0]).toBe('/shop/admin-api/v1/me');
    expect((calls[0]?.[1]?.headers as Record<string, string>)['X-CSRF-Token']).toBeUndefined();
    expect((calls[1]?.[1]?.headers as Record<string, string>)['X-CSRF-Token']).toBe('token-1');
    expect(calls[2]?.[1]?.body).toBe('{"username":"a","password":"b"}');
    expect(calls[2]?.[1]?.credentials).toBe('same-origin');
  });

  it('turns problem answers into ApiError and reports expired sessions', async () => {
    const onUnauthorized = vi.fn();
    const client = new AdminApiClient(config, async () => json(401, { type: 'about:blank', title: 'Unauthorized', status: 401 }, 'application/problem+json'), onUnauthorized);

    await expect(client.get('/me')).rejects.toBeInstanceOf(ApiError);
    expect(onUnauthorized).toHaveBeenCalledTimes(1);

    await expect(client.post('/auth/login', {})).rejects.toMatchObject({ status: 401 });
    expect(onUnauthorized).toHaveBeenCalledTimes(1);
  });

  it('reports network errors with status 0', async () => {
    const client = new AdminApiClient(config, async () => {
      throw new TypeError('offline');
    });
    await expect(client.get('/me')).rejects.toMatchObject({ status: 0 });
  });

  it('reads answers ahead for the next request of the same address only', async () => {
    const calls: string[] = [];
    const client = new AdminApiClient(config, async (input, init) => {
      calls.push(`${init?.method} ${input.replace('/shop/admin-api/v1', '')}`);
      return input.endsWith('/gone') ? json(404, { type: 'about:blank', title: 'Not Found', status: 404 }) : json(200, { call: calls.length });
    });

    client.readAhead('/orders/1');
    client.readAhead('/gone');
    await expect(client.get('/orders/1')).resolves.toEqual({ call: 1 });
    await expect(client.get('/gone')).rejects.toMatchObject({ status: 404 });
    expect(calls).toEqual(['GET /orders/1', 'GET /gone']);
    // taken once
    await expect(client.get('/orders/1')).resolves.toEqual({ call: 3 });

    // a writing request may have changed the record
    client.readAhead('/orders/1');
    await client.put('/orders/1', {});
    await expect(client.get('/orders/1')).resolves.toEqual({ call: 6 });

    vi.useFakeTimers();
    try {
      client.readAhead('/orders/1');
      vi.advanceTimersByTime(10_000);
      await expect(client.get('/orders/1')).resolves.toEqual({ call: 8 });
    } finally {
      vi.useRealTimers();
    }
  });

  it('accepts 204 without body', async () => {
    const client = new AdminApiClient(config, async () => new Response(null, { status: 204 }));
    await expect(client.post('/auth/logout')).resolves.toBeUndefined();
  });

  it('downloads files and still reports errors as problems', async () => {
    const calls: Array<[string, RequestInit | undefined]> = [];
    const answers = [new Response('%PDF-1.7', { status: 200, headers: { 'Content-Type': 'application/pdf' } }), json(409, { type: 'about:blank', title: 'Conflict', status: 409, code: 'template_error' })];
    const client = new AdminApiClient(config, async (input, init) => {
      calls.push([input, init]);
      return answers.shift() as Response;
    });
    client.setCsrfToken('token-1');

    const file = await client.download('POST', '/document-types/1/preview-pdf', { values: {} });
    expect(await file.text()).toBe('%PDF-1.7');
    expect(file.type).toBe('application/pdf');
    expect((calls[0]?.[1]?.headers as Record<string, string>)['X-CSRF-Token']).toBe('token-1');
    await expect(client.download('GET', '/document-types/1/preview-pdf')).rejects.toMatchObject({ status: 409, problem: { code: 'template_error' } });
  });

  it('sends files as form data without a JSON content type', async () => {
    let init: RequestInit | undefined;
    const client = new AdminApiClient(config, async (_input, requestInit) => {
      init = requestInit;
      return json(201, { id: 'x' });
    });
    client.setCsrfToken('token-2');
    const form = new FormData();
    form.append('plugin', new Blob(['zip']), 'Plugin.zip');

    await client.post('/plugin-migration/jobs', form);

    const headers = init?.headers as Record<string, string>;
    expect(init?.body).toBe(form);
    expect(headers['Content-Type']).toBeUndefined();
    expect(headers['X-CSRF-Token']).toBe('token-2');
  });
});
