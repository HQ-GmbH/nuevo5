// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { Problem } from '../../api/client';

/** Message key and parameters for a failed conversion of a cancelled order. */
export function convertError(problem: Problem | null): { key: string; params: Record<string, string> } {
  if (problem?.status === 409 && problem.code === 'not_enough_stock') {
    return { key: 'cancelledOrders.notEnoughStock', params: { numbers: (problem.numbers ?? []).join(', ') } };
  }
  if (problem?.status === 409 && problem.code === 'customer_missing') {
    return { key: 'cancelledOrders.customerMissing', params: {} };
  }
  if (problem?.status === 403) {
    return { key: 'cancelledOrders.forbidden', params: {} };
  }
  if (problem?.status === 404) {
    return { key: 'cancelledOrders.gone', params: {} };
  }
  return { key: 'cancelledOrders.convertFailed', params: {} };
}
