// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { Alias, Rect } from './types';

/** Place shown in the grid and the table that is no element, e.g. what automatic filling would put into a free area. */
export interface GridOverlay {
  view: Alias;
  rect: Rect;
  label: string;
  /** Without "automatic", for narrow places: the dashed border says it as well */
  name?: string;
  /** For MediaPreview; null: a placeholder */
  previewPath: string | null;
}
