// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts of the page of cancelled orders

const de = {
  cancelledOrders: {
    heading: 'Abgebrochene Bestellungen',
    intro: 'Bestellungen, die im Bestellabschluss nicht abgeschlossen wurden. Auswertungen, Gutscheine und Rückfragen per E-Mail bleiben im klassischen Modul.',
    classic: 'Abbruch-Analyse im klassischen Backend',
    positions: 'Positionen',
    positionCount: '{count} Positionen',
    noCustomer: 'Kein Kundenkonto',
    detailHeading: 'Abgebrochene Bestellung vom {time}',
    openCustomer: 'Kunde öffnen',
    openOrder: 'Bestellung öffnen',
    convert: 'In Bestellung umwandeln',
    confirmTitle: 'In Bestellung umwandeln?',
    confirmText: 'Die Bestellung erhält die nächste Bestellnummer und den Status „In Bearbeitung (Wartet)“. Rechnungs- und Lieferadresse kommen aus dem Kundenkonto.',
    refreshInStock: 'Lagerbestand um die bestellten Mengen verringern',
    converted: 'Bestellung {number} angelegt.',
    notEnoughStock: 'Nicht genug Lagerbestand für Abverkaufsartikel: {numbers}',
    customerMissing: 'Das Kundenkonto oder seine Rechnungsadresse fehlt.',
    forbidden: 'Dafür fehlt das Recht, Bestellungen zu bearbeiten oder abgebrochene Bestellungen zu lesen.',
    gone: 'Die Bestellung ist nicht mehr abgebrochen.',
    convertFailed: 'Die Bestellung konnte nicht umgewandelt werden.',
  },
};

const en: typeof de = {
  cancelledOrders: {
    heading: 'Cancelled orders',
    intro: 'Orders that were not completed in the checkout. Statistics, vouchers and e-mail questions stay in the classic module.',
    classic: 'Cancelled orders in the classic backend',
    positions: 'Positions',
    positionCount: '{count} positions',
    noCustomer: 'No customer account',
    detailHeading: 'Cancelled order of {time}',
    openCustomer: 'Open customer',
    openOrder: 'Open order',
    convert: 'Convert into order',
    confirmTitle: 'Convert into order?',
    confirmText: 'The order gets the next order number and the status "In progress". Billing and shipping address come from the customer account.',
    refreshInStock: 'Reduce the stock by the ordered quantities',
    converted: 'Order {number} created.',
    notEnoughStock: 'Not enough stock for products on sale: {numbers}',
    customerMissing: 'The customer account or its billing address is missing.',
    forbidden: 'You may not edit orders or read cancelled orders.',
    gone: 'The order is no longer cancelled.',
    convertFailed: 'The order could not be converted.',
  },
};

export default { de, en };
