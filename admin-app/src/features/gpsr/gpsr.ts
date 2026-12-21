// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Overview "articles with missing manufacturer details" (GPSR, roadmap R4).

export type GpsrMissing = 'manufacturer' | 'address' | 'email' | 'responsiblePerson';

/** Entry of GET /v1/legal/gpsr/articles. */
export interface GpsrArticle {
  id: number;
  number: string | null;
  name: string;
  manufacturerId: number | null;
  manufacturer: string | null;
  missing: GpsrMissing[];
}

/** Answer of GET /v1/legal/gpsr/status. */
export interface GpsrStatus {
  active: boolean;
  articles: number;
  manufacturers: number;
}

const KEYS: Record<GpsrMissing, string> = {
  manufacturer: 'gpsr.missingManufacturer',
  address: 'gpsr.missingAddress',
  email: 'gpsr.missingEmail',
  responsiblePerson: 'gpsr.missingResponsiblePerson',
};

/** Snippet keys for the missing details, in a fixed order; unknown values from a newer server are skipped. */
export function missingKeys(missing: readonly string[]): string[] {
  return (Object.keys(KEYS) as GpsrMissing[]).filter((name) => missing.includes(name)).map((name) => KEYS[name]);
}
