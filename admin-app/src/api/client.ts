// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { apiUrl, type AdminConfig } from '../config';
import type { Usage, UsageSuggestion } from './types/common';

/** Error answer of the Admin API (RFC 9457). */
export interface Problem {
  type: string;
  title: string;
  status: number;
  detail?: string;
  /** Reason of some endpoints, e.g. "plugin_exists" in the plugin migration. */
  code?: string;
  /** Only with codes "period_too_long" and "too_many_rows" (reports): what is possible. */
  max?: number;
  /** Only with code "accounting_documents" (deleting an order): numbers of the documents that keep it. */
  documents?: string[];
  /** Only with code "not_enough_stock" (converting a cancelled order, C3b7): numbers of the products. */
  numbers?: string[];
  /** Only with status 422: one entry per field (docs/admin-api/README.md, "Fehler"). */
  errors?: FieldError[];
  /** Only with code "changed": current state of the record, to be compared, not shown. */
  changed?: string | null;
  /** Only with code "in_use": where the record is used (ConfirmDialog, useDelete). */
  usages?: Usage[];
  /** Only with code "in_use": deleting works with ?force=1 after a confirmation. */
  forceable?: boolean;
  suggestion?: UsageSuggestion;
  /** Plugin the form belongs to (code "plugin_form", settings) or that failed ("plugin_failed", "plugin_aborted"). */
  plugin?: string | null;
  /** With code "plugin_failed": message of the plugin, plain text; null for program errors. Plugin migration: path or technical message. */
  reason?: string | null;
  /** Only with code "required_by": active plugins that need this one. */
  plugins?: Array<{ name: string; label: string }>;
  /** Only with code "archive_invalid": why the ZIP file was refused, see archive.ts. */
  archive?: { reason: string; entry: string | null };
  /** Only with code "template_error" (mail templates): texts Smarty cannot process. */
  templateErrors?: TemplateError[];
  /** With code "template_error" of product exports: the draft can be saved with ignoreTemplateErrors. */
  ignorable?: boolean;
  /** Only with code "rate_limit" (test mails): seconds until the next attempt. */
  retryAfter?: number;
}

/** Mistake in a Smarty text: syntax, a function that is not available here ("blocked"), or found while running it. */
export interface TemplateError {
  /** Empty if the mistake belongs to no single field */
  field: string;
  code: 'syntax' | 'blocked' | 'runtime';
  line: number | null;
  message: string;
}

export interface FieldError {
  field: string;
  code: string;
  /** What in the value the code is about, e.g. an unknown column of own SQL */
  term?: string;
}

export class ApiError extends Error {
  /** $path: address of the request below "/v1" */
  constructor(public readonly problem: Problem, public readonly path = '') {
    super(problem.detail ?? problem.title);
    this.name = 'ApiError';
  }

  get status(): number {
    return this.problem.status;
  }
}

/** Gets method, path, body and answer of a request that has deleted something. */
export type DeletionListener = (method: string, path: string, body: unknown, answer: unknown) => void;

export type Fetch = (input: string, init?: RequestInit) => Promise<Response>;

/** An answer read ahead is only used while it is fresh */
const AHEAD_MS = 10_000;
const UNSAFE = new Set(['POST', 'PUT', 'PATCH', 'DELETE']);

/**
 * Small client for the Admin API: same-origin cookies, JSON, CSRF token on writing requests,
 * errors as ApiError. Calls onUnauthorized when the session has ended.
 */
export class AdminApiClient {
  private csrfToken: string | null = null;
  private askPassword: (() => Promise<boolean>) | null = null;
  private deleted: DeletionListener = () => {};
  private readonly ahead = new Map<string, { answer: Promise<unknown>; until: number }>();

  constructor(
    private readonly config: AdminConfig,
    private readonly fetchImpl: Fetch = (input, init) => fetch(input, init),
    private readonly onUnauthorized: () => void = () => {},
  ) {}

  setCsrfToken(token: string | null): void {
    this.csrfToken = token;
  }

  /**
   * Critical actions answer 403 with code "password_required" until the user has confirmed the own password. Then $ask
   * opens the question; true: the request is sent once more. Without an answer the error has the code
   * "password_cancelled".
   */
  setPasswordPrompt(ask: (() => Promise<boolean>) | null): void {
    this.askPassword = ask;
  }

  /** Called after every successful DELETE, and POST to ".../delete" or ".../batch-delete" (deletedRecords.ts). */
  setDeletionListener(listener: DeletionListener): void {
    this.deleted = listener;
  }

  /**
   * Sends a GET whose answer the page needs in a moment, while it still waits for something else. The next get() of the
   * same address takes the answer, also a failed one.
   */
  readAhead(path: string): void {
    const answer = this.request<unknown>('GET', path);
    answer.catch(() => undefined);
    this.ahead.set(path, { answer, until: Date.now() + AHEAD_MS });
  }

  get<T>(path: string): Promise<T> {
    const early = this.ahead.get(path);
    if (early !== undefined) {
      this.ahead.delete(path);
      if (early.until > Date.now()) {
        return early.answer as Promise<T>;
      }
    }

    return this.request<T>('GET', path);
  }

  post<T>(path: string, body?: unknown): Promise<T> {
    return this.request<T>('POST', path, body);
  }

  put<T>(path: string, body?: unknown): Promise<T> {
    return this.request<T>('PUT', path, body);
  }

  patch<T>(path: string, body?: unknown): Promise<T> {
    return this.request<T>('PATCH', path, body);
  }

  /** PUT that the browser finishes although the page is being left; the answer is not of interest. At most 64 kB. */
  putOnLeave(path: string, body: unknown): void {
    this.send('PUT', path, body, true).catch(() => undefined);
  }

  delete<T>(path: string): Promise<T> {
    return this.request<T>('DELETE', path);
  }

  /** A file, e.g. a PDF that the server makes from data of the form; errors come as with the other requests. */
  async download(method: 'GET' | 'POST', path: string, body?: unknown): Promise<Blob> {
    return this.withPassword(async () => (await this.send(method, path, body)).blob());
  }

  async request<T>(method: string, path: string, body?: unknown): Promise<T> {
    if (UNSAFE.has(method)) {
      // may change what was read
      this.ahead.clear();
    }
    return this.withPassword(async () => {
      const response = await this.send(method, path, body);
      const answer: unknown = response.status === 204 ? undefined : await response.json().catch(() => null);
      if (method === 'DELETE' || (method === 'POST' && /\/(?:batch-)?delete(?:\?|$)/.test(path))) {
        this.deleted(method, path, body, answer);
      }

      return answer as T;
    });
  }

  private async withPassword<T>(send: () => Promise<T>): Promise<T> {
    try {
      return await send();
    } catch (error) {
      if (this.askPassword === null || !(error instanceof ApiError) || error.status !== 403 || error.problem.code !== 'password_required') {
        throw error;
      }
      if (!(await this.askPassword())) {
        throw new ApiError({ ...error.problem, code: 'password_cancelled' }, error.path);
      }

      return send();
    }
  }

  private async send(method: string, path: string, body?: unknown, keepalive = false): Promise<Response> {
    const headers: Record<string, string> = { Accept: 'application/json' };
    // Files go as multipart/form-data; the browser sets the Content-Type with the boundary itself.
    const isForm = typeof FormData !== 'undefined' && body instanceof FormData;
    if (body !== undefined && !isForm) {
      headers['Content-Type'] = 'application/json';
    }
    if (UNSAFE.has(method) && this.csrfToken !== null) {
      headers['X-CSRF-Token'] = this.csrfToken;
    }

    let response: Response;
    try {
      response = await this.fetchImpl(apiUrl(this.config, path), {
        method,
        headers,
        body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
        credentials: 'same-origin',
        cache: 'no-store',
        ...(keepalive ? { keepalive } : {}),
      });
    } catch {
      throw new ApiError({ type: 'about:blank', title: 'Network Error', status: 0 }, path);
    }

    if (!response.ok) {
      const data: unknown = await response.json().catch(() => null);
      const problem = isProblem(data) ? data : { type: 'about:blank', title: response.statusText || 'Error', status: response.status };
      if (response.status === 401 && path !== '/auth/login') {
        this.onUnauthorized();
      }
      throw new ApiError(problem, path);
    }

    return response;
  }
}

function isProblem(value: unknown): value is Problem {
  return typeof value === 'object' && value !== null
    && typeof (value as Problem).title === 'string' && typeof (value as Problem).status === 'number';
}
