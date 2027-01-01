// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Setup checklist (docs/admin-api/setup-checklist.md)

export type SetupStatus = 'open' | 'done' | 'skipped' | 'unknown';

export interface SetupFinding {
  code: string;
  count: number;
  /** Key of the system check that found it, null: only the checklist looks for it */
  check: string | null;
  /** Names of the shops it is about, at most five; empty with only one shop */
  shops: string[];
}

export interface SetupItem {
  key: string;
  status: SetupStatus;
  /** The user lacks the privilege for the details */
  restricted: boolean;
  findings: SetupFinding[];
  /** What the shop has already, at most five names */
  facts: string[];
  factCount: number;
  skipped: { reason: string; user: string | null; createdAt: string } | null;
}

export type SetupCounts = Record<SetupStatus, number>;

export interface SetupChecklist {
  complete: boolean;
  counts: SetupCounts;
  items: SetupItem[];
}

/** Tile of the start page: what is open, by key */
export interface SetupTileData {
  complete: boolean;
  counts: SetupCounts;
  next: string[];
}

export type DemoDataAction = 'install' | 'remove';

/** Something the removal leaves */
export interface DemoDataKept {
  type: string;
  name: string;
  /** Ordered article: inactive and without the categories of the sample data */
  deactivated: boolean;
  /** "changed", "order" or the type of the records that use it */
  reasons: { type: string; label: string | null }[];
}

export interface DemoDataRun {
  id: number;
  action: DemoDataAction;
  status: 'open' | 'done' | 'cancelled';
  background: boolean;
  backgroundError: string | null;
  failed: number;
  kept: DemoDataKept[];
  createdAt: string;
  finishedAt: string | null;
}

/** GET /v1/setup-checklist/demo-data */
export interface DemoDataState {
  /** Something can be removed, also after an aborted installation */
  present: boolean;
  /** There are sample articles without a record of their origin: they cannot be removed here */
  unrecorded: boolean;
  /** Something can be created, also after an aborted installation */
  incomplete: boolean;
  articles: number;
  articleCount: number;
  own: { articles: number; orders: number };
  themeName: string | null;
  themeChanges: boolean;
  allowed: { install: boolean; remove: boolean };
  run: DemoDataRun | null;
}
