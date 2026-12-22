// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts for refusals of this module; everything else gets the general text.
import type { Problem } from '../../api/client';
import { problemKey } from '../../composables/useSave';

const CODES: Readonly<Record<string, string>> = {
  busy: 'categoryArticles.error.busy',
  has_subcategories: 'categoryArticles.error.subcategories',
  stream: 'categoryArticles.error.stream',
  blog: 'categoryArticles.error.blog',
  no_sorting: 'categoryArticles.error.noSorting',
};
const FIELD_CODES: Readonly<Record<string, string>> = {
  not_found: 'categoryArticles.error.gone',
  max: 'categoryArticles.error.gone',
};

export function articleProblemKey(problem: Problem): string {
  return CODES[problem.code ?? ''] ?? FIELD_CODES[problem.errors?.[0]?.code ?? ''] ?? problemKey(problem);
}
