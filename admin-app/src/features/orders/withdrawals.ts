// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Withdrawals of an order (R1, § 356a BGB): what the consumer withdrew.
import type { OrderWithdrawal } from '../../api/types/orders';

/**
 * Lines describing the part of the contract withdrawn: the chosen positions, then the free text. Empty means
 * the whole order.
 */
export function withdrawalExtent(withdrawal: Pick<OrderWithdrawal, 'positions' | 'scope'>): string[] {
  const lines = withdrawal.positions.map((position) => `${position.quantity} × ${position.name} (${position.number})`);
  const scope = withdrawal.scope.trim();
  if (scope !== '') {
    lines.push(scope);
  }
  return lines;
}

/** State shown at a withdrawal, as the filter of the order list has it: a cancelled or refunded order settles it too. */
export function withdrawalState(withdrawal: Pick<OrderWithdrawal, 'processedAt'>, order: { statusId: number; paymentStatusId: number }): 'processed' | 'settled' | 'open' {
  if (withdrawal.processedAt !== null) {
    return 'processed';
  }

  return order.statusId === 4 || order.paymentStatusId === 20 ? 'settled' : 'open';
}
