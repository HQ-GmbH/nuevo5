// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Element types and grid modes of the designer. The core adds its types here, those of plugins come from
// extensions/registry.ts (docs/backend/emotion-designer.md). A mistake in a plugin never stops the designer: the generic
// form takes over.
import type { Component } from 'vue';
import type { EmotionMedium } from '../../api/types/emotions';
import { emotionElements } from '../../extensions/registry';
import { CORE_MODES, MAX_ROWS } from './layout';
import type { ElementField, ElementValue, ModeRules } from './types';

export type ElementValues = Readonly<Record<string, ElementValue>>;

export interface EmotionElementType {
  xType: string;
  /** Form instead of the generic one, which takes over if it fails (ExtensionBoundary.vue). Takes and returns values of the form (EmotionFormProps, update:modelValue) */
  form?: () => Promise<{ default: Component }>;
  /** Only data, no component: the designer shows it as text and picture */
  summary?: (values: ElementValues) => { text?: string; mediaPath?: string };
  /** Path data as in @mdi/js */
  icon?: string;
  /** Errors by field name; $saved: values on the server, null for a new element. What did not change must stay valid. */
  validate?: (values: ElementValues, saved: ElementValues | null) => Record<string, string>;
}

/** Grid mode of a plugin. */
export interface EmotionLayoutMode {
  mode: string;
  label: string;
  rules: ModeRules;
}

/** Properties of a form; it reports changes with update:modelValue. */
export interface EmotionFormProps {
  /** Without fields whose stored value cannot be read: the designer shows those below the form */
  fields: ElementField[];
  modelValue: Record<string, ElementValue>;
  /** Codes or texts by field name */
  errors: Record<string, string>;
  /** null: not saved yet */
  elementId: number | null;
  readonly: boolean;
  /** Files of the saved shopping world by stored path; initialMedia() of media.ts makes those of ConfigForm of them */
  media: Readonly<Record<string, EmotionMedium>>;
}

/** Element types of the core; plugins cannot replace them. */
export const CORE_TYPES: readonly string[] = [
  'emotion-components-article',
  'emotion-components-article-slider',
  'emotion-components-banner',
  'emotion-components-banner-slider',
  'emotion-components-blog',
  'emotion-components-category-teaser',
  'emotion-components-content-type',
  'emotion-components-html-code',
  'emotion-components-html-element',
  'emotion-components-html-video',
  'emotion-components-iframe',
  'emotion-components-manufacturer-slider',
  'emotion-components-youtube',
];

const NAME = /^[A-Za-z0-9][A-Za-z0-9_-]{0,254}$/;

export interface EmotionRegistry {
  /** Adds a type of a plugin; false and a message if it is refused */
  addType(type: EmotionElementType): boolean;
  /** Adds a type of the core */
  addCoreType(type: EmotionElementType): boolean;
  addMode(mode: EmotionLayoutMode): boolean;
  type(xType: string): EmotionElementType | null;
  /** Modes of plugins, for the choice next to those of the core */
  modes(): readonly EmotionLayoutMode[];
  /** Rules of a mode; null: unknown, so the grid is shown only */
  rules(mode: string): ModeRules | null;
  summary(xType: string, values: ElementValues): { text?: string; mediaPath?: string };
  validate(xType: string, values: ElementValues, saved?: ElementValues | null): Record<string, string>;
}

function isText(value: unknown): value is string {
  return typeof value === 'string';
}

function validRules(rules: ModeRules | undefined): boolean {
  const count = (value: unknown): boolean => value === null || (Number.isInteger(value) && Number(value) >= 1 && Number(value) <= MAX_ROWS);

  return typeof rules === 'object' && rules !== null && count(rules.sections) && count(rules.maxElementRows) && typeof rules.resizeRow === 'boolean';
}

/** $ofPlugins: types plugins have added with sdk.emotion.addElement() */
export function createRegistry(report: (message: string) => void = (message) => console.warn(message), ofPlugins: () => readonly EmotionElementType[] = () => []): EmotionRegistry {
  const types = new Map<string, EmotionElementType>();
  const modes = new Map<string, EmotionLayoutMode>();

  /** The first plugin has the type; those of the core cannot be replaced. */
  function find(xType: string): EmotionElementType | null {
    return types.get(xType) ?? (CORE_TYPES.includes(xType) ? null : ofPlugins().find((type) => type.xType === xType) ?? null);
  }

  // Plugins are not type checked, so anything may arrive here
  function add(type: EmotionElementType | null | undefined, core: boolean): boolean {
    const xType: unknown = type?.xType;
    if (!type || !isText(xType) || !NAME.test(xType)) {
      report('Shopping world: element type without a valid name refused');
    } else if (CORE_TYPES.includes(xType) !== core) {
      report(`Shopping world: element type "${xType}" ${core ? 'does not belong' : 'belongs'} to the core, registration refused`);
    } else if (types.has(xType)) {
      report(`Shopping world: element type "${xType}" is registered already, second registration refused`);
    } else {
      types.set(xType, type);
      return true;
    }
    return false;
  }

  /** Calls code of an element type; its errors and wrong answers count as no answer. */
  function safely<T>(xType: string, what: string, call: () => T, fallback: T): T {
    try {
      const answer: unknown = call();
      if (typeof answer === 'object' && answer !== null) {
        return answer as T;
      }
    } catch {
      // reported below, without values of the element
    }
    report(`Shopping world: "${what}" of element type "${xType}" failed`);
    return fallback;
  }

  return {
    addType: (type) => add(type, false),
    addCoreType: (type) => add(type, true),
    addMode(mode: EmotionLayoutMode | null | undefined) {
      const name: unknown = mode?.mode;
      const known = isText(name) && (Object.hasOwn(CORE_MODES, name) || name === 'masonry' || modes.has(name));
      if (!mode || !isText(name) || !NAME.test(name) || !isText(mode.label) || !validRules(mode.rules) || known) {
        report(`Shopping world: grid mode "${isText(name) ? name : ''}" ${known ? 'exists already' : 'is not valid'}, registration refused`);
        return false;
      }
      modes.set(name, mode);
      return true;
    },
    type: find,
    modes: () => [...modes.values()],
    rules: (mode) => (Object.hasOwn(CORE_MODES, mode) ? CORE_MODES[mode] : modes.get(mode)?.rules) ?? null,
    summary(xType, values) {
      const summary = find(xType)?.summary;
      const { text, mediaPath } = summary === undefined ? {} : safely(xType, 'summary', () => summary(values), {});
      return { ...(isText(text) ? { text } : {}), ...(isText(mediaPath) ? { mediaPath } : {}) };
    },
    validate(xType, values, saved = null) {
      const validate = find(xType)?.validate;
      const errors = validate === undefined ? {} : safely(xType, 'validate', () => validate(values, saved), {});
      return Object.fromEntries(Object.entries(errors).filter(([, error]) => isText(error)));
    },
  };
}

/** The registry of the page. */
export const emotionRegistry = createRegistry(undefined, () => emotionElements().map(({ element }) => element));
