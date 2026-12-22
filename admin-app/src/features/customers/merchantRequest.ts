// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { ApiError } from '../../api/client';

/** Key of the text for a request for a merchant group that could not be read or answered. */
export function merchantRequestError(error: unknown): string {
  if (!(error instanceof ApiError)) {
    return 'merchantRequest.error.failed';
  }
  const code = { no_request: 'noRequest', changed: 'changed', group_missing: 'groupMissing', send_failed: 'sendFailed' }[error.problem.code ?? ''];

  return `merchantRequest.error.${code ?? ({ 0: 'offline', 403: 'forbidden', 422: 'invalid' }[error.status] ?? 'failed')}`;
}
