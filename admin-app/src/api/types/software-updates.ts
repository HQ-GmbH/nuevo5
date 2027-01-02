// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Updates of nuevo5 from the backend (docs/admin-api/software-updates.md).
export type UpdateBlocker = 'locked' | 'no_version' | 'no_source' | 'no_zip';
export type UpdateSearchResult = 'current' | 'available' | 'unreachable' | 'limited' | 'invalid';
export type UpdateCheckStatus = 'ok' | 'warning' | 'error' | 'unknown';
export type UpdateCheckKey = 'version' | 'php' | 'database' | 'config' | 'linked' | 'writable' | 'space' | 'plugins' | 'files';

export interface AvailableUpdate {
  version: string;
  /** Beta or release candidate */
  preRelease: boolean;
  security: boolean;
  releasedAt: string;
  /** Bytes of the package */
  size: number;
  notes: { de: string; en: string };
  downloadedBytes: number;
  downloaded: boolean;
  unpacked: boolean;
}

export interface UpdateHistoryRow {
  id: number;
  fromVersion: string;
  toVersion: string;
  sha256: string;
  userName: string | null;
  startedAt: string | null;
  /** Null: the shop has never run with the new version since */
  finishedAt: string | null;
}

export interface SoftwareUpdateState {
  /** Null: development version */
  installedVersion: string | null;
  /** Why updates from the backend are not possible in this shop at all */
  blockers: UpdateBlocker[];
  /** On GitHub, "owner/name"; null: the one in config.php is not valid */
  repository: string | null;
  enabled: boolean;
  dailySearch: boolean;
  /** Chosen by the operator */
  preReleases: boolean;
  /** They are offered as well: chosen, or a pre-release is installed */
  usesPreReleases: boolean;
  enabledBy: string | null;
  enabledAt: string | null;
  changed: string;
  searchedAt: string | null;
  searchResult: UpdateSearchResult | null;
  /** The updater is at work */
  running: boolean;
  update: AvailableUpdate | null;
  history: UpdateHistoryRow[];
}

export interface UpdateCheck {
  key: UpdateCheckKey;
  status: UpdateCheckStatus;
  params: Record<string, string | number>;
  items: string[];
  /** Further items that are not listed */
  more: number;
}

export interface UpdateCheckAnswer {
  version: string;
  checks: UpdateCheck[];
}

export interface DownloadStep {
  bytes: number;
  size: number;
  complete: boolean;
}

export interface UnpackStep {
  done: number;
  total: number;
  complete: boolean;
}

export interface UpdateStart {
  path: string;
  accessCode: string;
}
