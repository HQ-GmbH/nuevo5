// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { Manufacturer, Premium } from '../src/api/types/manufacturers';
import { manufacturerFilter } from '../src/features/articles/articles';
import {
  chunks, cut, deletePlan, gpsrPreview, manufacturerBody, manufacturerState, missingGpsr, parsePrice, premiumBody, premiumState,
  sendParts,
} from '../src/features/manufacturers/manufacturers';

const manufacturer: Manufacturer = {
  id: 5,
  name: 'Beispiel',
  link: 'https://example.com',
  description: '<p>Text</p>',
  metaTitle: null,
  metaDescription: null,
  metaKeywords: null,
  logo: 'media/image/logo.png',
  logoMedium: null,
  articles: 2,
  gpsr: { tradeName: null, address: 'Weg 1', email: null, outsideEu: false, responsibleName: null, responsibleAddress: null, responsibleEmail: null },
  gpsrMissing: ['email'],
  gpsrActive: true,
  attributes: { own_text: 'a', own_flag: null },
  shopPages: [],
  changed: '2026-12-22 10:00:00',
};
const premium: Premium = {
  id: 3, number: 'N5-1', exportNumber: 'N5-1', articleId: 7, name: 'Beutel', active: false, shopId: 0, shop: null,
  startPrice: 1049.9, currency: 'EUR', orphaned: false, duplicate: false, changed: 'abc',
};

describe('manufacturer form', () => {
  it('sends nothing without a change, also for empty and missing values', () => {
    const stored = manufacturerState(manufacturer);
    const edit = manufacturerState(manufacturer);
    edit.attributes.own_flag = false;
    expect(manufacturerBody(stored, edit)).toEqual({});
  });

  it('sends only changed fields, emptied ones as null', () => {
    const stored = manufacturerState(manufacturer);
    const edit = manufacturerState(manufacturer);
    Object.assign(edit, { link: '', metaTitle: 'Titel', logo: null });
    edit.gpsr.email = 'info@example.com';
    edit.gpsr.outsideEu = true;
    edit.attributes.own_text = 'b';
    expect(manufacturerBody(stored, edit)).toEqual({
      link: null, metaTitle: 'Titel', logo: null, gpsr: { email: 'info@example.com', outsideEu: true }, attributes: { own_text: 'b' },
    });
  });

  it('treats a cleared input (null) like an empty text', () => {
    const stored = manufacturerState(null);
    const edit = manufacturerState(null);
    Object.assign(edit, { name: 'Neu', link: null });
    expect(manufacturerBody(stored, edit)).toEqual({ name: 'Neu' });
  });

  it('names missing details by the rules of the server', () => {
    const { gpsr } = manufacturerState(manufacturer);
    expect(missingGpsr(gpsr)).toEqual(['email']);
    expect(missingGpsr({ ...gpsr, email: 'a@example.com', outsideEu: true, responsibleName: 'X' })).toEqual(['responsiblePerson']);
  });

  it('shows the details like the shop: the name only together with address or contact', () => {
    const { gpsr } = manufacturerState(manufacturer);
    expect(gpsrPreview('Beispiel', gpsr)).toEqual({ manufacturer: ['Beispiel', 'Weg 1'], responsible: [] });
    expect(gpsrPreview('Beispiel', { ...gpsr, tradeName: 'Marke' }).manufacturer).toEqual(['Marke', 'Weg 1']);
    expect(gpsrPreview('Beispiel', { ...gpsr, address: '' }).manufacturer).toEqual([]);
  });

  it('cuts texts of the search result', () => {
    expect(cut(' a  b\nc ', 60)).toBe('a b c');
    expect(cut('abcdef', 3)).toBe('abc …');
  });
});

describe('deleting manufacturers', () => {
  it('separates free, assigned and blocked ones', () => {
    const used = [{ key: 'articles', count: 1 }] as never;
    const usages = [
      { id: 1, usages: [], suggestion: null, forceable: true },
      { id: 2, usages: used, suggestion: null, forceable: true },
      { id: 3, usages: used, suggestion: null, forceable: false },
    ];
    expect(deletePlan([1, 2, 3, 4], usages as never)).toEqual({ free: [1, 4], assigned: [2], blocked: [3] });
  });

  it('splits into requests of the allowed size', () => {
    expect(chunks([1, 2, 3], 2)).toEqual([[1, 2], [3]]);
    expect(chunks([])).toEqual([]);
  });

  it('keeps the answers before an error', async () => {
    const answers: number[] = [];
    const send = (part: number): Promise<number> => (part === 3 ? Promise.reject(new Error('offline')) : Promise.resolve(part * 10));
    await expect(sendParts([1, 2, 3, 4], send, answers)).rejects.toThrow('offline');
    expect(answers).toEqual([10, 20]);
  });
});

describe('premium form', () => {
  it('reads amounts of both notations', () => {
    expect(['49,90', '49.90', '1.234,50', '1,234.50', '50', '0', '1234,5'].map(parsePrice)).toEqual([49.9, 49.9, 1234.5, 1234.5, 50, 0, 1234.5]);
    expect(['', 'abc', '-5', '1,234', '12.34.56', '1.234.567.89', null].map(parsePrice)).toEqual([null, null, null, 1234, null, null, null]);
  });

  it('shows the amount in the notation of the language and hides a number equal to the article', () => {
    expect(premiumState(premium, 'de-DE')).toEqual({ number: 'N5-1', exportNumber: '', shopId: 0, startPrice: '1049,90' });
    expect(premiumState(premium, 'en-GB').startPrice).toBe('1049.90');
  });

  it('sends all required fields of a new entry and only changes of an old one', () => {
    const edit = { ...premiumState(null, 'de'), number: 'N5-1', startPrice: '50' };
    expect(premiumBody(null, edit)).toEqual({ number: 'N5-1', exportNumber: null, shopId: 0, startPrice: 50 });
    const stored = premiumState(premium, 'de');
    expect(premiumBody(stored, { ...stored })).toEqual({});
    expect(premiumBody(stored, { ...stored, shopId: 2, startPrice: 'viel' })).toEqual({ shopId: 2, startPrice: 'viel' });
    expect(premiumBody(stored, { ...stored, startPrice: '' })).toEqual({ startPrice: null });
  });

  it('lets the number in the order follow another article', () => {
    const stored = premiumState(premium, 'de');
    expect(premiumBody(stored, { ...stored, number: 'N5-2' })).toEqual({ number: 'N5-2', exportNumber: null });
  });
});

describe('article list of a manufacturer', () => {
  it('accepts only an ID', () => {
    expect(['5', '0', '-1', 'x', undefined, ['5']].map(manufacturerFilter)).toEqual([5, null, null, null, null, null]);
  });
});
