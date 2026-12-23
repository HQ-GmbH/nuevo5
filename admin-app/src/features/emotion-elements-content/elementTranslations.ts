// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Translations of an element of a shopping world for the shared dialog (TranslationDialog.vue, TranslationSource). The
// API sends and takes stored values, the dialog shows those of a form. Without Vue, so it can be tested.
import type { FieldValue, Shop, TranslatedValue, TranslationData, TranslationFieldInfo, TranslationOverview } from '../../api/types/common';
import { filterShops } from '../../composables/useShops';
import type { TranslationEdit } from '../../translations';
import type { DesignerField } from '../emotion-designer/document';
import { readValue, writeValue } from '../emotion-designer/values';
import { videoIdOf } from './contentForms';

/** Answer of GET and PUT /v1/emotions/{id}/elements/{elementId}/translations/{shopId}. */
export interface ElementTranslation {
  shopId: number;
  changed: string | null;
  /** Stored values; inherited: text of the fallback shop */
  fields: Array<{ name: string; fieldId: number; value: unknown; original: unknown; inherited: unknown }>;
}

/** Lists and fields without a form cannot be translated in the dialog. */
export function translationFields(fields: readonly DesignerField[]): { shown: DesignerField[]; left: DesignerField[] } {
  const all = fields.filter((field) => field.translatable);
  const isShown = ({ form, valueType }: DesignerField): boolean => form !== null && form.type !== 'json' && valueType.toLowerCase() !== 'json' && !form.readOnly && form.hidden !== true && form.entityTypeFrom === undefined;

  return { shown: all.filter(isShown), left: all.filter((field) => !isShown(field)) };
}

function info({ name, label, form }: DesignerField): TranslationFieldInfo {
  return { name, type: form?.type as TranslationFieldInfo['type'], label: form?.label ?? label, maxLength: form?.maxLength ?? null, code: form?.code, options: form?.options, media: form?.media, entity: form?.entity, multiple: form?.multiple };
}

export function overviewOf(element: { id: number; label: string; translatedShopIds: readonly number[] }, fields: readonly DesignerField[], shops: readonly Shop[], canSave: boolean): TranslationOverview {
  return {
    type: 'emotionelement',
    id: element.id,
    label: element.label,
    canSave,
    fields: fields.map(info),
    attributes: [],
    shops: filterShops(shops, { excludeDefault: true }).map(({ id, name, locale, mainId, fallbackId, active }) => ({
      id, name, locale, mainId, fallbackId, active, fallbackName: shops.find((shop) => shop.id === fallbackId)?.name ?? null, translated: element.translatedShopIds.includes(id),
    })),
  };
}

export function readTranslation(answer: ElementTranslation, fields: readonly DesignerField[], canSave: boolean): TranslationData {
  const values = answer.fields.flatMap(({ name, value, original, inherited }): Array<[string, TranslatedValue]> => {
    const field = fields.find((entry) => entry.name === name);
    if (field === undefined) {
      return [];
    }
    const [own, first, fallback] = [value, original, inherited].map((raw) => (raw === null || raw === undefined ? { readable: true as const, value: null } : readValue(field, raw)));
    // A value the form cannot show stays untouched: the field is left out
    return own?.readable && first?.readable && fallback?.readable ? [[name, { value: own.value as FieldValue, original: first.value as FieldValue, fallback: fallback.value as FieldValue }]] : [];
  });

  return { changed: answer.changed, shopId: answer.shopId, values: Object.fromEntries(values), attributes: {}, canSave, translated: answer.fields.some(({ value }) => value !== null) };
}

/** Body of PUT without "changed": stored values by field name, null removes the translation of the field. */
export function translationBody(changes: Partial<TranslationEdit>, fields: readonly DesignerField[]): { values: Record<string, unknown> } {
  return {
    values: Object.fromEntries(Object.entries(changes.values ?? {}).flatMap(([name, value]): Array<[string, unknown]> => {
      const field = fields.find((entry) => entry.name === name);
      if (field === undefined) {
        return [];
      }
      if (value === null) {
        return [[name, null]];
      }
      if (value === false) {
        // An empty text means "no translation", the shop reads 0 as "off"
        return [[name, '0']];
      }
      const text = field.form?.format === 'youtube-id' && typeof value === 'string' ? videoIdOf(value) : null;
      return [[name, text ?? writeValue(field, value)]];
    })),
  };
}
