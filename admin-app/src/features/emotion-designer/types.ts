// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Data the designer of the shopping worlds works on (docs/backend/emotion-designer.md). Types and constants only.
import type { ConfigField, FieldType, FieldValue } from '../../api/types/common';

/** Views of the shop, smallest first: phone, phone landscape, tablet, tablet landscape, desktop. */
export type Alias = 'xs' | 's' | 'm' | 'l' | 'xl';

export const VIEWS: readonly Alias[] = ['xs', 's', 'm', 'l', 'xl'];

/** Numbers of the devices in the settings of a shopping world. */
export const DEVICES: Readonly<Record<Alias, number>> = { xl: 0, l: 1, m: 2, s: 3, xs: 4 };

/** Cells of the grid, counted from 1; the end is part of the element. */
export interface Rect {
  startRow: number;
  startCol: number;
  endRow: number;
  endCol: number;
}

export interface View extends Rect {
  visible: boolean;
}

/** Sizes an element may have; null: no limit. */
export interface Limits {
  minCols: number;
  minRows: number;
  maxCols: number | null;
  maxRows: number | null;
}

export interface LayoutElement {
  /** Stays the same while the page is open, also when saving gives the element its ID */
  key: string;
  /** Position without view: order for screen readers, position in views that are not stored */
  base: Rect;
  views: Readonly<Record<Alias, View>>;
  limits: Limits;
  /** Views without a stored row, filled in by normalize(); a view leaves the list when it is changed */
  filled: readonly Alias[];
}

export interface ModeRules {
  /** Rows of a section, elements must not cross its border; null: no sections */
  sections: number | null;
  maxElementRows: number | null;
  resizeRow: boolean;
}

export interface Layout {
  mode: string;
  rules: ModeRules;
  cols: number;
  rows: number;
  /** In the order of the server; new elements at the end */
  elements: readonly LayoutElement[];
}

/** Element as GET /v1/emotions/{id} describes its place. */
export interface RawLayoutElement {
  key: string;
  position: Rect;
  /** Stored views only */
  viewports: Readonly<Partial<Record<Alias, View>>>;
  limits?: Limits;
}

export interface RawLayout {
  mode: string;
  /** For modes of plugins, see registry.ts */
  rules?: ModeRules;
  cols: number;
  rows: number;
  elements: readonly RawLayoutElement[];
}

/**
 * outside: beyond the edge; overlap: cells are taken; size: smaller or larger than allowed; rowMode: too many rows for
 * the mode; section: crosses a section; full: no room up to the last possible row; lastRow: one row has to stay;
 * range: number that is not possible.
 */
export type Problem = 'outside' | 'overlap' | 'size' | 'rowMode' | 'section' | 'full' | 'lastRow' | 'range';

/** What else changed. rowsKept has no element: another view still needs the rows. */
export interface Effect {
  type: 'hidden' | 'shortened' | 'moved' | 'rowsKept';
  key?: string;
  view: Alias;
}

export interface Success {
  ok: true;
  layout: Layout;
  effects: Effect[];
}

export interface Refusal {
  ok: false;
  problem: Problem;
  /** Views with this problem */
  views: Alias[];
  /** Keys of the elements in the way */
  with: string[];
}

export type Result = Success | Refusal;

/** Entry of a list stored as JSON, e.g. of a banner slider. Unknown keys and their order stay. */
export type JsonRow = Readonly<Record<string, unknown>>;

/** Value in a form of an element: like other forms, plus lists stored as JSON. */
export type ElementValue = FieldValue | readonly JsonRow[];

/** Field of an element type as "form" of GET /v1/emotions/components describes it: like other forms, plus lists stored as JSON. */
export type ElementField = Omit<ConfigField, 'type' | 'default' | 'value' | 'inherited' | 'isSet'> & {
  type: FieldType | 'json';
  default: ElementValue;
  /** Kind of the list or rule for the text, e.g. "banner-areas", "url" */
  format?: string;
};
