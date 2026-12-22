// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Countries, zones, currencies, locales, units and number ranges. In the classic backend they are forms of the basic
// settings without menu entries of their own, and open from the settings here as well.

export default {
  routes: [
    { path: '/countries', name: 'countries', component: () => import('./CountriesView.vue') },
    { path: '/countries/new', name: 'country-new', component: () => import('./CountryDetailView.vue') },
    { path: '/countries/:id(\\d+)', name: 'country', component: () => import('./CountryDetailView.vue'), props: true },
    { path: '/country-areas', name: 'country-areas', component: () => import('./CountryAreasView.vue') },
    { path: '/country-areas/new', name: 'country-area-new', component: () => import('./CountryAreaDetailView.vue') },
    { path: '/country-areas/:id(\\d+)', name: 'country-area', component: () => import('./CountryAreaDetailView.vue'), props: true },
    { path: '/currencies', name: 'currencies', component: () => import('./CurrenciesView.vue') },
    { path: '/currencies/new', name: 'currency-new', component: () => import('./CurrencyDetailView.vue') },
    { path: '/currencies/:id(\\d+)', name: 'currency', component: () => import('./CurrencyDetailView.vue'), props: true },
    { path: '/locales', name: 'locales', component: () => import('./LocalesView.vue') },
    { path: '/locales/new', name: 'locale-new', component: () => import('./LocaleDetailView.vue') },
    { path: '/locales/:id(\\d+)', name: 'locale', component: () => import('./LocaleDetailView.vue'), props: true },
    { path: '/units', name: 'units', component: () => import('./UnitsView.vue') },
    { path: '/units/new', name: 'unit-new', component: () => import('./UnitDetailView.vue') },
    { path: '/units/:id(\\d+)', name: 'unit', component: () => import('./UnitDetailView.vue'), props: true },
    { path: '/number-ranges', name: 'number-ranges', component: () => import('./NumberRangesView.vue') },
    { path: '/number-ranges/new', name: 'number-range-new', component: () => import('./NumberRangeCreateView.vue') },
    { path: '/number-ranges/:id(\\d+)', name: 'number-range', component: () => import('./NumberRangeDetailView.vue'), props: true },
  ],
  settingsPages: [
    { form: 'Country', route: 'countries' },
    { form: 'CountryArea', route: 'country-areas' },
    { form: 'Currency', route: 'currencies' },
    { form: 'Locale', route: 'locales' },
    { form: 'Unit', route: 'units' },
    { form: 'Number', route: 'number-ranges' },
  ],
  navPages: [
    { route: 'countries', area: 'settings', group: 'sales', order: 60, rights: [['config', 'read']], listed: false },
    { route: 'country-areas', area: 'settings', group: 'sales', order: 65, rights: [['config', 'read']], listed: false },
    { route: 'units', area: 'settings', group: 'sales', order: 90, rights: [['config', 'read']], listed: false },
    { route: 'currencies', area: 'settings', group: 'shop', order: 60, rights: [['config', 'read']], listed: false },
    { route: 'locales', area: 'settings', group: 'shop', order: 70, rights: [['config', 'read']], listed: false },
    { route: 'number-ranges', area: 'settings', group: 'documents', order: 20, rights: [['config', 'read']], listed: false },
  ],
  navTexts: {
    de: {
      nav: {
        pages: {
          countries: { label: 'Länder', hint: 'Lieferländer und Bundesländer', was: 'Grundeinstellungen' },
          'country-areas': { label: 'Länder-Zonen', hint: 'Länder zu Zonen zusammenfassen', was: 'Grundeinstellungen' },
          units: { label: 'Preiseinheiten', hint: 'Einheiten für Grundpreise', was: 'Grundeinstellungen' },
          currencies: { label: 'Währungen', hint: 'Währungen und Umrechnung', was: 'Grundeinstellungen' },
          locales: { label: 'Lokalisierungen', hint: 'Sprachen und Regionen', was: 'Grundeinstellungen' },
          'number-ranges': { label: 'Nummernkreise', hint: 'Nächste Rechnungs- und Kundennummer', was: 'Grundeinstellungen' },
        },
      },
    },
    en: {
      nav: {
        pages: {
          countries: { label: 'Countries', hint: 'Delivery countries and states', was: 'Basic settings' },
          'country-areas': { label: 'Country areas', hint: 'Combine countries into areas', was: 'Basic settings' },
          units: { label: 'Price units', hint: 'Units for base prices', was: 'Basic settings' },
          currencies: { label: 'Currencies', hint: 'Currencies and conversion', was: 'Basic settings' },
          locales: { label: 'Localizations', hint: 'Languages and regions', was: 'Basic settings' },
          'number-ranges': { label: 'Number ranges', hint: 'Next invoice and customer number', was: 'Basic settings' },
        },
      },
    },
  },
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
