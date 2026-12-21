// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Keyboard focus after something it was in is gone: a closed dialog, a removed entry. Without this the browser starts
// again at the top of the page.
import { nextTick, type Ref, watch } from 'vue';

/**
 * Gives the focus back to the element that had it when the dialog was opened. Vuetify does so only for dialogs with an
 * activator. A place the page has focused in the meantime is kept. To be called in setup().
 */
export function returnFocus(open: Readonly<Ref<boolean>>): void {
  let before: HTMLElement | null = null;
  watch(open, (value) => {
    if (typeof document === 'undefined') {
      return;
    }
    if (value) {
      before = document.activeElement === document.body ? null : document.activeElement as HTMLElement | null;
      return;
    }
    const target = before;
    before = null;
    void nextTick(() => {
      const active = document.activeElement;
      if (target?.isConnected && (active === null || active === document.body || active.closest('.v-overlay__content') !== null)) {
        target.focus({ preventScroll: true });
      }
    });
  }, { immediate: true, flush: 'sync' });
}

/** After removing the entry at $index: the "remove" button (data-action) of the next one, else the first input or button. To be called after the change. */
export async function focusAfterRemoval(root: () => Pick<HTMLElement, 'querySelectorAll' | 'querySelector'> | null, index: number): Promise<void> {
  await nextTick();
  const element = root();
  const buttons = element?.querySelectorAll<HTMLElement>('[data-action="remove"]') ?? [];
  (buttons[Math.min(index, buttons.length - 1)] ?? element?.querySelector<HTMLElement>('input, button'))?.focus();
}
