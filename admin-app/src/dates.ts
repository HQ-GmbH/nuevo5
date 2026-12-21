// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Ranges of days (DateRange.vue), without Vue so they can be tested.
import { isoDate } from './format';
import type { DateRangeValue } from './lists';

export const DATE_PRESETS = ['today', '7d', '30d', 'month', 'lastMonth', 'year', 'lastYear'] as const;
export type DatePreset = (typeof DATE_PRESETS)[number];

/** Days of a preset, seen from $today; "7d" are the last seven days including today. */
export function presetRange(preset: DatePreset, today: Date = new Date()): { from: string; to: string } {
  const year = today.getFullYear();
  const month = today.getMonth();
  const day = today.getDate();
  const range = (from: Date, to: Date): { from: string; to: string } => ({ from: isoDate(from), to: isoDate(to) });
  switch (preset) {
    case 'today':
      return range(today, today);
    case '7d':
      return range(new Date(year, month, day - 6), today);
    case '30d':
      return range(new Date(year, month, day - 29), today);
    case 'month':
      return range(new Date(year, month, 1), today);
    case 'lastMonth':
      return range(new Date(year, month - 1, 1), new Date(year, month, 0));
    case 'year':
      return range(new Date(year, 0, 1), today);
    case 'lastYear':
      return range(new Date(year - 1, 0, 1), new Date(year - 1, 11, 31));
  }
}

/** Preset that gives exactly this range, null for own days. */
export function matchingPreset(value: DateRangeValue, presets: readonly DatePreset[], today: Date = new Date()): DatePreset | null {
  return presets.find((preset) => {
    const range = presetRange(preset, today);
    return range.from === value.from && range.to === value.to;
  }) ?? null;
}

/** What is wrong with a range: "order" (from after to), "max" (after the last allowed day) or null. */
export function rangeProblem(value: DateRangeValue, max: string | null = null): 'order' | 'max' | null {
  if (value.from !== null && value.to !== null && value.from > value.to) {
    return 'order';
  }
  // "YYYY-MM-DD" sorts like the days
  return max !== null && ((value.from ?? '') > max || (value.to ?? '') > max) ? 'max' : null;
}
