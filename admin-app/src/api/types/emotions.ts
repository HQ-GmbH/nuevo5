// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shopping worlds (docs/admin-api/openapi/emotions.yaml, schemas Emotion and EmotionComponent).
import type { ConfigField, FieldType, FieldValue, Usage } from './common';

/** Views of the shop, smallest first: phone, phone landscape, tablet, tablet landscape, desktop. */
export type EmotionView = 'xs' | 's' | 'm' | 'l' | 'xl';

/** Cells of the grid, counted from 1, the last ones included. */
export interface EmotionPosition {
  startRow: number;
  startCol: number;
  endRow: number;
  endCol: number;
}

export interface EmotionSettings {
  name: string;
  active: boolean;
  position: number;
  landingPage: boolean;
  parentId: number | null;
  categoryIds: number[];
  shopIds: number[];
  showListing: boolean;
  listingVisibility: string;
  validFrom: string | null;
  validTo: string | null;
  /** 0 desktop (xl) to 4 phone portrait (xs) */
  devices: number[];
  customerStreamIds: number[];
  replacementIds: number[];
  seoTitle: string;
  seoKeywords: string;
  seoDescription: string;
  /** fluid, resize or rows; old shopping worlds can have others */
  mode: string;
  templateId: number | null;
  fullscreen: boolean;
  cols: number;
  rows: number;
  cellSpacing: number;
  cellHeight: number;
  articleHeight: number;
}

export interface EmotionElement {
  id: number;
  componentId: number;
  /** null: the kind of element does not exist any more */
  xType: string | null;
  cssClass: string | null;
  position: EmotionPosition;
  /** Stored views only */
  viewports: Partial<Record<EmotionView, EmotionPosition & { visible: boolean }>>;
  values: Array<{ fieldId: number; name: string; value: unknown; invalid?: true }>;
  /** Stored values whose field does not exist any more */
  unknownValues: number;
  translatedShopIds: number[];
}

export interface EmotionMedium {
  id: number;
  name: string;
  url: string | null;
  path: string | null;
  thumbnail: string | null;
  width: number | null;
  height: number | null;
}

/** Articles in the free areas (schema EmotionAutofillSettings of openapi/emotion-autofill.yaml). */
export interface EmotionAutofill {
  active: boolean;
  /** Last row to fill */
  rows: number;
  /** Size of an article per view */
  tiles: Record<EmotionView, { cols: number; rows: number }>;
  sources: Array<
    | { type: 'stream'; streamId: number }
    /** categoryId null: the categories of the shopping world; sortingId null: the first active sorting */
    | { type: 'category'; categoryId: number | null; sortingId: number | null }
  >;
  onlyAvailable: boolean;
  imageOnly: boolean;
  noBorder: boolean;
  loadMore: boolean;
}

/** Answer of GET /v1/emotions/{id}. */
export interface Emotion {
  id: number;
  changed: string;
  modifiedAt: string | null;
  /** Last change; null: not known, or a name the role may not see. Not in answers of older servers */
  modifiedBy?: { name: string; self: boolean } | null;
  createdAt: string | null;
  settings: EmotionSettings;
  /** null: none, or stored settings that cannot be read */
  autofill: EmotionAutofill | null;
  attributes: Record<string, FieldValue>;
  elements: EmotionElement[];
  children: Array<{ id: number; name: string; devices: number[]; active: boolean }>;
  addresses: Array<{ shopId: number; shop: string; url: string; seo: boolean }>;
  /** By stored path; missing files are missing */
  media: Record<string, EmotionMedium>;
  /** What the shop will not show as expected; not in answers of older servers */
  warnings?: EmotionWarning[];
}

/** Schema EmotionWarning; the lists come only with the codes they belong to. */
export interface EmotionWarning {
  code: string;
  elementIds?: number[];
  fields?: string[];
  emotions?: Array<{ id: number; name: string }>;
  /** link_removed: the links as they were */
  links?: string[];
}

/** Element as it is sent. Values and views that are not sent stay as they are. */
export interface EmotionElementInput {
  /** null: new, then with key */
  id: number | null;
  key?: string;
  componentId: number;
  /** Saved element whose translations a copy takes over */
  copyOf?: number;
  cssClass: string | null;
  position: EmotionPosition;
  viewports?: Record<EmotionView, EmotionPosition & { visible: boolean }>;
  values: Array<{ fieldId: number; value: unknown }>;
}

/** Body of PUT /v1/emotions/{id}; useSave adds "changed" and "force". The list of elements is always complete. */
export interface EmotionChange {
  settings?: Partial<EmotionSettings>;
  /** Always complete; null removes the settings, missing: they stay */
  autofill?: EmotionAutofill | null;
  elements: EmotionElementInput[];
}

/** Answer of POST /emotions/{id}/preview */
export interface EmotionPreview {
  previewId: number;
  expiresAt: string;
  shops: Array<{ shopId: number; name: string; url: string; embeddable: boolean }>;
  devices: Array<{ alias: 'xl' | 'l' | 'm' | 's' | 'xs'; width: number }>;
}

/** Answer of POST and PUT. */
export interface SavedEmotion extends Emotion {
  /** IDs of the new elements by key */
  created?: Record<string, number>;
}

/** Row of GET /v1/emotions (schema EmotionListItem). */
export interface EmotionListItem {
  id: number;
  name: string;
  landingPage: boolean;
  parentId: number | null;
  parentName: string | null;
  childCount: number;
  active: boolean;
  position: number;
  /** "changed" of PATCH …/status */
  statusChanged: string;
  state: 'active' | 'inactive' | 'scheduled' | 'expired';
  validFrom: string | null;
  validTo: string | null;
  devices: number[];
  /** At most five */
  categories: Array<{ id: number; name: string }>;
  categoryCount: number;
  /** Empty: every shop, for a landing page none */
  shops: Array<{ id: number; name: string }>;
  streams: boolean;
  modifiedAt: string | null;
  mode: string;
  editable: boolean;
  templateId: number | null;
  template: string | null;
  listingVisibility: string | null;
}

/** Answer of PATCH /v1/emotions/{id}/status. */
export type EmotionStatusAnswer = EmotionListItem & { warnings: EmotionWarning[] };

/** Entry of POST /v1/emotions/batch-delete. */
export interface EmotionDeleteResult {
  id: number;
  status: 'deleted' | 'blocked' | 'not_found' | 'failed';
  usages?: Usage[];
}

/** GET /v1/emotions/form-options, without the free text fields. */
export interface EmotionFormOptions {
  modes: string[];
  listingVisibilities: string[];
  /** From wide to narrow; minWidth in pixels */
  devices: Array<{ id: number; alias: EmotionView; minWidth: number }>;
  templates: Array<{ id: number; name: string }>;
  /** Orders for the categories that fill free areas; the first active one is the preset */
  sortings: Array<{ id: number; name: string; active: boolean; random: boolean }>;
}

/** Body of POST /v1/emotions/autofill/preview. */
export interface AutofillPreviewInput {
  cols: number;
  mode: string;
  devices: number[];
  categoryIds: number[];
  autofill: EmotionAutofill;
  elements: Array<{ position: EmotionPosition; viewports: Partial<Record<EmotionView, EmotionPosition & { visible: boolean }>> }>;
  articleNumbers: string[];
  /** null: the shop the categories belong to, else the default shop */
  shopId: number | null;
}

/** Its answer (schema EmotionAutofillPreview). */
export interface AutofillPreview {
  shopId: number;
  /** View whose free places decide on the number of articles */
  reference: EmotionView;
  slots: number;
  placed: number;
  currency: string;
  items: Array<{ id: number; number: string; name: string; price: number | null; thumbnail: string | null; viewports: Record<EmotionView, EmotionPosition> }>;
  /** Cells above the last used row that stay free */
  free: Record<EmotionView, number>;
  /** In the order of the request */
  sources: Array<{ state: 'ok' | 'empty' | 'missing' | 'unused' }>;
}

/** Entry of GET /v1/emotion-templates. */
export interface EmotionTemplate {
  id: number;
  name: string;
  /** In "widgets/emotion/" of the theme */
  file: string;
  /** The shop needs it */
  protected: boolean;
  usageCount: number;
  /** Themes of active shops without the file */
  missingIn: string[];
  changed: string;
}

/** Description of a field for the form; values are those of the form, not the stored ones. */
export type EmotionFieldForm = Omit<ConfigField, 'type' | 'default' | 'value' | 'inherited' | 'isSet' | 'options'> & {
  type: FieldType | 'json';
  default: FieldValue | ReadonlyArray<Readonly<Record<string, unknown>>>;
  /** Field of a plugin that is not shown in a form */
  hidden?: boolean;
  /** Kind of the list or rule for the text, e.g. "banner-areas", "url" */
  format?: string;
  options?: Array<{ value: string; label: string; fieldId?: number; entityType?: string }>;
  /** Field whose chosen option names the type of the records */
  entityTypeFrom?: string;
};

export interface EmotionComponentField {
  id: number;
  name: string;
  xType: string;
  /** "json": values are decoded */
  valueType: string;
  label: string;
  defaultValue: string;
  required: boolean;
  translatable: boolean;
  /** null: cannot be shown, see reason */
  form: EmotionFieldForm | null;
  reason: 'unknown_type' | 'unknown_store' | 'invalid_store' | 'radio_group' | null;
}

/** Entry of GET /v1/emotions/components. */
export interface EmotionComponent {
  id: number;
  xType: string;
  name: string;
  cls: string;
  plugin: { name: string; label: string; active: boolean } | null;
  limits: { minCols: number; minRows: number; maxCols: number | null; maxRows: number | null; known: boolean };
  fields: EmotionComponentField[];
}
