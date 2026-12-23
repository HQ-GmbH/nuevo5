// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Variants of an article (C3c6): configurator selection, rules, inline editing of the variant list and the steps of
// generating, renumbering and "Stammdaten übernehmen".
import { parseNumber } from './articleDetail';
import type { ArticleConfigurator, ArticleVariantRow, ConfiguratorDependency, ConfiguratorPriceVariation, ConfiguratorType, VariantStep } from '../../api/types/articles';

/** Selected group of the configurator form: group id and the selected option ids, both in their order. */
export interface SelectedGroup {
  id: number;
  options: number[];
}

/** Price variation as edited: amount as text. */
export interface PriceVariationEdit {
  options: number[];
  variation: string;
  isGross: boolean;
}

/** Edit state of the configurator tab. */
export interface ConfiguratorEdit {
  type: ConfiguratorType;
  groups: SelectedGroup[];
  dependencies: ConfiguratorDependency[];
  priceVariations: PriceVariationEdit[];
}

/** Fields of a row of the variant list that can be changed in the list (POST …/variants/batch). */
export interface VariantRowEdit {
  number: string;
  additionalText: string;
  active: boolean;
  inStock: string;
  ean: string;
  shippingTime: string;
}

/** Fields of "Mehrfachbearbeitung": only the fields switched on are set for all selected variants. */
export interface BulkEdit {
  active: boolean | null;
  inStock: string | null;
  shippingTime: string | null;
  additionalText: string | null;
}

/** Above this number of combinations the server asks for a confirmation (GET …/variants/generation). */
export const DEFAULT_CONFIRM_ABOVE = 250;

/** Commands of a number pattern, as the server accepts them. */
export const NUMBER_COMMANDS = ['mainDetail.number', 'n', 'options.name'] as const;

export function configuratorEdit(configurator: ArticleConfigurator | null, locale: string): ConfiguratorEdit {
  const format = new Intl.NumberFormat(locale, { maximumFractionDigits: 3, useGrouping: false });
  return {
    type: configurator?.set?.type ?? 0,
    groups: (configurator?.groups ?? []).map((group) => ({ id: group.id, options: group.options.map((option) => option.id) })),
    dependencies: (configurator?.dependencies ?? []).map((rule) => ({ ...rule })),
    priceVariations: (configurator?.priceVariations ?? []).map((rule) => ({ options: [...rule.options], variation: format.format(rule.variation), isGross: rule.isGross })),
  };
}

/** Option ids of the selection, in the order of the groups. */
export function selectedOptions(groups: readonly SelectedGroup[]): number[] {
  return groups.flatMap((group) => group.options);
}

/** Number of combinations of the selection (cross product); 0 without groups or with an empty group. */
export function combinationCount(groups: readonly SelectedGroup[]): number {
  if (groups.length === 0) {
    return 0;
  }
  return groups.reduce((count, group) => count * group.options.length, 1);
}

/** Moves an entry of a list up (-1) or down (+1); returns a new list. */
export function moveItem<T>(list: readonly T[], index: number, delta: -1 | 1): T[] {
  const target = index + delta;
  if (index < 0 || index >= list.length || target < 0 || target >= list.length) {
    return [...list];
  }
  const result = [...list];
  const [item] = result.splice(index, 1);
  result.splice(target, 0, item as T);
  return result;
}

/** Rules without options that are no longer selected, as the server stores them. */
export function prunedRules(edit: ConfiguratorEdit): Pick<ConfiguratorEdit, 'dependencies' | 'priceVariations'> {
  // Price variations without any option chosen are left out as well
  const selected = new Set(selectedOptions(edit.groups));
  return {
    dependencies: edit.dependencies.filter((rule) => selected.has(rule.parentId) && selected.has(rule.childId)),
    priceVariations: edit.priceVariations
      .map((rule) => ({ ...rule, options: rule.options.filter((id) => selected.has(id)) }))
      .filter((rule) => rule.options.length > 0),
  };
}

/** Body of PUT /v1/articles/{id}/configurator. Incomplete rules (no option chosen yet) are left out. */
export function configuratorBody(edit: ConfiguratorEdit): Record<string, unknown> {
  const rules = prunedRules(edit);
  return {
    type: edit.type,
    // A group without options would give no combination; it is not stored
    groups: edit.groups.filter((group) => group.options.length > 0).map((group) => ({ id: group.id, options: [...group.options] })),
    dependencies: rules.dependencies,
    priceVariations: rules.priceVariations.map((rule) => ({ options: rule.options, variation: parseNumber(rule.variation) ?? 0, isGross: rule.isGross })),
  };
}

/** True if a pattern has only known commands and gives distinct numbers ({n}, or {options.name} for renumbering). */
export function validPattern(pattern: string, needsCounter: boolean): boolean {
  const commands = [...pattern.matchAll(/\{([^{}]*)\}/g)].map((match) => match[1] ?? '');
  if (commands.length === 0 || commands.some((command) => !(NUMBER_COMMANDS as readonly string[]).includes(command))) {
    return false;
  }
  return commands.includes('n') || (!needsCounter && commands.includes('options.name'));
}

export function rowEdit(row: ArticleVariantRow): VariantRowEdit {
  return {
    number: row.number,
    additionalText: row.additionalText ?? '',
    active: row.active,
    inStock: String(row.inStock),
    ean: row.ean ?? '',
    shippingTime: row.shippingTime ?? '',
  };
}

/** Changed fields of a row for POST …/variants/batch; null if nothing changed. */
export function rowChanges(row: ArticleVariantRow, edit: VariantRowEdit): Record<string, unknown> | null {
  const original = rowEdit(row);
  const changes: Record<string, unknown> = {};
  if (edit.number.trim() !== original.number) {
    changes.number = edit.number.trim();
  }
  if (edit.active !== original.active) {
    changes.active = edit.active;
  }
  if (edit.inStock.trim() !== original.inStock) {
    changes.inStock = parseNumber(edit.inStock) ?? 0;
  }
  for (const name of ['additionalText', 'ean', 'shippingTime'] as const) {
    if (edit[name].trim() !== original[name]) {
      changes[name] = edit[name].trim() === '' ? null : edit[name].trim();
    }
  }
  return Object.keys(changes).length > 0 ? changes : null;
}

/** Rows of POST …/variants/batch for all changed rows of the list. */
export function batchRows(rows: readonly ArticleVariantRow[], edits: Readonly<Record<number, VariantRowEdit>>): Array<Record<string, unknown>> {
  const result: Array<Record<string, unknown>> = [];
  for (const row of rows) {
    const edit = edits[row.id];
    const changes = edit ? rowChanges(row, edit) : null;
    if (changes) {
      result.push({ id: row.id, ...changes });
    }
  }
  return result;
}

/** Edits after the list was read again: fields of $edits that were changed against $rows stay, all others get the new values. */
export function keptEdits(rows: readonly ArticleVariantRow[], edits: Readonly<Record<number, VariantRowEdit>>, next: readonly ArticleVariantRow[]): Record<number, VariantRowEdit> {
  const before = new Map(rows.map((row) => [row.id, rowEdit(row)]));

  return Object.fromEntries(next.map((row) => {
    const [old, edit] = [before.get(row.id), edits[row.id]];
    const changed = old && edit ? Object.entries(edit).filter(([name, value]) => value !== old[name as keyof VariantRowEdit]) : [];
    return [row.id, { ...rowEdit(row), ...Object.fromEntries(changed) }];
  }));
}

/** Rows of POST …/variants/batch that set the switched-on fields for the selected variants. */
export function bulkRows(ids: readonly number[], edit: BulkEdit): Array<Record<string, unknown>> {
  const fields: Record<string, unknown> = {};
  if (edit.active !== null) {
    fields.active = edit.active;
  }
  if (edit.inStock !== null) {
    fields.inStock = parseNumber(edit.inStock) ?? 0;
  }
  for (const name of ['shippingTime', 'additionalText'] as const) {
    const value = edit[name];
    if (value !== null) {
      fields[name] = value.trim() === '' ? null : value.trim();
    }
  }
  return Object.keys(fields).length === 0 ? [] : ids.map((id) => ({ id, ...fields }));
}

/** Field errors of a batch answer ("variants.<index>.<field>") by variant id and field. */
export function batchErrors(sent: ReadonlyArray<Record<string, unknown>>, errors: ReadonlyArray<{ field: string; code: string }>): Record<number, Record<string, string>> {
  const result: Record<number, Record<string, string>> = {};
  for (const error of errors) {
    const match = /^variants\.(\d+)\.(\w+)$/.exec(error.field);
    const id = match ? sent[Number(match[1])]?.id : undefined;
    if (match && typeof id === 'number') {
      result[id] = { ...(result[id] ?? {}), [match[2] as string]: error.code };
    }
  }
  return result;
}

/**
 * Runs the steps of an endpoint that works in steps (offset, finished) until it is finished, stopped, or makes no
 * progress; calls onStep after each step for the progress display.
 */
export async function runSteps<T extends VariantStep>(
  step: (offset: number) => Promise<T>,
  onStep: (result: T) => void,
  stopped: () => boolean = () => false,
  start = 0,
): Promise<T | null> {
  let offset = start;
  let last: T | null = null;
  for (;;) {
    const result = await step(offset);
    last = result;
    onStep(result);
    if (result.finished || stopped() || result.offset <= offset) {
      return last;
    }
    offset = result.offset;
  }
}
