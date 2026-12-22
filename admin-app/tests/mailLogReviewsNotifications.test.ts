// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Mail log, reviews and availability notifications: forms and what is sent, plus every page once with its requests.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import type { AdminApiClient } from '../src/api/client';
import type { MailLogSettings } from '../src/api/types/mail-log';
import type { Review } from '../src/api/types/reviews';
import type { StockNotificationOverview } from '../src/api/types/stock-notifications';
import { looksLikeAddress, parseRecipients, sameSettings, settingsBody, settingsState } from '../src/features/mail-log/mailLog';
import mailLog from '../src/features/mail-log/module';
import reviewsModule from '../src/features/reviews/module';
import { hasText, reviewBody, type ReviewEdit, reviewState, stars } from '../src/features/reviews/reviews';
import { cronjobProblem, retentionDays } from '../src/features/stock-notifications/stockNotifications';
import { i18n, loadModuleMessages } from '../src/i18n';
import type { AdminModule } from '../src/modules';
import { useSessionStore } from '../src/stores/session';

const cleanup = { id: 7, active: true, state: 'waiting' as const, lastRun: null };
const settings: MailLogSettings = {
  active: true, skipped: ['NewsletterMailFilter'], kinds: ['AdministrativeMailFilter', 'NewsletterMailFilter', 'PluginFilter'], maximumAgeInDays: 90, cleanup, entries: 3, oldest: '2026-01-01T10:00:00+01:00', changed: 'a',
};
const review: Review = {
  id: 5, date: '2026-05-01T10:00:00+02:00', active: false, points: 4.5, headline: 'Gut', comment: 'Gutes Produkt', author: 'Eva', articleId: 1, article: 'Tasse', shopId: 1, shop: 'Shop', verified: true, answered: false,
  articleActive: true, email: 'eva@example.org', answer: null, answerDate: null, customer: null, order: null, changed: 'a',
};

describe('mail log', () => {
  it('shows what is logged and sends what is not', () => {
    const edit = settingsState(settings);
    expect(edit).toEqual({ active: true, logged: ['AdministrativeMailFilter', 'PluginFilter'], age: '90', cleanupActive: true });
    expect(sameSettings(edit, { ...edit, logged: [...edit.logged].reverse() })).toBe(true);
    expect(sameSettings(edit, { ...edit, logged: [] })).toBe(false);
    expect(settingsBody(settings, { ...edit, logged: ['NewsletterMailFilter'], age: ' 30 ', cleanupActive: false })).toEqual({ active: true, skipped: ['AdministrativeMailFilter', 'PluginFilter'], maximumAgeInDays: 30, cleanupActive: false });
    // the API names the field; without a cron job there is nothing to switch
    expect(settingsBody({ ...settings, cleanup: null }, { ...edit, age: '1,5' })).toEqual({ active: true, skipped: ['NewsletterMailFilter'], maximumAgeInDays: null });
  });

  it('reads several addresses', () => {
    expect(parseRecipients(' a@example.org, b@example.org;A@example.org\nc ')).toEqual(['a@example.org', 'b@example.org', 'c']);
    expect(['a@example.org', 'c', 'a@b@c'].map(looksLikeAddress)).toEqual([true, false, false]);
  });
});

describe('reviews', () => {
  it('shows half stars', () => {
    expect(stars(4.5)).toEqual(['full', 'full', 'full', 'full', 'half']);
    expect(stars(1)).toEqual(['full', 'empty', 'empty', 'empty', 'empty']);
  });

  it('sends only answer and shop, and only if they have changed', () => {
    const stored = reviewState(review);
    expect(reviewBody(stored, { ...stored })).toEqual({});
    // the empty paragraph of the editor is no answer
    expect(reviewBody(stored, { ...stored, answer: '<p>&nbsp;</p>' })).toEqual({});
    expect(reviewBody(stored, { answer: '<p>Danke</p>', shopId: null })).toEqual({ answer: '<p>Danke</p>', shopId: null });
    expect(reviewBody({ ...stored, answer: '<p>Danke</p>' }, { ...stored, answer: '<p><br></p>' })).toEqual({ answer: null });
    expect(hasText('<p>x</p>')).toBe(true);
  });
});

describe('availability notifications', () => {
  it('says why no mails go out', () => {
    const data: StockNotificationOverview = { waiting: 1, sent: 0, articles: 1, cronjob: cleanup, retentionDays: 0, changed: 'a' };
    expect(cronjobProblem(data)).toBeNull();
    expect(cronjobProblem({ ...data, cronjob: null })).toBe('missing');
    expect(cronjobProblem({ ...data, cronjob: { ...cleanup, active: false, state: 'inactive' } })).toBe('inactive');
    expect(cronjobProblem({ ...data, cronjob: { ...cleanup, state: 'failed' } })).toBe('broken');
  });

  it('keeps registrations for whole days', () => {
    expect(retentionDays({ active: false, days: 'x' })).toBe(0);
    expect(retentionDays({ active: true, days: '30' })).toBe(30);
    expect(['', '0', '1,5', null].map((days) => retentionDays({ active: true, days }))).toEqual([null, null, null, null]);
  });
});

// Pages without browser and template, see shopFormPage.test.ts; the tests use the state of setup()
const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element,
  createText: element,
  createComment: element,
  setText: () => undefined,
  setElementText: () => undefined,
  insert: () => undefined,
  remove: () => undefined,
  parentNode: element,
  nextSibling: () => null,
  patchProp: () => undefined,
});

beforeEach(() => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn(), location: { origin: 'https://shop.example' } });
});
afterEach(() => vi.unstubAllGlobals());

async function open<T>(module: AdminModule, name: string, path: string, client: Record<string, unknown>): Promise<{ state: () => T; close: () => void }> {
  await loadModuleMessages(name);
  useSessionStore().use(client as unknown as AdminApiClient);
  const router = createRouter({ history: createMemoryHistory(), routes: [...module.routes] });
  await router.push(path);
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.config.errorHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.provide('config', { baseUrl: '', adminPath: 'admin', apiPath: 'admin-api', legacyBackendPath: 'backend' });
  app.use(router).use(i18n).mount(element());

  return {
    state: () => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: T }).setupState,
    close: () => app.unmount(),
  };
}

describe('pages', () => {
  it('offers pictures of other hosts, but does not load them by itself', async () => {
    const mail = { id: 3, sentAt: null, subject: 'Hallo', sender: 'a@example.org', recipients: ['b@example.org'], templateId: null, template: null, shopId: null, shop: null, orderId: null, orderNumber: null, html: '<img src="https://cdn.example/a.png">', text: 'Hallo', links: [], secretLinks: false, attachments: [] };
    const { state, close } = await open<{ data: object | null; external: boolean; pictures: boolean; tab: string }>(mailLog, 'mail-log', '/mail-log/3', { get: vi.fn().mockResolvedValue(mail) });
    await vi.waitFor(() => expect(state().data).not.toBeNull());
    expect(state().external).toBe(true);
    expect(state().pictures).toBe(false);
    expect(state().tab).toBe('html');
    close();
  });

  it('keeps an answer that is not saved when the review is approved', async () => {
    const post = vi.fn().mockResolvedValue({ changed: [5], notFound: [] });
    const put = vi.fn().mockResolvedValue({ ...review, active: true, answer: '<p>Danke</p>', changed: 'b' });
    const { state, close } = await open<{ data: Review | null; edit: ReviewEdit; dirty: boolean; body: object; setApproved: (approved: boolean) => Promise<void>; save: (body: object) => Promise<void> }>(reviewsModule, 'reviews', '/reviews/5', { get: vi.fn().mockResolvedValue(review), post, put });
    await vi.waitFor(() => expect(state().data?.id).toBe(5));
    state().edit.answer = '<p>Danke</p>';
    await state().setApproved(true);
    expect(post).toHaveBeenCalledWith('/reviews/approve', { ids: [5], approved: true });
    expect(state().data?.active).toBe(true);
    expect(state().edit.answer).toBe('<p>Danke</p>');
    await state().save(state().body);
    expect(put).toHaveBeenCalledWith('/reviews/5', { answer: '<p>Danke</p>', changed: 'a' });
    expect(state().dirty).toBe(false);
    close();
  });
});
