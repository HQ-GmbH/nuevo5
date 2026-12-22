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
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
