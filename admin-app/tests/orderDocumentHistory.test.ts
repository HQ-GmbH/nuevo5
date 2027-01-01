// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Log of the documents of an order. No browser and no template, see shopFormPage.test.ts.
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import type { AdminApiClient } from '../src/api/client';
import type { OrderDocument, OrderDocumentHistory } from '../src/api/types/orders';
import History from '../src/features/orders/OrderDocumentHistory.vue';
import { documentsInState, historyAction, historyActor } from '../src/features/orders/orders';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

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

const document = (id: number, name: string, number: string): OrderDocument => ({
  id, date: '2026-12-31', type: { id, key: 'invoice', name }, number, amount: 10, accounting: true, referenceNumber: '', openAmount: null,
});
const HISTORY: OrderDocumentHistory = {
  items: [{ id: 1, documentId: 1, number: '20001', typeId: 1, typeName: 'Rechnung', action: 'created', origin: 'user', userName: 'anna', reference: '', createdAt: '2026-12-31 10:00:00' }],
  files: [{ documentId: 1, state: 'changed' }, { documentId: 2, state: 'missing' }, { documentId: 3, state: 'unknown' }],
};

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('orders');
});

describe('texts of the log', () => {
  const t = (key: string, params?: Record<string, unknown>): string => i18n.global.t(key, params ?? {});

  it('names what happened, with the export or the file', () => {
    expect(historyAction({ action: 'sent', reference: '' }, t)).toBe('Per E-Mail versendet');
    expect(historyAction({ action: 'exported', reference: 'DATEV 5' }, t)).toBe('Exportiert (DATEV 5)');
    expect(historyAction({ action: 'downloaded', reference: 'xml' }, t)).toBe('Geöffnet oder heruntergeladen (E-Rechnung)');
  });

  it('names users alone and others with what they are', () => {
    expect(historyActor({ origin: 'user', userName: 'anna' }, t)).toBe('anna');
    expect(historyActor({ origin: 'token', userName: 'ERP' }, t)).toBe('ERP (Zugriffstoken)');
    expect(historyActor({ origin: 'console', userName: '' }, t)).toBe('Automatisch');
  });

  it('lists the documents with a changed or missing file', () => {
    const documents = [document(1, 'Rechnung', '20001'), document(2, 'Gutschrift', '30001'), document(3, 'Rechnung', '19000')];
    expect(documentsInState(HISTORY, documents, 'changed')).toBe('Rechnung 20001');
    expect(documentsInState(HISTORY, documents, 'missing')).toBe('Gutschrift 30001');
    expect(documentsInState(null, documents, 'changed')).toBe('');
  });
});

it('loads the log when it is opened and again after a change', async () => {
  const get = vi.fn().mockResolvedValue(HISTORY);
  useSessionStore().use({ get } as unknown as AdminApiClient);
  let component: unknown = null;
  const app = createApp({ render: () => h(History, { orderId: 7, documents: [], ref: (instance: unknown) => { component = instance ?? component; } }) });
  app.config.warnHandler = () => undefined;
  app.config.errorHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(i18n).mount(element());
  const state = (component as { $: { setupState: { toggle: () => void; refresh: () => Promise<void>; history: OrderDocumentHistory | null; failed: boolean } } }).$.setupState;

  await state.refresh();
  expect(get).not.toHaveBeenCalled();
  state.toggle();
  await vi.waitFor(() => expect(state.history).not.toBeNull());
  expect(get).toHaveBeenCalledWith('/orders/7/documents/history');
  get.mockRejectedValueOnce(new Error('offline'));
  await state.refresh();
  expect(get).toHaveBeenCalledTimes(2);
  expect(state.failed).toBe(true);
  app.unmount();
});
