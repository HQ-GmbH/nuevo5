// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Links of banners, pictures of sliders and what is checked before saving. tests/fixtures/shared/emotion-links.json is
// also checked by EmotionListsTest of the server.
import { describe, expect, it, vi } from 'vitest';
import type { Medium } from '../src/api/types/common';
import { type LinkChoice, linkError, type LinkUse, readLink, writeLink } from '../src/features/emotion-elements-catalog/bannerLinks';
import { addSlides, numberSlides, readSlides, repeatedSlides, wrongSlideLinks } from '../src/features/emotion-elements-catalog/bannerSlides';
import { validateBanner, validateBannerSlider } from '../src/features/emotion-elements-catalog/bannerTypes';
import { useLinkNames } from '../src/features/emotion-elements-catalog/linkNames';
import links from './fixtures/shared/emotion-links.json';

const medium = (mediaId: number, more: Partial<Medium> = {}): Medium => ({ mediaId, type: 'IMAGE', file: `media/image/${mediaId}.jpg`, name: `n${mediaId}`, ...more } as Medium);

describe('links', () => {
  it.each(links)('checks $link like the server', ({ link, banner, slide }) => {
    expect([linkError(link, 'banner'), linkError(link, 'slide')]).toEqual([banner, slide]);
  });

  it('needs a link only for an area', () => {
    expect((['banner', 'area', 'slide'] as const).map((use) => linkError('', use))).toEqual([null, 'required', null]);
  });

  it.each<[LinkUse, string, LinkChoice]>([
    ['banner', '', { target: 'none', value: null }],
    ['banner', 'shopware.php?sViewport=cat&sCategory=5', { target: 'category', value: 5 }],
    ['banner', 'shopware.php?sViewport=detail&sArticle=7', { target: 'article', value: 7 }],
    ['banner', '/angebote', { target: 'page', value: '/angebote' }],
    ['banner', 'https://example.com/', { target: 'external', value: 'https://example.com/' }],
    ['area', 'shopware.php?sViewport=cat&sCategory=5', { target: 'category', value: 5 }],
    ['area', 'SW10001', { target: 'article', value: 'SW10001' }],
    ['slide', '/angebote', { target: 'page', value: '/angebote' }],
  ])('reads and writes the choice of the %s link "%s" without changing it', (use, link, choice) => {
    expect(readLink(link, use)).toEqual(choice);
    expect(writeLink(choice, use)).toBe(link);
  });

  it('shows other stored links as they are', () => {
    for (const [use, link] of [['banner', 'SW10001'], ['banner', 'angebote.html'], ['slide', 'shopware.php?sViewport=cat&sCategory=5'], ['slide', 'HTTPS://example.com']] as const) {
      expect(readLink(link, use), link).toEqual({ target: 'other', value: link });
      expect(writeLink({ target: 'other', value: link }, use)).toBe(link);
    }
    expect(readLink('shopware.php?sViewport=cat&sCategory=5&sPage=2', 'banner').target).toBe('page');
    expect(readLink('shopware.php?sViewport=cat&sCategory=0', 'banner').target).toBe('page');
  });

  it('completes typed addresses', () => {
    expect(['angebote', ' /angebote ', 'www.example.com', 'https://example.com', ''].map((value) => writeLink({ target: 'page', value }, 'slide'))).toEqual(['/angebote', '/angebote', 'https://www.example.com', 'https://example.com', '']);
    expect(['example.com', 'HTTPS://Example.com/A', 'a@example.com'].map((value) => writeLink({ target: 'external', value }, 'banner'))).toEqual(['https://example.com', 'https://Example.com/A', 'mailto:a@example.com']);
    expect(writeLink({ target: 'category', value: null }, 'banner')).toBe('');
  });
});

describe('names of links', () => {
  it('asks for each record once, also for deleted ones and after an error', async () => {
    const resolve = vi.fn((type: string) => (type === 'category' ? Promise.reject(new Error('offline')) : Promise.resolve({ items: new Map([['SW1', { value: 'SW1', label: 'Hut' }]]), forbidden: false })));
    const names = useLinkNames({ resolve } as never);
    const all = ['SW1', 'gone', 'SW1', 'shopware.php?sViewport=cat&sCategory=5', '/angebote', ''];
    await Promise.all([names.learn(all), names.learn(all)]);
    await names.learn(all);
    expect(resolve.mock.calls).toEqual([['category', 'id', [5]], ['variant', 'number', ['SW1', 'gone']]]);
    expect(all.map((link) => names.nameOf(readLink(link, 'area')))).toEqual(['Hut', undefined, 'Hut', undefined, undefined, undefined]);
  });
});

describe('slides', () => {
  const slide = (mediaId: number, link: unknown = '', position: unknown = 0) => ({ position, path: `media/image/${mediaId}.jpg`, mediaId, link });

  it('reads lists only', () => {
    const rows = [slide(1)];
    expect([readSlides(rows), readSlides(null), readSlides('x'), readSlides([1] as never)]).toEqual([rows, null, null, null]);
  });

  it('numbers slides and keeps those that are right', () => {
    const rows = [slide(1, '', '0'), slide(2, '', 1), { ...slide(3, '', 7), extra: 'x' }];
    const numbered = numberSlides(rows);
    expect([numbered[0] === rows[0], numbered[1] === rows[1]]).toEqual([true, true]);
    expect(numbered[2]).toEqual({ ...rows[2], position: 2 });
  });

  it('adds each picture once and only pictures', () => {
    const rows = [slide(1)];
    const result = addSlides(rows, [medium(1), medium(2), medium(2), medium(3, { type: 'VIDEO' }), medium(4, { type: 'UNKNOWN', file: 'media/unknown/4.SVG' }), medium(5)], 3);
    expect(result.slides[0]).toBe(rows[0]);
    expect(result.slides.slice(1)).toEqual([
      { position: 1, path: 'media/image/2.jpg', link: '', altText: '', title: '', mediaId: 2 },
      { position: 2, path: 'media/unknown/4.SVG', link: '', altText: '', title: '', mediaId: 4 },
    ]);
    expect([result.twice.map(({ mediaId }) => mediaId), result.left]).toEqual([[1, 2], 1]);
  });

  it('finds repeated pictures', () => {
    expect(repeatedSlides([slide(1), slide(2), { ...slide(1), mediaId: '1' }, { path: '' }, { path: '' }])).toEqual([0]);
  });

  it('counts each stored link once', () => {
    const old = [slide(1, 'angebote'), slide(2, 'angebote')];
    expect(wrongSlideLinks([old[1]!, { ...old[0], title: 'x' }], old)).toEqual([]);
    expect(wrongSlideLinks([slide(3, 'angebote'), slide(3, 'angebote'), slide(3, 'angebote')], old)).toEqual([2]);
    expect(wrongSlideLinks([slide(1, 'other'), slide(1, '/ok'), slide(1, null)], old)).toEqual([0]);
  });
});

describe('check before saving', () => {
  const area = { x: 0, y: 0, width: 10, height: 10, resizerIndex: 0, link: 'SW1', title: '', linkLocation: 'internal', as_tooltip: 0 };

  it('lets old links of a banner pass and refuses new ones', () => {
    expect(validateBanner({ link: 'SW1', bannerMapping: null }, { link: 'SW1' })).toEqual({});
    expect(validateBanner({ link: 'SW1' }, null)).toEqual({ link: 'format' });
    expect(validateBanner({ link: 'SW2' }, { link: 'SW1' })).toEqual({ link: 'format' });
    expect(validateBanner({ link: '', bannerMapping: [area] }, null)).toEqual({});
    expect(validateBanner({ link: '', bannerMapping: [{ ...area, link: '' }] }, { bannerMapping: [area] })).toEqual({ bannerMapping: 'format' });
    expect(validateBanner({ link: '', bannerMapping: [{ ...area, link: '' }] }, { bannerMapping: [{ ...area, link: '' }] })).toEqual({});
  });

  it('does the same for a slider', () => {
    const rows = [{ path: 'a.jpg', mediaId: 1, link: 'angebote' }];
    expect(validateBannerSlider({ banner_slider: rows }, { banner_slider: rows })).toEqual({});
    expect(validateBannerSlider({ banner_slider: rows }, null)).toEqual({ banner_slider: 'format' });
    expect(validateBannerSlider({ banner_slider: null }, null)).toEqual({});
  });
});
