// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Report after the change from Shopware 5 (docs/admin-api/migration-report.md)

export interface MigrationFinding {
  code: string;
  severity: 'problem' | 'hint';
  /** Payment methods or files it is about */
  names: string[];
}

export interface MigrationFigure {
  key: string;
  before: string | null;
  after: string | null;
  result: 'same' | 'more' | 'different' | 'unknown';
}

export interface MigrationPlugin {
  name: string;
  label: string;
  version: string;
  /** Result of the check before the change, null without the assistant */
  outcome: 'works' | 'adaptable' | 'blocked' | null;
  license: string | null;
  reasons: string[];
  active: boolean;
  installed: boolean;
}

export interface MigrationReport {
  /** null: this shop was not changed with the assistant */
  migration: { version: string | null; startedAt: string } | null;
  findings: MigrationFinding[];
  /** Orders since the change */
  orders: number;
  figures: MigrationFigure[];
  plugins: MigrationPlugin[];
  coreFiles: string[];
  notes: string[];
}

export interface MigrationShop {
  id: number;
  name: string;
  url: string;
  problem: string | null;
  /** null: a language shop uses the theme of its main shop */
  theme: boolean | null;
}
