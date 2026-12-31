// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Hints of the server about a shopping world ("warnings") as texts. Texts: i18n/hints.ts.
import type { EmotionWarning } from '../../api/types/emotions';

type Translate = (key: string, values?: Record<string, string | number>) => string;

const KNOWN = ['no_shop', 'parent_inactive', 'replacement_without_streams', 'stream_list_empty', 'stream_missing', 'same_category_device', 'outside_grid', 'value_missing', 'link_removed'];
/** Their texts can name the shopping worlds or elements */
const NAMED = ['same_category_device', 'outside_grid', 'value_missing', 'link_removed'];
const MAX_NAMES = 5;

/** "A", "B" and 3 more */
export function nameList(names: readonly string[], t: Translate): string {
  const shown = names.slice(0, MAX_NAMES).map((name) => t('emotionHints.quoted', { name })).join(', ');

  return names.length > MAX_NAMES ? `${shown} ${t('emotionHints.more', { n: names.length - MAX_NAMES })}` : shown;
}

/** Nobody sees the shopping world: StreamListEmpty.vue offers the way out, never without a click. */
export function visibleToNobody(warnings: readonly EmotionWarning[] | undefined): boolean {
  return warnings?.some(({ code }) => code === 'stream_list_empty') === true;
}

/** One text per code. $elementName names an element, null if the page does not know it; then none is named. */
export function hintTexts(warnings: readonly EmotionWarning[] | undefined, t: Translate, elementName: (id: number) => string | null = () => null): string[] {
  const byCode = new Map<string, Array<string | null>>();
  const named = (id: number, links: readonly string[] | undefined): string | null => {
    const name = elementName(id);

    return name === null || links === undefined ? name : [name, links.filter((link) => link !== '').join(', ')].filter((part) => part !== '').join(': ');
  };
  for (const { code, emotions, elementIds, links } of warnings ?? []) {
    const key = KNOWN.includes(code) ? code : 'other';
    byCode.set(key, [...(byCode.get(key) ?? []), ...(emotions?.map(({ name }) => name) ?? elementIds?.map((id) => named(id, links)) ?? [])]);
  }

  return [...byCode].map(([code, found]) => {
    const names = [...new Set(found.filter((name) => name !== null))];

    return NAMED.includes(code) && names.length > 0 && !found.includes(null)
      ? t(`emotionHints.warning.${code}_named`, { names: nameList(names, t) })
      : t(`emotionHints.warning.${code}`);
  });
}
