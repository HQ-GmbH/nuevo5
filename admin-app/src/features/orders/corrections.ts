// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Cancellations and credit notes over parts of an invoice: what the dialog enters and sends. The amounts come from the API.
import type { Problem } from '../../api/client';
import type { CorrectionInvoice, CorrectionOverview, CorrectionPosition } from '../../api/types/orders';

/** Entered per position, as text of the field: quantity of goods, amount of the rest. Empty: 0 or the proposal. */
export type CorrectionEntries = Record<number, string>;

export const isProduct = (position: CorrectionPosition): boolean => position.kind === 'product';

/** Number of an entry, null if it is none. */
export function entered(text: string | undefined): number | null {
  const value = (text ?? '').trim().replace(',', '.');
  return value === '' || !Number.isFinite(Number(value)) ? null : Number(value);
}

/** Key of the text why an entry is not possible, null if it is. */
export function entryError(position: CorrectionPosition, text: string | undefined): 'whole' | 'exceeds' | 'decimals' | null {
  const value = entered(text);
  if (value === null) {
    return (text ?? '').trim() === '' ? null : 'whole';
  }
  if (isProduct(position)) {
    return !Number.isInteger(value) ? 'whole' : value < 0 || value > position.openQuantity ? 'exceeds' : null;
  }
  if (Math.abs(Math.round(value * 100) - value * 100) > 0.0001) {
    return 'decimals';
  }

  return Math.abs(value) > Math.abs(position.openAmount) || value * position.openAmount < 0 ? 'exceeds' : null;
}

/** Everything that is left, as entries. */
export function everythingOpen(invoice: CorrectionInvoice): CorrectionEntries {
  return Object.fromEntries(invoice.positions.map((position) => [position.position, isProduct(position) ? String(position.openQuantity) : position.openAmount.toFixed(2)]));
}

/** Positions of the request; goods without quantity and amounts that are left to the proposal are not sent. */
export function correctionPositions(invoice: CorrectionInvoice, entries: CorrectionEntries): Array<{ position: number; quantity?: number; amount?: number }> {
  return invoice.positions.flatMap((position) => {
    const value = entered(entries[position.position]);
    if (value === null || (isProduct(position) && value === 0)) {
      return [];
    }

    return [isProduct(position) ? { position: position.position, quantity: value } : { position: position.position, amount: value }];
  });
}

/** Whether the entries can be something to correct: goods, or an amount other than 0. */
export function hasEntries(invoice: CorrectionInvoice, entries: CorrectionEntries): boolean {
  return correctionPositions(invoice, entries).some((position) => (position.quantity ?? position.amount ?? 0) !== 0);
}

/** Newest withdrawal that says which articles of the invoice come back, with its quantities. */
export function withdrawalEntries(overview: CorrectionOverview, invoiceId: number): { receivedAt: string; entries: CorrectionEntries } | null {
  for (const withdrawal of overview.withdrawals) {
    const positions = withdrawal.invoices.find((invoice) => invoice.invoiceId === invoiceId)?.positions ?? [];
    if (positions.length > 0) {
      return { receivedAt: withdrawal.receivedAt, entries: Object.fromEntries(positions.map((position) => [position.position, String(position.quantity)])) };
    }
  }

  return null;
}

/** Why nothing can be corrected at all, as key of the text. */
export function blockedProblem(problem: CorrectionInvoice['problem']): string {
  return `orderCorrection.problem.${problem === 'positions_changed' ? 'positionsChanged' : problem === 'corrections_changed' ? 'correctionsChanged' : 'positionsUnknown'}`;
}

/** Key of the text for a refused request. */
export function correctionProblem(problem: Problem | null): string {
  const known: Record<string, string> = {
    correction_changed: 'changed',
    correction_nothing_left: 'nothingLeft',
    correction_exceeds: 'exceeds',
    correction_not_positive: 'notPositive',
    correction_positions_unknown: 'positionsUnknown',
    correction_positions_changed: 'positionsChanged',
    correction_corrections_changed: 'correctionsChanged',
    correction_invoice_missing: 'invoiceMissing',
    correction_negative_amount: 'negativeAmount',
    correction_whole_only: 'wholeOnly',
    accounting_document_exists: 'changed',
    order_busy: 'busy',
  };
  const key = problem?.code === undefined ? undefined : known[problem.code];
  if (key !== undefined) {
    return `orderCorrection.problem.${key}`;
  }

  return problem?.status === 403 ? 'order.forbidden' : 'orderCorrection.problem.failed';
}
