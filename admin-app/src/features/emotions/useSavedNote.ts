// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// The message after saving once more at the bottom of the window, if its place is scrolled out or covered.
import { nextTick, ref, type Ref } from 'vue';

/** Height at the top of the window where the header and the head of the page cover the messages: their scroll-margin-top */
function covered(place: HTMLElement): number {
  return Number.parseFloat(getComputedStyle(place).scrollMarginTop) || 0;
}

export function useSavedNote(place: Readonly<Ref<HTMLElement | null>>, hidden: () => boolean = () => false): { open: Ref<boolean>; text: Ref<string>; close: () => void; show: (message: string) => Promise<void> } {
  const open = ref(false);
  const text = ref('');

  async function show(message: string): Promise<void> {
    await nextTick();
    text.value = message;
    open.value = message !== '' && (hidden() || (place.value !== null && place.value.getBoundingClientRect().bottom <= covered(place.value)));
  }

  return { open, text, close: () => { open.value = false; }, show };
}
