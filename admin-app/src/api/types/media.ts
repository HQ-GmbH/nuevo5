// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Media manager (docs/admin-api/media.md).
import type { AttributeField, FieldValue, Medium, Usage } from './common';

export interface ThumbnailSize {
  width: number;
  height: number;
}

export interface MediaAlbumDetail {
  id: number;
  name: string;
  parentId: number | null;
  system: boolean;
  trash: boolean;
  garbageCollectable: boolean;
  createThumbnails: boolean;
  thumbnailSizes: ThumbnailSize[];
  thumbnailHighDpi: boolean;
  thumbnailQuality: number;
  thumbnailHighDpiQuality: number;
  icon: string;
  mediaCount: number;
  childCount: number;
  changed: string;
}

export interface MediaOptions {
  attributes: { fields: AttributeField[]; unsupported: Array<{ name: string; label: string; reason: string }> };
  maxUploadBytes: number;
  maxNameLength: number;
  maxTrash: number;
  maxMove: number;
}

export interface MediaDetail {
  media: Medium;
  thumbnails: Array<ThumbnailSize & { url: string }>;
  attributes: Record<string, FieldValue>;
  changed: string;
}

export interface MediaMoved {
  moved: number[];
  failed: Array<{ mediaId: number; code: 'not_found' | 'failed' | 'not_tried' }>;
}

export interface UsedMedium {
  mediaId: number;
  name: string;
  usages: Usage[];
}

export interface MediaTrashed {
  moved: number[];
  used: UsedMedium[];
}

export type MediaRunType = 'cleanup' | 'trash' | 'thumbnails';
export type MediaRunStatus = 'searching' | 'checked' | 'rechecking' | 'applying' | 'undoing' | 'running' | 'done' | 'undone' | 'cancelled';
export type MediaRunState = 'unused' | 'used' | 'unsure' | 'recent';
export type MediaRunResult = 'done' | 'undone' | 'used' | 'changed' | 'failed';

export interface MediaRun {
  id: number;
  type: MediaRunType;
  status: MediaRunStatus;
  userName: string;
  createdAt: string;
  finishedAt: string | null;
  albumId: number | null;
  done: number;
  total: number;
  counts: {
    states: Record<MediaRunState, number>;
    results: Record<MediaRunResult, number>;
    selected: number;
    /** Bytes */
    selectedSize: number;
    total: number;
  };
  undoable: boolean;
  background: boolean;
  backgroundError: string | null;
}

export interface MediaRunItem {
  mediaId: number;
  name: string;
  /** Album before the run */
  album: string | null;
  fileSize: number;
  state: MediaRunState;
  /** Database table in which a use was found first */
  source: string | null;
  selected: boolean;
  result: MediaRunResult | null;
  /** null: deleted */
  media: Medium | null;
}
