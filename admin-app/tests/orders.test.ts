// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import messages from '../src/features/orders/i18n';
import { listQuery } from '../src/lists';
import type { OrderDetail } from '../src/api/types/orders';
import { addressChanged, addressErrors, addressLines, customerName, decimalSeparator, emptyOrderFilters, mailBody, mailPreviewDocument, nextDay, orderDeleteError, orderChanges, orderAddressBody, orderAddressState, orderEditState, orderOperatorFilters, parseAmount, positionBody, positionEditState, positionMode, statusChanges, withNewShipping } from '../src/features/orders/orders';

describe('orders', () => {
  it('sends no filters for an empty panel', () => {
    expect(orderOperatorFilters(emptyOrderFilters())).toEqual({});
  });

  it('includes the whole last day of the range', () => {
    expect(nextDay('2026-02-28')).toBe('2026-03-01');
    expect(nextDay('2028-02-28')).toBe('2028-02-29');
    expect(nextDay('2026-12-31')).toBe('2027-01-01');
    expect(nextDay('31.12.2026')).toBeNull();
    expect(nextDay('')).toBeNull();
  });

  it('turns the panel into operator filters', () => {
    const state = { ...emptyOrderFilters(), from: '2026-01-01', to: '2026-01-31', orderStatusId: 0, paymentId: 5, customerGroupKey: 'EK', partnerId: 'abc', articleNumber: ' SW10001 ' };
    const filters = orderOperatorFilters(state);
    expect(filters).toEqual({
      // the API reads a date as midnight of that day
      orderTime: { gte: '2026-01-01', lt: '2026-02-01' },
      // status 0 ("open") is a real filter value, not "empty"
      orderStatusId: { eq: 0 },
      paymentId: { eq: 5 },
      customerGroupKey: { eq: 'EK' },
      partnerId: { eq: 'abc' },
      articleNumber: { contains: 'SW10001' },
    });
    expect(new URLSearchParams(listQuery({ page: 1, itemsPerPage: 25, sortBy: [], operatorFilters: filters })).get('filter[orderTime][lt]')).toBe('2026-02-01');
  });

  it('ignores invalid dates', () => {
    expect(orderOperatorFilters({ ...emptyOrderFilters(), from: '2026-1-1', to: 'x' })).toEqual({});
  });

  it('does not call the position of a discount code a voucher only', () => {
    // mode 2 is used for discount promotions and gift vouchers alike; older orders have no type
    const key = positionMode(2) as 'voucher';
    expect(key).toBe('voucher');
    expect(messages.de.orderList.modes[key]).toBe('Gutschein- oder Rabattcode');
    expect(messages.en.orderList.modes[key]).toBe('Gift voucher or discount code');
    expect(positionMode(2, 'later-type')).toBe('voucher');
  });

  it('names discount promotions by the type stored with the order', () => {
    const key = positionMode(2, 'discount') as 'promotion';
    expect(messages.de.orderList.modes[key]).toBe('Rabattaktion');
    expect(messages.en.orderList.modes[key]).toBe('Discount promotion');
    expect(positionMode(3, 'discount')).toBe('discount');
  });

  it('names position kinds and customers', () => {
    expect(positionMode(0)).toBe('product');
    expect(positionMode(4)).toBe('surcharge');
    expect(positionMode(10)).toBe('other');
    expect(customerName({ company: 'ACME', firstname: 'Max', lastname: 'Muster' })).toBe('Muster, Max');
    expect(customerName({ company: 'ACME', firstname: '', lastname: '' })).toBe('ACME');
    expect(customerName({ company: '', firstname: '', lastname: '' })).toBe('–');
    // the API sends empty texts as null
    expect(customerName({ company: null, firstname: '', lastname: '' })).toBe('–');
  });

  it('sends only changed fields of the order page', () => {
    const order = { clearedDate: null, trackingCode: '', invoiceShipping: 3.9, invoiceShippingNet: 3.28, invoiceShippingTaxRate: 19, comment: '', customerComment: 'Bitte klingeln', internalComment: '' } as unknown as OrderDetail;
    const original = orderEditState(order);
    expect(original.invoiceShipping).toBe('3.9');
    expect(orderEditState(order, ',').invoiceShippingNet).toBe('3,28');
    expect(decimalSeparator('de-DE')).toBe(',');
    expect(decimalSeparator('en-GB')).toBe('.');
    expect(orderChanges(original, { ...original })).toEqual({});
    expect(orderChanges(original, { ...original, clearedDate: '2026-12-01', invoiceShipping: '5,95', trackingCode: 'TR1' })).toEqual({ clearedDate: '2026-12-01', invoiceShipping: 5.95, trackingCode: 'TR1' });
    // clearing "paid on" sends null; an unreadable amount is sent as typed, so the server names the field
    expect(orderChanges({ ...original, clearedDate: '2026-12-01' }, original)).toEqual({ clearedDate: null });
    expect(orderChanges(original, { ...original, invoiceShippingNet: 'abc' })).toEqual({ invoiceShippingNet: 'abc' });
  });

  it('takes over new shipping costs without losing what is being edited', () => {
    const state = (shipping: string, net: string, rate: string) => ({ clearedDate: '', trackingCode: '', invoiceShipping: shipping, invoiceShippingNet: net, invoiceShippingTaxRate: rate, comment: '', customerComment: '', internalComment: '' });
    const original = state('8.9', '7.9', '0');
    const [nextOriginal, edited] = withNewShipping(original, { ...original, invoiceShipping: '5', comment: 'x' }, state('8.9', '7.48', '19'));
    expect(edited).toEqual({ ...state('5', '7.48', '19'), comment: 'x' });
    expect(orderChanges(nextOriginal, edited)).toEqual({ invoiceShipping: 5, comment: 'x' });
  });

  it('reads amounts with comma or point', () => {
    expect(parseAmount('5,95')).toBe(5.95);
    expect(parseAmount(' 7 ')).toBe(7);
    expect(parseAmount('')).toBeNull();
    expect(parseAmount('1.000,00')).toBeNull();
  });

  it('formats addresses without empty lines', () => {
    expect(addressLines({ company: null, department: '', salutation: 'mr', title: null, firstname: 'Max', lastname: 'Probe', street: 'Weg 1', additionalAddressLine1: null, additionalAddressLine2: null, zipcode: '04109', city: 'Leipzig', state: null, country: 'Deutschland', phone: null, vatId: null, countryId: 2, stateId: null, attributes: {} }))
      .toEqual(['Max Probe', 'Weg 1', '04109 Leipzig', 'Deutschland']);
  });
});

describe('statusChanges', () => {
  const current = { orderStatus: { id: 0 }, paymentStatus: { id: 17 } };

  it('sends only the statuses that differ', () => {
    expect(statusChanges(current, 0, 17)).toEqual({});
    expect(statusChanges(current, 5, 17)).toEqual({ orderStatusId: 5 });
    expect(statusChanges(current, 0, 12)).toEqual({ paymentStatusId: 12 });
    expect(statusChanges(current, 7, 12)).toEqual({ orderStatusId: 7, paymentStatusId: 12 });
  });
});

describe('mailPreviewDocument', () => {
  it('puts a policy before the HTML that loads nothing from outside', () => {
    const html = mailPreviewDocument('<p style="color:red">Hallo</p><img src="https://example.org/t.gif">');
    expect(html.startsWith('<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data:; style-src \'unsafe-inline\'">')).toBe(true);
    expect(html.endsWith('<p style="color:red">Hallo</p><img src="https://example.org/t.gif">')).toBe(true);
  });
});

describe('mailBody', () => {
  const draft = { template: 'sORDERSTATEMAIL5', subject: 'Status', isHtml: false, bodyText: 'Text', bodyHtml: '<p>HTML</p>' };

  it('leaves out the HTML of a text mail', () => {
    expect(mailBody(draft, [])).toEqual({ template: 'sORDERSTATEMAIL5', subject: 'Status', isHtml: false, bodyText: 'Text', attachments: [] });
  });

  it('sends HTML and text version of an HTML mail', () => {
    expect(mailBody({ ...draft, isHtml: true }, [3, 4])).toEqual({
      template: 'sORDERSTATEMAIL5', subject: 'Status', isHtml: true, bodyText: 'Text', bodyHtml: '<p>HTML</p>', attachments: [3, 4],
    });
  });
});

describe('order addresses', () => {
  const address = {
    company: 'Probe GmbH', department: null, salutation: 'mr', title: null, firstname: 'Max', lastname: 'Probe', street: 'Weg 1',
    additionalAddressLine1: null, additionalAddressLine2: null, zipcode: '04109', city: 'Leipzig', state: null, country: 'Deutschland',
    phone: null, vatId: 'DE1', countryId: 2, stateId: null, attributes: {},
  };

  it('turns an address of an order into the form state', () => {
    const state = orderAddressState(address);
    expect(state.company).toBe('Probe GmbH');
    expect(state.department).toBe('');
    expect(state.countryId).toBe(2);
    expect(state.stateId).toBeNull();
    expect(orderAddressState(null).countryId).toBeNull();
  });

  it('sends the shipping address without VAT id and free text fields only if changed', () => {
    const state = orderAddressState(address);
    expect(orderAddressBody(state, {}, false)).toMatchObject({ vatId: 'DE1', firstname: 'Max', countryId: 2 });
    expect(orderAddressBody(state, {}, true)).not.toHaveProperty('vatId');
    expect(orderAddressBody(state, {}, true)).not.toHaveProperty('attributes');
    expect(orderAddressBody(state, { text1: 'x' }, true)).toHaveProperty('attributes', { text1: 'x' });
  });

  it('splits the errors per address', () => {
    expect(addressErrors({ 'billingAddress.firstname': 'required', 'billingAddress.attributes.text1': 'length', 'shippingAddress.city': 'required', shopId: 'option' }, 'billingAddress'))
      .toEqual({ address: { firstname: 'required' }, attributes: { text1: 'length' } });
  });

  it('notices changed addresses', () => {
    const state = orderAddressState(address);
    expect(addressChanged(state, orderAddressState(address))).toBe(false);
    expect(addressChanged(state, { ...state, city: 'Halle' })).toBe(true);
  });
});

describe('positions (C3b5)', () => {
  const position = {
    id: 7, articleId: 2, variantId: 3, number: 'SW1', name: 'Hut', quantity: 2, price: 9.5, total: 19, taxId: 1, taxRate: 19,
    mode: 0, voucherType: null, status: { id: 0, name: 'Offen' }, inStock: 5, attributes: {},
  };

  it('fills the form of a new and an existing position', () => {
    expect(positionEditState(null)).toEqual({ articleNumber: '', articleName: '', quantity: '1', price: '', taxId: null, statusId: 0 });
    expect(positionEditState(position, ',')).toEqual({ articleNumber: 'SW1', articleName: 'Hut', quantity: '2', price: '9,5', taxId: 1, statusId: 0 });
  });

  it('sends all fields when adding and only changes when changing', () => {
    const edited = { articleNumber: ' SW2 ', articleName: 'Mütze', quantity: '3', price: '4,95', taxId: 1, statusId: 0 };
    expect(positionBody(null, edited, {})).toEqual({ articleNumber: 'SW2', articleName: 'Mütze', quantity: 3, price: 4.95, taxId: 1, statusId: 0 });
    const original = positionEditState(position, ',');
    expect(positionBody(original, { ...original, quantity: '4' }, { note: 'x' })).toEqual({ quantity: 4, attributes: { note: 'x' } });
    expect(positionBody(original, original, {})).toEqual({});
  });

  it('sends unreadable numbers as typed, so the server names the field', () => {
    const original = positionEditState(position);
    expect(positionBody(original, { ...original, quantity: '2,5', price: 'abc' }, {})).toEqual({ quantity: '2,5', price: 'abc' });
    expect(positionBody(null, { ...positionEditState(null), taxId: null }, {})).not.toHaveProperty('taxId');
  });

  it('explains why an order with accounting documents is kept', () => {
    expect(orderDeleteError({ type: 'about:blank', title: 'Conflict', status: 409, code: 'accounting_documents', documents: ['20001', '20002'] }))
      .toEqual({ key: 'orderList.keptForAccounting', params: { documents: '20001, 20002' } });
    expect(orderDeleteError({ type: 'about:blank', title: 'Conflict', status: 409, code: 'order_busy' }).key).toBe('orderList.busy');
    expect(orderDeleteError({ type: 'about:blank', title: 'Forbidden', status: 403 }).key).toBe('orderList.deleteForbidden');
    expect(orderDeleteError({ type: 'about:blank', title: 'Not Found', status: 404 }).key).toBe('orderList.gone');
    expect(orderDeleteError({ type: 'about:blank', title: 'Conflict', status: 409 }).key).toBe('orderList.deleteFailed');
    expect(orderDeleteError(null).key).toBe('orderList.deleteFailed');
  });
});
