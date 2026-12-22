// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Countries, zones, currencies, locales, units and number ranges (docs/admin-api/countries-currencies.md).
import type { Problem } from '../client';
import type { FieldValue } from './common';

/** What else changes with a new code, name or zone. */
export interface Consequence {
  type: string;
  /** adjusted: changed as well; check: to be looked at by the user; info: stays as it is */
  effect: 'adjusted' | 'check' | 'info';
  count: number;
  examples: string[];
}

export type NumberRangeKind = 'customers' | 'orders' | 'articles' | 'documents' | 'unused' | 'unknown';

/** What a value of a number range would mean. */
export interface NumberCheck {
  number: number;
  next: number;
  nextLabel: string;
  highest: number | null;
  issuedAbove: number;
  nextTaken: boolean;
  /** All numbers given are known; not for plugins and numbers with letters */
  complete: boolean;
  decision: 'allowed' | 'confirm' | 'refused';
}

/** Problem with the further fields of this module. */
export interface BaseDataProblem extends Problem {
  consequences?: Consequence[];
  check?: NumberCheck;
  number?: number;
}

export interface CountryState {
  id: number;
  name: string;
  shortCode: string;
  position: number;
  active: boolean;
  attributes: Record<string, FieldValue>;
  changed: string;
}

/** Rows of lists are types: an interface does not fit the Record<string, unknown> of ResourceList. */
export type CountryListItem = {
  id: number;
  name: string;
  isoName: string;
  iso: string;
  iso3: string;
  areaId: number | null;
  areaName: string | null;
  active: boolean;
  allowShipping: boolean;
  taxFree: boolean;
  taxFreeUstId: boolean;
  position: number;
  stateCount: number;
  shippingMethodCount: number;
};

export interface Country {
  id: number;
  name: string;
  isoName: string;
  iso: string;
  iso3: string;
  areaId: number | null;
  position: number;
  description: string;
  active: boolean;
  allowShipping: boolean;
  taxFree: boolean;
  taxFreeUstId: boolean;
  displayStateInRegistration: boolean;
  forceStateInRegistration: boolean;
  attributes: Record<string, FieldValue>;
  changed: string;
  states: CountryState[];
  euMember: boolean;
  usage: { shippingMethods: number; paymentMethods: number; taxRules: number };
}

export type CountryAreaListItem = {
  id: number;
  name: string;
  active: boolean;
  countryCount: number;
  activeCountryCount: number;
  taxRuleCount: number;
};

export interface CountryArea {
  id: number;
  name: string;
  active: boolean;
  changed: string;
  countries: Array<{ id: number; name: string; iso: string; active: boolean }>;
  taxRuleCount: number;
}

/** 0: as usual in the language; 16: behind the amount; 32: in front of it */
export type SymbolPosition = 0 | 16 | 32;

export type CurrencyListItem = {
  id: number;
  name: string;
  code: string;
  symbol: string;
  symbolPosition: SymbolPosition;
  factor: number;
  position: number;
  standard: boolean;
  shopCount: number;
};

export interface Currency extends Omit<CurrencyListItem, 'shopCount'> {
  changed: string;
  /** There are orders in this currency */
  codeLocked: boolean;
  shops: Array<{ id: number; name: string }>;
}

export type LocaleListItem = {
  id: number;
  code: string;
  language: string;
  territory: string;
  shopCount: number;
  userCount: number;
};

export interface Locale {
  id: number;
  code: string;
  language: string;
  territory: string;
  changed: string;
  base: boolean;
  codeLocked: boolean;
  shops: Array<{ id: number; name: string }>;
  userCount: number;
  snippetCount: number;
}

export type UnitListItem = {
  id: number;
  name: string;
  unit: string;
  articleCount: number;
};

export interface Unit extends UnitListItem {
  changed: string;
}

export interface DocumentType {
  id: number;
  name: string;
  key: string;
}

export type NumberRangeListItem = {
  id: number;
  name: string;
  description: string;
  /** Last number given */
  number: number;
  next: number;
  kind: NumberRangeKind;
  documentTypes: DocumentType[];
  accounting: boolean;
};

export interface NumberRange extends Omit<NumberRangeListItem, 'next'> {
  changed: string;
  deletable: boolean;
  check: NumberCheck;
}

export interface MissingRange {
  name: string;
  documentTypes: DocumentType[];
}
