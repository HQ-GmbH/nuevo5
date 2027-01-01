// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Newsletters: form state, changes to send, times and texts.
import { describe, expect, it } from 'vitest';
import type { Newsletter } from '../src/api/types/newsletters';
import texts from '../src/features/newsletters/i18n';
import module from '../src/features/newsletters/module';
import { elementField, fromTimeInput, hasSelection, keyedElements, newsletterBody, newsletterState, share, toTimeInput } from '../src/features/newsletters/newsletters';
import { plainTemplateTags, unsupportedMarkup } from '../src/html';
import { i18n } from '../src/i18n';

const newsletter: Newsletter = {
  id: 5, subject: 'Sommer', headline: '', content: '<p>{$sUser.firstname}</p>', senderMail: 'shop@example.org', senderName: 'Shop', plainText: false, published: false, templateId: 1, shopId: 1,
  customerGroup: 'EK', scheduledAt: '2030-05-01 08:30:00', confirmedOnly: false, customerGroups: ['EK'], recipientGroups: [2], customerStreams: [], elements: [{ id: 3, type: 'text' }], status: 'draft', createdOn: '2026-12-22', otherContents: [], run: null,
  statistics: { recipients: 0, deliveries: null, summedAt: null, read: 0, clicked: 0, tracking: false, orders: 0, revenue: 0 }, changed: 'h:1',
};

describe('newsletters', () => {
  it('sends only the changed fields', () => {
    const stored = newsletterState(newsletter);
    expect(newsletterBody(stored, newsletterState(newsletter))).toEqual({});
    expect(newsletterBody(stored, { ...newsletterState(newsletter), subject: ' Winter ', recipientGroups: [2, 3], scheduledAt: null })).toEqual({ subject: 'Winter', recipientGroups: [2, 3], scheduledAt: null });
    // a cleared input is null
    expect(newsletterBody(stored, { ...stored, senderName: null as unknown as string })).toEqual({ senderName: '' });
  });

  it('starts a new one with the defaults of the server and sends all fields', () => {
    const state = newsletterState({ shopId: 3, templateId: 2, customerGroup: 'H' });
    expect(newsletterBody(null, { ...state, subject: 'Neu' })).toEqual({
      subject: 'Neu', headline: '', content: '', senderMail: '', senderName: '', plainText: false, published: false, templateId: 2, shopId: 3, customerGroup: 'H', scheduledAt: null, confirmedOnly: true,
      customerGroups: [], recipientGroups: [], customerStreams: [], elements: [{ id: null, type: 'text' }],
    });
  });

  it('sends the choice of confirmed addresses only when it changed', () => {
    const stored = newsletterState(newsletter);
    expect(stored.confirmedOnly).toBe(false);
    expect(newsletterBody(stored, { ...stored, confirmedOnly: true })).toEqual({ confirmedOnly: true });
  });

  it('does not share lists with the stored state', () => {
    const state = newsletterState(newsletter);
    state.recipientGroups.push(9);
    expect(newsletter.recipientGroups).toEqual([2]);
  });

  it('sends the contents only when they changed, all of them in their order', () => {
    const stored = newsletterState(newsletter);
    const articles = { id: null, type: 'articles' as const, headline: 'Neu', articles: [{ mode: 'fix', number: 'SW1', name: 'Hut' }] };
    expect(newsletterBody(stored, { ...newsletterState(newsletter), elements: [articles, { id: 3, type: 'text' }] })).toEqual({ elements: [articles, { id: 3, type: 'text' }] });
    expect(keyedElements([articles, { id: 3, type: 'text' }, { ...articles }]).map(({ key }) => key)).toEqual(['new-1', '3', 'new-2']);
  });

  it('finds the element of an error', () => {
    expect(elementField('elements.2.headline')).toEqual({ index: 2, field: 'headline' });
    expect(elementField('elements.0')).toEqual({ index: 0, field: '' });
    expect(elementField('elements')).toBeNull();
    expect(elementField('content')).toBeNull();
  });

  it('converts times for the input', () => {
    expect(toTimeInput('2030-05-01 08:30:00')).toBe('2030-05-01T08:30');
    expect(toTimeInput(null)).toBe('');
    expect(fromTimeInput('2030-05-01T08:30')).toBe('2030-05-01 08:30:00');
    expect(fromTimeInput('')).toBeNull();
    expect(fromTimeInput(null)).toBeNull();
  });

  it('knows whether anybody is chosen and the share of a number', () => {
    expect(hasSelection(newsletter)).toBe(true);
    expect(hasSelection({ customerGroups: [], recipientGroups: [], customerStreams: [] })).toBe(false);
    expect(share(1, 3)).toBe(33.3);
    expect(share(1, 0)).toBeNull();
  });

  it('replaces the entry of the classic menu', () => {
    expect(module.classicPages).toEqual([{ controller: 'NewsletterManager', action: 'Index', route: 'newsletters' }]);
    expect(module.routes.find((route) => route.name === 'newsletter')?.path).toBe('/newsletters/:id(\\d+)');
  });

  it('has readable texts for every count and for a text with curly brackets', () => {
    for (const [locale, messages] of Object.entries(texts)) {
      i18n.global.mergeLocaleMessage(locale as 'de' | 'en', messages);
      i18n.global.locale.value = locale as 'de' | 'en';
      const t = i18n.global.t as (key: string, ...args: unknown[]) => string;
      expect(t('newsletters.textError.syntax', { field: 'X' })).toContain('{/if}');
      expect([0, 1, 2].map((n) => t('newsletters.count', { n: String(n) }, n)).join()).not.toContain('|');
      expect(t('newsletters.count', { n: '1.200' }, 1200)).toContain('1.200');
    }
    i18n.global.locale.value = 'de';
  });
});

describe('template tags in the visual editor', () => {
  it('keeps comparisons in tags as they were typed', () => {
    expect(plainTemplateTags('<p>{if $a &gt; 1 &amp;&amp; $b &lt; 2}x &gt; y{/if} {$sUser.firstname}</p>')).toBe('<p>{if $a > 1 && $b < 2}x &gt; y{/if} {$sUser.firstname}</p>');
    // nothing that would become markup
    expect(plainTemplateTags('<p>{x &lt;b&gt;}</p>')).toBe('<p>{x &lt;b>}</p>');
  });

  it('leaves tags between the rows of a table to the source code', () => {
    expect(unsupportedMarkup('<table><tbody>{foreach $a as $b}<tr><td>{$b}</td></tr>{/foreach}</tbody></table>')).toEqual(['{…} (table)']);
    expect(unsupportedMarkup('<table>\n<tbody>\n<tr>\n<td>{$b}</td>\n</tr>\n</tbody>\n</table>')).toEqual([]);
  });
});
