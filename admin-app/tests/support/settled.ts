// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { vi } from 'vitest';

/**
 * Resolves when nothing is left to do: every import() that has started, also inside a component, has loaded and what
 * follows from it has run. In these tests everything else is done before the next timer. Pages load parts of themselves
 * on demand, and with many tests at the same time that takes much longer than any fixed time to wait for.
 */
export function settled(): Promise<void> {
  return vi.dynamicImportSettled();
}
