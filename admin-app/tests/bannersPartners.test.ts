// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Banners and partner program: form state, changes to send, choices and texts.
import { describe, expect, it } from 'vitest';
import type { Banner, Partner } from '../src/api/types/banners-partners';
import { bannerBody, bannerState, copyState } from '../src/features/banners-partners/banners';
import texts from '../src/features/banners-partners/i18n';
import { cookieChoices, isReserved, lastYear, partnerBody, partnerState, stepCategories } from '../src/features/banners-partners/partners';
import { classicPageRoute } from '../src/navigation';

const banner: Banner = {
  id: 5, description: 'Sommer', categoryId: 3, image: 'media/image/a.jpg', link: '/sale/', linkTarget: '', validFrom: '2026-06-01 00:00:00', validTo: null, status: 'active',
  imageMedium: null, imageProblem: null, otherBanners: 0, attributes: { attribute1: 'x' }, changed: 'h:1',
};
const partner: Partner = {
  id: 7, company: 'Blog', trackingCode: 'BLOG', active: true, percent: 7.5, cookieLifeTime: 14515200, customerId: null, contact: null, street: null, zipCode: null, city: null, country: null,
  phone: null, fax: null, email: null, web: null, profile: null, date: '2026-01-01', orderCount: 2, links: [], attributes: {}, changed: 'h:2',
};

function keys(value: unknown, prefix = ''): string[] {
  return typeof value === 'object' && value !== null ? Object.entries(value).flatMap(([key, child]) => keys(child, `${prefix}.${key}`)) : [prefix];
}

describe('banners', () => {
  it('sends only the changed fields', () => {
    const stored = bannerState(banner);
    // an old empty target is shown as "same window" and not sent without a change
    expect(bannerBody(stored, bannerState(banner))).toEqual({});
    expect(bannerBody(stored, { ...stored, link: ' ', linkTarget: '_blank', validFrom: null, attributes: { attribute1: null } })).toEqual({ link: null, linkTarget: '_blank', validFrom: null, attributes: { attribute1: null } });
    expect(bannerBody(null, bannerState(null, 9))).toEqual({ description: null, categoryId: 9, image: null, link: null, linkTarget: '_parent', validFrom: null, validTo: null });
  });

  it('copies everything but the period', () => {
    expect(copyState(banner, 'Kopie '.repeat(20))).toMatchObject({ categoryId: 3, image: 'media/image/a.jpg', validFrom: null, validTo: null });
    expect(copyState(banner, 'x'.repeat(80)).description).toHaveLength(60);
  });
});

describe('partners', () => {
  it('sends only the changed fields', () => {
    const stored = partnerState(partner, 'de');
    expect(stored.percent).toBe('7,5');
    expect(partnerBody(stored, partnerState(partner, 'de'))).toEqual({});
    expect(partnerBody(stored, { ...stored, percent: '10,25', city: ' Bonn ', customerId: 4 })).toEqual({ percent: 10.25, city: 'Bonn', customerId: 4 });
    // cannot be read: the server names the field
    expect(partnerBody(stored, { ...stored, percent: 'zehn' })).toEqual({ percent: 'zehn' });
    expect(partnerBody(stored, { ...stored, percent: '' })).toEqual({ percent: null });
  });

  it('knows the codes of newsletters', () => {
    expect(['sCampaign1', ' SCAMPAIGN', 'mysCampaign', null].map(isReserved)).toEqual([true, true, false, false]);
  });

  it('keeps a life time of the cookie that is not offered', () => {
    expect(cookieChoices(14515200).filter(({ days }) => days > 90 && days < 180)).toEqual([{ value: 14515200, days: 168 }]);
    expect(cookieChoices(0).map(({ days }) => days)).toEqual([0, 1, 7, 14, 30, 60, 90, 180, 365, 730]);
  });

  it('names months and weeks', () => {
    expect(stepCategories([{ start: '2026-03-01' }], 'month', 'de', (day) => day)).toEqual([{ key: '2026-03-01', label: 'März 2026', short: expect.stringContaining('26') }]);
    expect(stepCategories([{ start: '2026-03-02' }], 'week', 'de', (day) => `ab ${day}`)[0]?.label).toMatch(/^ab 0?2\.0?3\.2026$/);
    expect(lastYear(new Date(2026, 0, 31))).toEqual({ from: '2025-02-01', to: '2026-01-31' });
  });
});

it('replaces both classic modules in the menu', () => {
  const item = (controller: string) => ({ id: 1, label: controller, controller, action: 'Index', shortcut: null, children: [] }) as unknown as Parameters<typeof classicPageRoute>[0];
  expect([classicPageRoute(item('Banner')), classicPageRoute(item('Partner'))]).toEqual(['banners', 'partners']);
});

it('has the same texts in both languages', () => {
  expect(keys(texts.en)).toEqual(keys(texts.de));
});
