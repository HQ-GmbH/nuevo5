// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Without the interface: input of the settings and texts for refused redirects.
import type { Problem } from '../../api/client';

export const MAX_DAYS = 365;

/** Whole number of the field, null if it is none; the server checks the limits. */
export function wholeNumber(value: string | number | null): number | null {
  const text = String(value ?? '').trim();

  return /^\d{1,6}$/.test(text) ? Number(text) : null;
}

/** Encoded letters in a readable form; the address itself if it cannot be decoded or would show control characters. */
export function readable(path: string): string {
  try {
    const text = decodeURI(path);

    return /[\p{Cc}\p{Cf}]/u.test(text) ? path : text;
  } catch {
    return path;
  }
}

/** Own text for a refusal, null: the general one. */
export function redirectProblem(problem: Problem): string | null {
  if (problem.status === 409 && (problem.code === 'taken' || problem.code === 'incomplete')) {
    return `notFoundPages.redirect.${problem.code}`;
  }

  if (problem.status !== 422) {
    return null;
  }
  if (problem.errors?.some((error) => error.code === 'inactive')) {
    return 'notFoundPages.redirect.targetInactive';
  }

  return problem.errors?.some((error) => error.code === 'no_address') ? 'notFoundPages.redirect.noAddress' : null;
}
