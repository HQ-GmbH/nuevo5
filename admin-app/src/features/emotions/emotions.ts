// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shopping worlds: texts of the list, plan for deleting several, settings form and what it sends. Without Vue.
import type { AdminApiClient } from '../../api/client';
import type { FieldValue, ListPage, UsagePreview } from '../../api/types/common';
import type { Emotion, EmotionDeleteResult, EmotionListItem, EmotionSettings } from '../../api/types/emotions';
import { formatDate } from '../../format';
import { chunks } from '../manufacturers/manufacturers';

type Translate = (key: string, values?: Record<string, string | number>) => string;

/** Devices of the "copy for" choice; numbers as in s_emotion.device */
export const DEVICE_GROUPS = { desktop: [0], tablet: [1, 2], phone: [3, 4] } as const;
export type DeviceGroup = keyof typeof DEVICE_GROUPS;

/** "All", "Desktop, tablet"; only one of two views of a device is named as such. */
export function deviceText(devices: readonly number[], t: Translate): string {
  if ([0, 1, 2, 3, 4].every((device) => devices.includes(device))) {
    return t('emotions.devices.all');
  }
  const names = (Object.keys(DEVICE_GROUPS) as DeviceGroup[]).flatMap((group) => {
    const chosen = DEVICE_GROUPS[group].filter((device) => devices.includes(device));

    return chosen.length === DEVICE_GROUPS[group].length ? [t(`emotions.devices.${group}`)] : chosen.map((device) => t(`emotions.device.${device}`));
  });

  return names.length === 0 ? t('emotions.devices.none') : names.join(', ');
}

export function kindText(row: Pick<EmotionListItem, 'landingPage' | 'parentId' | 'parentName' | 'childCount'>, t: Translate): string {
  if (!row.landingPage) {
    return t('emotions.kind.category');
  }
  if (row.parentId !== null) {
    return t('emotions.kind.child', { name: row.parentName ?? `#${row.parentId}` });
  }

  return t(row.childCount > 0 ? 'emotions.kind.master' : 'emotions.kind.landingPage');
}

/** Categories, for landing pages the shops */
export function placeText(row: Pick<EmotionListItem, 'landingPage' | 'categories' | 'categoryCount' | 'shops'>, t: Translate): string {
  if (row.landingPage) {
    return row.shops.length === 0 ? t('emotions.noShop') : row.shops.map(({ name }) => name).join(', ');
  }
  const more = row.categoryCount - row.categories.length;
  const names = row.categories.map(({ name }) => name).join(', ');

  return [
    names === '' ? t('emotions.noCategory') : more > 0 ? t('emotions.andMore', { names, n: more }) : names,
    ...(row.shops.length > 0 ? [t('emotions.onlyShops', { names: row.shops.map(({ name }) => name).join(', ') })] : []),
  ].join(' · ');
}

/** The days as they were set, not converted to the zone of the browser */
export function stateText(row: Pick<EmotionListItem, 'state' | 'validFrom' | 'validTo'>, t: Translate, locale?: string): string {
  if (row.state === 'scheduled' && row.validFrom !== null) {
    return t('emotions.state.from', { date: formatDate(row.validFrom.slice(0, 10), locale) });
  }
  if (row.state === 'expired' && row.validTo !== null) {
    return t('emotions.state.until', { date: formatDate(row.validTo.slice(0, 10), locale) });
  }

  return t(`emotions.state.${row.state}`);
}

/** Name of a copy, within the length the server accepts */
export function copyName(name: string, t: Translate): string {
  const suffix = t('emotions.copy.suffix');

  return `${name.slice(0, 255 - suffix.length)}${suffix}`;
}

/** Current rows, also of shopping worlds that are not on the page of the list */
export async function loadRows(api: Pick<AdminApiClient, 'get'>, ids: readonly number[]): Promise<EmotionListItem[]> {
  const rows: EmotionListItem[] = [];
  for (const part of chunks(ids)) {
    rows.push(...(await api.get<ListPage<EmotionListItem>>(`/emotions?${new URLSearchParams({ limit: '100', 'filter[id][in]': part.join(',') })}`)).data);
  }

  return rows;
}

// Deleting several

export interface DeletePlan {
  /** Requests in this order: landing pages for other devices before their main page */
  parts: Array<{ ids: number[]; force: boolean }>;
  /** Number that will be deleted */
  count: number;
  /** Used elsewhere, but not so that it prevents deleting */
  used: string[];
  /** These stay */
  kept: Array<{ name: string; reason: 'children' | 'setting' | 'used' }>;
}

/**
 * A main page is only blocked by the landing pages that are not deleted with it. "force" is sent only for those whose
 * other usages the question names.
 */
export function deletePlan(rows: readonly EmotionListItem[], usages: UsagePreview['data']): DeletePlan {
  const blocking = new Map(usages.map(({ id, usages: found }) => [id, found.filter(({ effect }) => effect === 'blocks')]));
  const free = (row: EmotionListItem): boolean => (blocking.get(row.id) ?? []).length === 0;
  const kept: DeletePlan['kept'] = [];
  const deleted: EmotionListItem[] = [];
  for (const row of rows) {
    const children = rows.filter((child) => child.landingPage && child.parentId === row.id && child.id !== row.id && free(child)).length;
    const left = (blocking.get(row.id) ?? []).filter(({ type, count }) => type !== 'emotion' || count > children);
    if (left.length === 0) {
      deleted.push(row);
    } else {
      kept.push({ name: row.name, reason: left.some(({ type }) => type === 'emotion') ? 'children' : left.some(({ type }) => type === 'setting') ? 'setting' : 'used' });
    }
  }
  const used = (row: EmotionListItem): boolean => usages.find(({ id }) => id === row.id)?.usages.some(({ effect }) => effect !== 'blocks') === true;
  const parts = [true, false].flatMap((child) => [false, true].flatMap((force) => chunks(deleted.filter((row) => (row.parentId !== null) === child && used(row) === force).map(({ id }) => id)).map((ids) => ({ ids, force }))));

  return { parts, count: deleted.length, used: deleted.filter(used).map(({ name }) => name), kept };
}

export function deleteResults(answers: ReadonlyArray<{ results: EmotionDeleteResult[] }>): { deleted: number[]; blocked: number[]; failed: number[] } {
  const all = answers.flatMap(({ results }) => results);
  const ids = (...states: Array<EmotionDeleteResult['status']>): number[] => all.filter(({ status }) => states.includes(status)).map(({ id }) => id);

  // one that somebody else deleted meanwhile is gone as wanted
  return { deleted: ids('deleted', 'not_found'), blocked: ids('blocked'), failed: ids('failed') };
}

// Settings

/** Settings of the page; columns, spacing and height belong to the designer, see docs/backend/emotions.md */
const PLAIN = ['name', 'active', 'landingPage', 'parentId', 'showListing', 'listingVisibility', 'seoTitle', 'seoKeywords', 'seoDescription', 'templateId', 'fullscreen'] as const;
const LISTS = ['categoryIds', 'shopIds', 'devices', 'customerStreamIds', 'replacementIds'] as const;
const TIMES = ['validFrom', 'validTo'] as const;

/** "YYYY-MM-DD" and "HH:MM" as the inputs have them, in the zone of the server */
export interface TimeEdit {
  date: string;
  time: string;
}

export type SettingsEdit = Pick<EmotionSettings, (typeof PLAIN)[number] | (typeof LISTS)[number]> & Record<(typeof TIMES)[number], TimeEdit> & {
  /** Text while it is typed */
  position: number | string | null;
  attributes: Record<string, FieldValue>;
};

export interface SettingsBody {
  settings?: Partial<EmotionSettings>;
  attributes?: Record<string, FieldValue>;
}

/** The part of "2026-01-01T08:30:00+01:00" the inputs show; not converted to the zone of the browser. */
export function timeEdit(stored: string | null): TimeEdit {
  return { date: stored?.slice(0, 10) ?? '', time: stored?.slice(11, 16) ?? '' };
}

/** Value to send. A time nobody changed keeps its seconds, a date alone means the whole day. */
export function timeValue(edit: TimeEdit, stored: string | null): string | null {
  if (edit.date === '') {
    return null;
  }
  if (edit.time === '') {
    return edit.date;
  }

  return `${edit.date}T${edit.time === timeEdit(stored).time ? stored!.slice(11, 19) : `${edit.time.slice(0, 5)}:00`}`;
}

export function settingsState({ settings, attributes }: Pick<Emotion, 'settings' | 'attributes'>): SettingsEdit {
  return {
    ...Object.fromEntries(PLAIN.map((name) => [name, settings[name]])) as Pick<EmotionSettings, (typeof PLAIN)[number]>,
    ...Object.fromEntries(LISTS.map((name) => [name, [...settings[name]]])) as Pick<EmotionSettings, (typeof LISTS)[number]>,
    position: settings.position,
    validFrom: timeEdit(settings.validFrom),
    validTo: timeEdit(settings.validTo),
    attributes: { ...attributes },
  };
}

/** The order counts only for the replaced shopping worlds and customer streams, which are stored in it. */
function sameList(name: (typeof LISTS)[number], a: readonly number[], b: readonly number[]): boolean {
  const sorted = (list: readonly number[]): number[] => (name === 'customerStreamIds' || name === 'replacementIds' ? [...list] : [...list].sort((x, y) => x - y));

  return JSON.stringify(sorted(a)) === JSON.stringify(sorted(b));
}

/** Empty text, empty list, "off" and no value are the same. */
function sameValue(a: FieldValue | undefined, b: FieldValue | undefined): boolean {
  const normal = (value: FieldValue | undefined): FieldValue => (value === undefined || value === '' || value === false || (Array.isArray(value) && value.length === 0) ? null : value);

  return JSON.stringify(normal(a)) === JSON.stringify(normal(b));
}

/** Only what changed: opening and saving must not touch anything the shop shows. */
export function settingsBody({ settings, attributes }: Pick<Emotion, 'settings' | 'attributes'>, edit: SettingsEdit): SettingsBody {
  const changed: Record<string, unknown> = {};
  for (const name of PLAIN) {
    // a cleared input is null
    const value = edit[name] ?? (typeof settings[name] === 'string' ? '' : null);
    // chosen before the switch to a category, where the form has no input for it and the server refuses it
    const hidden = name === 'parentId' && value !== null && !edit.landingPage;
    if (value !== settings[name] && !hidden) {
      changed[name] = value;
    }
  }
  for (const name of LISTS) {
    if (!sameList(name, edit[name], settings[name])) {
      changed[name] = [...edit[name]];
    }
  }
  if (String(edit.position ?? '') !== String(settings.position)) {
    changed.position = String(edit.position ?? '').trim() === '' ? null : Number(edit.position);
  }
  for (const name of TIMES) {
    const stored = timeEdit(settings[name]);
    if (edit[name].date !== stored.date || (edit[name].time ?? '') !== stored.time) {
      changed[name] = timeValue(edit[name], settings[name]);
    }
  }
  const fields = Object.entries(edit.attributes).filter(([name, value]) => !sameValue(value, attributes[name]));

  return {
    ...(Object.keys(changed).length > 0 ? { settings: changed as Partial<EmotionSettings> } : {}),
    ...(fields.length > 0 ? { attributes: Object.fromEntries(fields) } : {}),
  };
}

/**
 * The form after an answer of the server: $next, but what was typed since $base stays. For answers that belong to an
 * earlier state of the form: a save during which someone goes on typing, or a change that is saved on its own.
 */
export function rebase(base: SettingsEdit, edit: SettingsEdit, next: SettingsEdit): SettingsEdit {
  const typed = <T extends object>(before: T, now: T): Partial<T> => Object.fromEntries(Object.entries(now).filter(([name, value]) => JSON.stringify(value) !== JSON.stringify(before[name as keyof T]))) as Partial<T>;

  return { ...next, ...typed(base, edit), attributes: { ...next.attributes, ...typed(base.attributes, edit.attributes) as Record<string, FieldValue> } };
}

/** Name of an input whose entry cannot be sent: a time needs its date. */
export function timeProblems(edit: SettingsEdit): Array<(typeof TIMES)[number]> {
  return TIMES.filter((name) => edit[name].date === '' && (edit[name].time ?? '') !== '');
}
