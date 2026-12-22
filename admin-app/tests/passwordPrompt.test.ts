// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it, vi } from 'vitest';
import { AdminApiClient, ApiError } from '../src/api/client';
import { askForPassword, passwordQuestion } from '../src/passwordPrompt';

const CONFIG = { baseUrl: '', adminPath: 'admin', apiPath: 'admin-api' } as unknown as ConstructorParameters<typeof AdminApiClient>[0];
const json = (status: number, body: unknown): Response => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
const required = (): Response => json(403, { type: 'about:blank', title: 'Forbidden', status: 403, code: 'password_required' });

describe('confirmation of the password', () => {
  it('sends the request again after the confirmation', async () => {
    const fetchImpl = vi.fn().mockResolvedValueOnce(required()).mockResolvedValueOnce(json(200, { ok: true }));
    const client = new AdminApiClient(CONFIG, fetchImpl);
    const ask = vi.fn().mockResolvedValue(true);
    client.setPasswordPrompt(ask);
    await expect(client.put('/users/3', { name: 'x' })).resolves.toEqual({ ok: true });
    expect(ask).toHaveBeenCalledTimes(1);
    expect(fetchImpl.mock.calls[1]).toEqual(fetchImpl.mock.calls[0]);
  });

  it('reports a cancelled question and asks only once', async () => {
    const client = new AdminApiClient(CONFIG, vi.fn().mockResolvedValue(required()));
    client.setPasswordPrompt(() => Promise.resolve(false));
    await expect(client.delete('/users/3')).rejects.toMatchObject({ problem: { status: 403, code: 'password_cancelled' } });
  });

  it('does not ask a second time for the same request', async () => {
    const ask = vi.fn().mockResolvedValue(true);
    const client = new AdminApiClient(CONFIG, vi.fn().mockImplementation(() => Promise.resolve(required())));
    client.setPasswordPrompt(ask);
    await expect(client.delete('/users/3')).rejects.toBeInstanceOf(ApiError);
    expect(ask).toHaveBeenCalledTimes(1);
  });

  it('leaves other refusals alone', async () => {
    const ask = vi.fn();
    const client = new AdminApiClient(CONFIG, vi.fn().mockResolvedValue(json(403, { type: 'about:blank', title: 'Forbidden', status: 403, code: 'role_exceeds' })));
    client.setPasswordPrompt(ask);
    await expect(client.delete('/users/3')).rejects.toMatchObject({ problem: { code: 'role_exceeds' } });
    expect(ask).not.toHaveBeenCalled();
  });

  it('shares one question between requests at the same time', async () => {
    const first = askForPassword();
    expect(askForPassword()).toBe(first);
    passwordQuestion.value?.answer(true);
    await expect(first).resolves.toBe(true);
    expect(passwordQuestion.value).toBeNull();
  });
});
