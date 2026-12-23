// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Where the text of an info symbol opens (components/InfoHint.vue).

const EDGE = 8;

/** Below the symbol and to the right of it; moved to the left at the edge of the window, above it at the lower end. */
export function hintPlace(symbol: Pick<DOMRect, 'left' | 'top' | 'bottom'>, text: Pick<DOMRect, 'width' | 'height'>, view: { width: number; height: number }): { left: number; top: number } {
  const above = symbol.top - text.height;

  return {
    left: Math.max(EDGE, Math.min(symbol.left, view.width - text.width - EDGE)),
    top: symbol.bottom + text.height + EDGE > view.height && above >= EDGE ? above : symbol.bottom,
  };
}
