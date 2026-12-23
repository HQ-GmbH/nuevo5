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
