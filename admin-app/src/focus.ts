// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Keyboard focus after something it was in is gone: a closed dialog, a removed entry. Without this the browser starts
// again at the top of the page.
import { nextTick, type Ref, watch } from 'vue';

/** Nothing has the focus, or something in a dialog or menu that is closing. */
function isLost(): boolean {
  const active = document.activeElement;

  return active === null || active === document.body || active.closest('.v-overlay__content') !== null;
}

/** The button of the menu $element is in: the entries of a menu are gone as soon as it closes. */
function openerOf(element: HTMLElement | null): HTMLElement | null {
  const id = element?.closest('.v-overlay')?.id ?? '';

  return id === '' ? null : [...document.querySelectorAll<HTMLElement>('[aria-controls]')].find((button) => button.getAttribute('aria-controls') === id) ?? null;
}

/**
 * Gives the focus back to the element that had it when the dialog was opened, or to the button of its menu. Vuetify does
 * so only for dialogs with an activator. A place the page has focused in the meantime is kept. To be called in setup().
 */
export function returnFocus(open: Readonly<Ref<boolean>>): void {
  let before: HTMLElement | null = null;
  let opener: HTMLElement | null = null;
  watch(open, (value) => {
    if (typeof document === 'undefined') {
      return;
    }
    if (value) {
      before = document.activeElement === document.body ? null : document.activeElement as HTMLElement | null;
      opener = openerOf(before);
      return;
    }
    const targets = [opener, before];
    before = null;
    opener = null;
    void nextTick(() => {
      const target = targets.find((element) => element?.isConnected);
      if (target && isLost()) {
        target.focus({ preventScroll: true });
      }
    });
  }, { immediate: true, flush: 'sync' });
}

/** For places the page shows after an action whose button is gone: a message or a heading, with tabindex="-1". */
export async function focusIfLost(target: () => HTMLElement | null | undefined): Promise<void> {
  await nextTick();
  if (typeof document !== 'undefined' && isLost()) {
    target()?.focus({ preventScroll: true });
  }
}

/**
 * For the message after an action that disabled its own button, e.g. saving. Waits for the page, whose own choice counts;
 * a field or another place somebody is in keeps the focus.
 */
export async function focusIfDisabled(target: () => HTMLElement | null | undefined): Promise<void> {
  if (typeof document === 'undefined') {
    return;
  }
  // the browser takes the focus from a disabled button with the next picture only
  await new Promise((resolve) => { requestAnimationFrame(() => requestAnimationFrame(resolve)); });
  const active = document.activeElement;
  if (active === null || active === document.body || active.matches(':disabled')) {
    target()?.focus({ preventScroll: true });
  }
}

/** The heading of the page, after its content was loaded anew. */
export function focusHeading(): Promise<void> {
  return focusIfLost(() => {
    const heading = document.querySelector<HTMLElement>('.page-header h1');
    heading?.setAttribute('tabindex', '-1');

    return heading;
  });
}

/** The first field with an error inside $root; false: there is none. */
export async function focusFirstError(root: () => Pick<HTMLElement, 'querySelector'> | null): Promise<boolean> {
  await nextTick();
  const field = root()?.querySelector<HTMLElement>('.v-input--error :is(input:not([type="hidden"]), textarea, button)') ?? null;
  field?.focus();

  return field !== null;
}

/** After removing the entry at $index: the "remove" button (data-action) of the next one, else the first input or button. To be called after the change. */
export async function focusAfterRemoval(root: () => Pick<HTMLElement, 'querySelectorAll' | 'querySelector'> | null, index: number): Promise<void> {
  await nextTick();
  const element = root();
  const buttons = element?.querySelectorAll<HTMLElement>('[data-action="remove"]') ?? [];
  (buttons[Math.min(index, buttons.length - 1)] ?? element?.querySelector<HTMLElement>('input, button'))?.focus();
}

/**
 * For lists whose entries are deleted after a question and a request: the click on "remove" (data-action) is remembered,
 * and once the list is up to date restore() focuses the next entry, unless something else has the focus by then.
 */
export function useRemovalFocus(root: () => HTMLElement | null): { remember: (event: Event) => void; restore: () => Promise<void> } {
  let index = 0;

  return {
    remember: ({ currentTarget }) => {
      index = Math.max(0, [...(root()?.querySelectorAll('[data-action="remove"]') ?? [])].indexOf(currentTarget as Element));
    },
    restore: async () => {
      await nextTick();
      if (typeof document !== 'undefined' && (document.activeElement === null || document.activeElement === document.body)) {
        await focusAfterRemoval(root, index);
      }
    },
  };
}
