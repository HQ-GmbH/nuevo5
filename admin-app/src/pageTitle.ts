// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Name of the current page, read from its heading: pages set it themselves as soon as the record is loaded, so none of
// them has to report it for the title of the browser tab, the bar of open records and the header on phones.
import { nextTick, onBeforeUnmount, onMounted, type Ref, ref, watch } from 'vue';

export function headingText(root: ParentNode): string {
  const heading = root.querySelector('h1');
  // labels like "preview" in the heading are not part of the name
  const name = [...heading?.childNodes ?? []].filter((node) => !(node instanceof Element && node.classList.contains('v-chip')))
    .map((node) => node.textContent ?? '').join('').replace(/\s+/g, ' ').trim();
  // several pages of one record: PageHeader.vue, "part"
  const part = heading?.getAttribute('data-part') ?? '';

  return name === '' || part === '' ? name : `${part}: ${name}`;
}

/** $container: selector of the element with the page. To be called in setup(); $address changes with every page. */
export function usePageTitle(container: string, address: () => string): Ref<string> {
  const title = ref('');
  let observer: MutationObserver | null = null;
  let frame = 0;

  function read(): void {
    const element = document.querySelector(container);
    title.value = element === null ? '' : headingText(element);
  }
  onMounted(() => {
    const element = document.querySelector(container);
    if (element !== null) {
      // several changes of one drawing are read once
      observer = new MutationObserver(() => {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(read);
      });
      observer.observe(element, { childList: true, subtree: true, characterData: true });
    }
    read();
  });
  watch(address, () => void nextTick(read));
  onBeforeUnmount(() => {
    cancelAnimationFrame(frame);
    observer?.disconnect();
  });

  return title;
}
