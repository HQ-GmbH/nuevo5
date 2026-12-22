// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Pages that were not found, and missing pictures: input, readable addresses, texts for refusals, links of the checks.
import { describe, expect, it } from 'vitest';
import type { Problem } from '../src/api/client';
import images from '../src/features/missing-images/i18n';
import texts from '../src/features/not-found-pages/i18n';
import { readable, redirectProblem, wholeNumber } from '../src/features/not-found-pages/notFoundPages';
import { pageOf } from '../src/features/system-check/checks';

const problem = (values: Partial<Problem>): Problem => ({ status: 409, title: 'x', ...values }) as Problem;

describe('pages not found', () => {
  it('takes whole numbers only', () => {
    expect([' 30 ', 14, '', null, '1.5', '-3', 'x'].map(wholeNumber)).toEqual([30, 14, null, null, null, null, null]);
  });

  it('shows letters instead of codes, but nothing that hides or cannot be read', () => {
    expect(readable('/gr%C3%B6%C3%9Fe')).toBe('/größe');
    expect(readable('/%E2%80%AEgnp')).toBe('/%E2%80%AEgnp');
    expect(readable('/%FF')).toBe('/%FF');
  });

  it('has a text for every reason why an address cannot be redirected', () => {
    const keys = [problem({ code: 'taken' }), problem({ code: 'incomplete' }), problem({ status: 422, errors: [{ field: 'targetId', code: 'no_address' }] as Problem['errors'] }), problem({ status: 422, errors: [{ field: 'targetId', code: 'inactive' }] as Problem['errors'] })].map(redirectProblem);
    expect(keys).toEqual(['notFoundPages.redirect.taken', 'notFoundPages.redirect.incomplete', 'notFoundPages.redirect.noAddress', 'notFoundPages.redirect.targetInactive']);
    for (const key of keys) {
      const name = (key ?? '').split('.').at(-1) ?? '';
      expect([texts.de, texts.en].every((language) => name in language.notFoundPages.redirect)).toBe(true);
    }
    expect(redirectProblem(problem({ status: 404 }))).toBeNull();
  });

  it('is reached from the checks', () => {
    expect(pageOf('article-variant-image')?.to).toEqual({ name: 'missing-images', query: { tab: 'variants' } });
    expect(pageOf('article-image-file')?.to).toEqual({ name: 'missing-images', query: { tab: 'originals' } });
    expect(Object.keys(images.en.missingImages.tab)).toEqual(['variants', 'originals']);
  });
});
