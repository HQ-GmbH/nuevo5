// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts of the global search (components/GlobalSearch.vue), loaded with it by globalSearch.ts

export default {
  de: {
    search: {
      title: 'Suche',
      label: 'Bestellung, Artikel, Kunde oder Funktion suchen',
      close: 'Schließen',
      results: 'Treffer',
      settings: 'Einstellungen',
      inStock: '{n} auf Lager',
      inactive: 'inaktiv',
      before: 'bisher: {path}',
      plugin: 'Plugin',
      loading: 'Suche läuft',
      hint: 'Mindestens zwei Zeichen eingeben, zum Beispiel eine Bestellnummer, einen Namen oder „Versandarten“.',
      empty: 'Nichts gefunden. Auch Namen aus dem Shopware-5-Backend funktionieren, zum Beispiel „Plugin Manager“.',
      footer: 'Pfeiltasten wählen, Enter öffnet. Die bisherigen Tastenkürzel gelten weiter.',
      count: 'Ein Treffer | {n} Treffer',
      failed: 'Diese Suche ist fehlgeschlagen oder hat zu lange gedauert.',
      unavailable: 'Datensätze und Einstellungen lassen sich gerade nicht durchsuchen.',
      group: { pages: 'Seiten', functions: 'Funktionen', orders: 'Bestellungen', articles: 'Artikel', customers: 'Kunden', settings: 'Einstellungen', plugin: 'Plugin {name}' },
      kind: { pages: 'Seite', functions: 'Funktion', orders: 'Bestellung', articles: 'Artikel', customers: 'Kunde', settings: 'Einstellung' },
      functions: {
        clearCaches: { label: 'Shopcache leeren', words: 'cache löschen performance leeren', place: 'Sofort ausführen', before: 'Einstellungen › Performance' },
        newArticle: { label: 'Artikel anlegen', words: 'neuer artikel produkt erstellen', place: 'Artikel' },
        newCustomer: { label: 'Kunde anlegen', words: 'neuer kunde erstellen', place: 'Kunden' },
        customizeHome: { label: 'Startseite anpassen', words: 'kacheln widgets heute', place: 'Startseite' },
      },
    },
  },
  en: {
    search: {
      title: 'Search',
      label: 'Search for an order, product, customer or function',
      close: 'Close',
      results: 'Results',
      settings: 'Settings',
      inStock: '{n} in stock',
      inactive: 'inactive',
      before: 'before: {path}',
      plugin: 'Plugin',
      loading: 'Searching',
      hint: 'Enter at least two characters, for example an order number, a name or “shipping”.',
      empty: 'Nothing found. Names from the Shopware 5 backend work as well, for example “Plugin Manager”.',
      footer: 'Choose with the arrow keys, open with Enter. The previous shortcuts still work.',
      count: 'One result | {n} results',
      failed: 'This search failed or took too long.',
      unavailable: 'Records and settings cannot be searched at the moment.',
      group: { pages: 'Pages', functions: 'Functions', orders: 'Orders', articles: 'Products', customers: 'Customers', settings: 'Settings', plugin: 'Plugin {name}' },
      kind: { pages: 'Page', functions: 'Function', orders: 'Order', articles: 'Product', customers: 'Customer', settings: 'Setting' },
      functions: {
        clearCaches: { label: 'Clear shop cache', words: 'delete cache performance', place: 'Run now', before: 'Settings › Performance' },
        newArticle: { label: 'Create product', words: 'new article item add', place: 'Products' },
        newCustomer: { label: 'Create customer', words: 'new customer add', place: 'Customers' },
        customizeHome: { label: 'Customise start page', words: 'tiles widgets today', place: 'Start page' },
      },
    },
  },
};
