// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Presets, export and import of shopping worlds (docs/admin-api/openapi/emotion-transfer.yaml).
import type { EmotionAutofill, EmotionChange, EmotionElement, EmotionMedium, EmotionSettings } from './emotions';

export interface TransferPlugin {
  name: string;
  label: string;
  /** At least this version */
  version: string | null;
  status: 'ok' | 'missing' | 'inactive' | 'outdated';
}

/** What this shop does not have or cannot take over (schema EmotionTransferWarning). */
export interface TransferWarning {
  code: string;
  /** Number of the element, from 1 */
  element?: number;
  key?: string;
  /** Kind of the element */
  component?: string;
  /** Labels of the fields */
  fields?: string[];
  names?: string[];
  shopId?: number;
}

export interface EmotionPreset {
  id: number;
  name: string;
  label: string;
  description: string;
  /** Address of the picture */
  thumbnail: string | null;
  /** Path in the media manager */
  thumbnailPath: string | null;
  preview: string | null;
  previewPath: string | null;
  /** Own preset, not one of a plugin */
  custom: boolean;
  premium: boolean;
  assetsImported: boolean;
  requiredPlugins: TransferPlugin[];
  usable: boolean;
  editable: boolean;
}

export interface EmotionPresetDetail extends EmotionPreset {
  translations: Array<{ locale: string; label: string; description: string }>;
  changed: string;
}

/** Shopping world a preset is made from; with "draft" its unsaved state. */
export interface PresetSource {
  emotionId: number;
  draft?: EmotionChange;
}

export type DraftElement = Pick<EmotionElement, 'componentId' | 'cssClass' | 'position' | 'viewports'> & { id: null; key: string; xType: string; values: Array<{ fieldId: number; name: string; value: unknown }> };

/** Content of a preset in the form of POST /v1/emotions. */
export interface EmotionPresetDraft {
  settings: Partial<EmotionSettings>;
  autofill: EmotionAutofill | null;
  elements: DraftElement[];
  media: Record<string, EmotionMedium>;
  warnings: TransferWarning[];
}

export interface PresetFiles {
  done: number;
  total: number;
  finished: boolean;
}

/** Entry of GET /v1/emotion-imports: own imports that are still running. */
export interface RunningImport {
  id: number;
  fileName: string;
  name: string;
  done: number;
  total: number;
  createdAt: string;
}

export interface EmotionImport {
  id: number;
  status: 'checked' | 'running' | 'done' | 'failed';
  fileName: string;
  name: string;
  elementCount: number;
  done: number;
  total: number;
  emotionId: number | null;
  /** Files put into the media manager, also after an error */
  mediaCount: number;
  warnings: TransferWarning[];
  createdAt: string;
  finishedAt: string | null;
  background: boolean;
  backgroundError: string | null;
  // Only before the start:
  landingPage?: boolean;
  assetCount?: number;
  plugins?: TransferPlugin[];
  /** Kinds of elements this shop does not have */
  components?: { missing: string[] };
  translations?: Array<{ key: string; locale: string; shopName: string; suggestedShopId: number | null }>;
  shops?: Array<{ id: number; name: string; locale: string }>;
  startable?: boolean;
}

export interface EmotionImportStart {
  name: string;
  /** By the key of the translation; null leaves it out */
  translationShops: Record<string, number | null>;
  landingPage: boolean;
  categoryIds: number[];
  shopIds: number[];
}
