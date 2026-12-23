// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// What the designer shows of an element: kind, short text and picture. Contents are never run or rendered as HTML.
// Names of records and files the page does not know yet are asked for together.
import { computed, type ComputedRef, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Medium } from '../../api/types/common';
import type { Emotion, EmotionComponent } from '../../api/types/emotions';
import { useEntityLabels } from '../../composables/useEntityLabels';
import { resolveMedia } from '../../media';
import { useSessionStore } from '../../stores/session';
import { fieldsOf, formValues, missingFields, type ShortText, shortText } from './document';
import type { DesignerState, ElementData } from './history';
import type { EmotionRegistry } from './registry';

export interface ElementText {
  /** Kind of the element, e.g. "Banner" */
  kind: string;
  text: string;
  /** For MediaPreview; null: no picture */
  medium: Pick<Medium, 'type' | 'path' | 'previewPath'> | null;
  /** The plugin of the element is missing or not active */
  inactive: boolean;
  /** A required field has no value */
  incomplete: boolean;
}

type Short = ShortText & { incomplete: boolean };

/** "winter.jpg" of "media/image/winter.jpg", also of an address */
function fileName(path: string): string {
  const name = path.replace(/[?#].*$/, '').split('/').pop() ?? '';
  try {
    return decodeURIComponent(name);
  } catch {
    return name;
  }
}

function typeOf(path: string): Medium['type'] {
  return /\.(mp4|webm|ogg|ogv|mov)$/i.test(path) ? 'VIDEO' : 'IMAGE';
}

export function useElementTexts(source: { state: () => DesignerState; components: () => ReadonlyMap<number, EmotionComponent>; emotion: () => Emotion | null; registry: EmotionRegistry }): {
  texts: ComputedRef<ReadonlyMap<string, ElementText>>;
  /** "Banner: Winter", also for elements that were removed */
  label: (key: string) => string;
} {
  const { t } = useI18n();
  const session = useSessionStore();
  const entities = useEntityLabels();
  /** null: asked, not found or not asked yet for good */
  const records = shallowRef<ReadonlyMap<string, string | null>>(new Map());
  const files = shallowRef<ReadonlyMap<string, Medium | null>>(new Map());
  // Elements are never changed, only replaced, so typing calculates one element and not all
  let shorts = new WeakMap<ElementData, Short>();
  watch(source.components, () => { shorts = new WeakMap(); }, { flush: 'sync' });

  function shortOf(element: ElementData, component: EmotionComponent | undefined): Short {
    const known = shorts.get(element);
    if (known !== undefined) {
      return known;
    }
    let short: Short = { text: '', mediaPath: null, record: null, incomplete: false };
    if (component !== undefined) {
      const fields = fieldsOf(component);
      const own = source.registry.summary(component.xType, formValues(fields, element.values).values);
      const general = shortText(fields, element.values);
      short = {
        text: own.text ?? general.text,
        mediaPath: own.mediaPath ?? general.mediaPath,
        record: own.text === undefined ? general.record : null,
        incomplete: missingFields(fields, element.values).length > 0,
      };
    }
    shorts.set(element, short);
    return short;
  }

  const recordName = (record: NonNullable<ShortText['record']>): string => `${record.type}|${record.key}|${record.value}`;
  const known = computed(() => Object.entries(source.state().elements).map(([key, element]) => {
    const component = source.components().get(element.componentId);
    return { key, component, short: shortOf(element, component) };
  }));

  const texts = computed(() => new Map(known.value.map(({ key, component, short }): [string, ElementText] => {
    const stored = short.mediaPath === null ? undefined : source.emotion()?.media[short.mediaPath];
    const file = short.mediaPath === null ? null : files.value.get(short.mediaPath) ?? null;
    const medium = stored !== undefined ? { type: typeOf(stored.path ?? ''), path: stored.path, previewPath: stored.thumbnail }
      // not found or not readable: a placeholder says that there should be a picture
      : file ?? (short.mediaPath === null ? null : { type: typeOf(short.mediaPath), path: null, previewPath: null });
    const name = short.record === null ? '' : records.value.get(recordName(short.record)) ?? String(short.record.value);

    return [key, {
      kind: component === undefined ? t('designer.unknownKind') : component.name,
      text: short.text || name || (short.mediaPath === null ? '' : fileName(short.mediaPath)),
      medium,
      inactive: component === undefined || component.plugin?.active === false,
      incomplete: short.incomplete,
    }];
  })));

  const removed = new Map<string, string>();
  function label(key: string): string {
    const text = texts.value.get(key);
    if (text === undefined) {
      return removed.get(key) ?? t('designer.unknownKind');
    }
    const name = text.text === '' ? text.kind : `${text.kind}: ${text.text}`;
    removed.set(key, name);
    return name;
  }

  async function resolveRecords(): Promise<void> {
    const wanted = known.value.flatMap(({ short }) => (short.record !== null && !records.value.has(recordName(short.record)) ? [short.record] : []));
    if (wanted.length === 0) {
      return;
    }
    records.value = new Map([...records.value, ...wanted.map((record): [string, null] => [recordName(record), null])]);
    const found = await Promise.all(wanted.map((record) => entities.resolve(record.type, record.key, [record.value])
      .then(({ items }): [string, string | null] => [recordName(record), items.get(record.value)?.label ?? null])
      // the stored value is shown instead
      .catch((): [string, null] => [recordName(record), null])));
    records.value = new Map([...records.value, ...found]);
  }

  async function resolveFiles(): Promise<void> {
    const wanted = [...new Set(known.value.flatMap(({ short: { mediaPath } }) => (mediaPath !== null && source.emotion()?.media[mediaPath] === undefined && !files.value.has(mediaPath) && !/^https?:/i.test(mediaPath) ? [mediaPath] : [])))];
    if (wanted.length === 0 || !session.can('mediamanager', 'read')) {
      return;
    }
    files.value = new Map([...files.value, ...wanted.map((path): [string, null] => [path, null])]);
    const found = await resolveMedia(session.api(), wanted, 'path').catch(() => new Map<number | string, Medium>());
    files.value = new Map([...files.value, ...[...found].map(([path, medium]): [string, Medium] => [String(path), medium])]);
  }

  watch(known, () => {
    void resolveRecords();
    void resolveFiles();
  });

  return { texts, label };
}
