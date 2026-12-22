// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts of the page of missing manufacturer details (GPSR)

const de = {
  gpsr: {
    title: 'Artikel mit fehlenden Herstellerangaben',
    intro: 'Aktive Artikel, deren Hersteller die Pflichtangaben nach Art. 19 der Verordnung (EU) 2023/988 nicht vollständig hat: Postanschrift und elektronische Adresse, bei Herstellern außerhalb der EU auch die verantwortliche Person. Ein Klick auf den Hersteller öffnet seine Seite, dort lassen sich die Angaben ergänzen. Dies ist nur ein Hinweis, nichts wird blockiert; keine Rechtsberatung.',
    inactive: 'Die Anzeige der Herstellerangaben im Shop ist ausgeschaltet (Einstellungen > Storefront > Rechtliche Produktinformationen).',
    allComplete: 'Alle aktiven Artikel haben vollständige Herstellerangaben.',
    summary: '{articles} aktive Artikel von {manufacturers} Herstellern haben unvollständige Angaben.',
    forbidden: 'Dafür fehlt das Recht „Artikel ansehen“.',
    number: 'Bestellnummer',
    article: 'Artikel',
    manufacturer: 'Hersteller',
    noManufacturer: 'Kein Hersteller',
    missing: 'Es fehlt',
    missingManufacturer: 'Hersteller',
    missingAddress: 'Postanschrift',
    missingEmail: 'Elektronische Adresse',
    missingResponsiblePerson: 'Verantwortliche Person in der EU',
  },
};

const en: typeof de = {
  gpsr: {
    title: 'Articles with missing manufacturer details',
    intro: 'Active articles whose manufacturer lacks the details required by Art. 19 of Regulation (EU) 2023/988: postal and electronic address and, for manufacturers outside the EU, the responsible person. A click on the manufacturer opens its page, where the details can be added. This is a notice only, nothing is blocked; not legal advice.',
    inactive: 'Showing manufacturer details in the shop is off (Settings > Storefront > Legal product information).',
    allComplete: 'All active articles have complete manufacturer details.',
    summary: '{articles} active articles of {manufacturers} manufacturers have incomplete details.',
    forbidden: 'The privilege "view articles" is missing.',
    number: 'Order number',
    article: 'Article',
    manufacturer: 'Manufacturer',
    noManufacturer: 'No manufacturer',
    missing: 'Missing',
    missingManufacturer: 'Manufacturer',
    missingAddress: 'Postal address',
    missingEmail: 'Electronic address',
    missingResponsiblePerson: 'Responsible person in the EU',
  },
};

export default { de, en };
