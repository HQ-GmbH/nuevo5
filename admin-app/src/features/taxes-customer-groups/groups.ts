// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Calculations and small steps of the pages for taxes, customer groups and price groups, without Vue components.
import { computed, type ComputedRef, type Ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { FieldError } from '../../api/client';
import type { MoveStep, PriceGroupDiscount, TaxRule } from '../../api/types/taxes-customer-groups';
import { useShops } from '../../composables/useShops';

/** Value of a number field: Vuetify gives text while the user types. null if empty or no number. */
export function toNumber(value: unknown): number | null {
  if (typeof value === 'number') {
    return Number.isFinite(value) ? value : null;
  }
  if (typeof value !== 'string' || value.trim() === '') {
    return null;
  }
  const number = Number(value.trim().replace(',', '.'));

  return Number.isFinite(number) ? number : null;
}

export type Scope = 'everywhere' | 'area' | 'country' | 'state';

type Place = Pick<TaxRule, 'areaId' | 'countryId' | 'stateId'>;

/** Most specific condition of a rule. */
export function ruleScope(rule: Place): Scope {
  if (rule.stateId !== null) {
    return 'state';
  }
  if (rule.countryId !== null) {
    return 'country';
  }

  return rule.areaId !== null ? 'area' : 'everywhere';
}

/** Conditions to send for a choice of the form; what a wider choice does not ask for is emptied. */
export function placeOf(scope: Scope, place: Place): Place {
  return {
    areaId: scope === 'area' ? place.areaId : null,
    countryId: scope === 'country' || scope === 'state' ? place.countryId : null,
    stateId: scope === 'state' ? place.stateId : null,
  };
}

/** Rules in the order in which the shop prefers them: state, country, zone, everywhere. */
export function sortRules(rules: readonly TaxRule[]): TaxRule[] {
  const order: Record<Scope, number> = { state: 0, country: 1, area: 2, everywhere: 3 };
  const place = (rule: TaxRule): string => [rule.country ?? rule.area ?? '', rule.state ?? ''].join(' ');

  return [...rules].sort((a, b) => a.customerGroupId - b.customerGroupId || order[ruleScope(a)] - order[ruleScope(b)] || place(a).localeCompare(place(b)) || a.id - b.id);
}

/** An OSS suggestion whose country or customer group changes is an own rule from then on. */
export function losesOss(rule: TaxRule | null, next: { countryId: number | null; customerGroupId: number | null }): boolean {
  return rule !== null && rule.ossSuggestion && (rule.countryId !== next.countryId || rule.customerGroupId !== next.customerGroupId);
}

export function gross(net: number, rate: number): number {
  return Math.round(net * (100 + rate)) / 100;
}

export function discounted(price: number, percent: number): number {
  return Math.round(price * (100 - percent)) / 100;
}

export interface TierPreview {
  from: number;
  /** End of the range, null for the last one */
  to: number | null;
  discount: number;
}

/**
 * Ranges of discounts by value or quantity, sorted, with a first range without discount if the first one starts later.
 * Incomplete and repeated rows are left out. $step: distance between two ranges, 1 for pieces.
 */
export function tierPreview(tiers: ReadonlyArray<{ from: unknown; discount: unknown }>, start: number, step: number): TierPreview[] {
  const complete = new Map<number, number>();
  for (const tier of tiers) {
    const from = toNumber(tier.from);
    const discount = toNumber(tier.discount);
    if (from !== null && discount !== null && from >= start && !complete.has(from)) {
      complete.set(from, discount);
    }
  }
  const rows = [...complete].sort(([a], [b]) => a - b).map(([from, discount]) => ({ from, discount }));
  if (rows.length > 0 && rows[0]!.from > start) {
    rows.unshift({ from: start, discount: 0 });
  }

  return rows.map((row, index) => ({ ...row, to: rows[index + 1] === undefined ? null : Math.round((rows[index + 1]!.from - step) * 100) / 100 }));
}

/** Copies the discounts of a customer group to others; what those had is replaced. */
export function copyDiscounts<T extends Pick<PriceGroupDiscount, 'customerGroupId'>>(rows: readonly T[], source: number, targets: readonly number[], copy: (row: T, target: number) => T): T[] {
  const others = targets.filter((target) => target !== source);

  return [
    ...rows.filter((row) => !others.includes(row.customerGroupId)),
    ...others.flatMap((target) => rows.filter((row) => row.customerGroupId === source).map((row) => copy(row, target))),
  ];
}

export interface MoveResult {
  moved: number;
  failed: MoveStep['failed'];
}

/** Moves all customers step by step; $progress gets the state after every step. */
export async function moveCustomers(step: (afterId: number) => Promise<MoveStep>, progress: (moved: number, remaining: number) => void): Promise<MoveResult> {
  const result: MoveResult = { moved: 0, failed: [] };
  let afterId = 0;
  for (;;) {
    const answer = await step(afterId);
    result.moved += answer.moved;
    result.failed.push(...answer.failed);
    progress(result.moved, answer.remaining);
    // an answer that does not get ahead would repeat for ever
    if (answer.finished || answer.lastId <= afterId) {
      return result;
    }
    afterId = answer.lastId;
  }
}

/** Key of the text for an error code: own ones of this module first. */
export function errorKey(code: string, exists: (key: string) => boolean): string {
  return [`groupForm.error.${code}`, `form.error.${code}`].find(exists) ?? 'form.error.invalid';
}

/** To be called in setup(): texts of the errors of a field. */
export function useFieldErrors(errors: Ref<FieldError[]>): (field: string) => string[] {
  const { t, te } = useI18n();

  return (field) => errors.value.filter((error) => error.field === field).map(({ code }) => t(errorKey(code, te)));
}

/** To be called in setup(): currency of the default shop, for examples and amounts. */
export function useCurrency(): ComputedRef<string | null> {
  const { shops } = useShops();

  return computed(() => shops.value.find((shop) => shop.default)?.currency ?? null);
}
