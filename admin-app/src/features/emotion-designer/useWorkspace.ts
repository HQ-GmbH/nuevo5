// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Room for the grid: the large view without the menu of the backend, and which columns beside the grid are open. The
// choices stay in this browser, because they depend on its window.
import { computed, onScopeDispose, type Ref, ref, watch } from 'vue';

/** From this width on the frame has a menu beside the page (ShellLayout.vue) */
const MENU_FROM = 760;
/** A double click opens the form. If the column came with its first click, the second would hit another place. */
export const DOUBLE_CLICK_MS = 500;
const KEY = 'nuevo5.emotion-designer.';

function storedSwitch(name: string): Ref<boolean> {
  const value = ref(true);
  try {
    value.value = localStorage.getItem(KEY + name) !== '0';
  } catch {
    // the default holds
  }
  watch(value, (next) => {
    try {
      localStorage.setItem(KEY + name, next ? '1' : '0');
    } catch {
      // only the choice is not kept
    }
  }, { flush: 'sync' });

  return value;
}

export interface WorkspaceOptions {
  /** Width of the window */
  width: () => number;
  selected: () => string | null;
  /** The form was asked for: double click, Enter, a new element */
  formOpen: Ref<boolean>;
  /** The mouse holds an element: the cells must keep their size */
  dragging: () => boolean;
}

export function useWorkspace({ width, selected, formOpen, dragging }: WorkspaceOptions) {
  const chosen = storedSwitch('large');
  const library = storedSwitch('library');
  const properties = storedSwitch('properties');

  const possible = computed(() => width() >= MENU_FROM);
  const large = computed(() => possible.value && chosen.value);

  const settled = ref(selected() !== null);
  let timer: ReturnType<typeof setTimeout> | undefined;
  const settle = (): void => {
    if (dragging()) {
      timer = setTimeout(settle, DOUBLE_CLICK_MS);
    } else {
      settled.value = true;
    }
  };
  watch(() => selected() !== null, (any) => {
    clearTimeout(timer);
    settled.value = false;
    if (any) {
      timer = setTimeout(settle, DOUBLE_CLICK_MS);
    }
  }, { flush: 'sync' });
  onScopeDispose(() => clearTimeout(timer));

  /** The column beside the grid; the normal view always has it */
  const showLibrary = computed(() => !large.value || library.value);
  const showProperties = computed(() => !large.value || (selected() !== null && (formOpen.value || (properties.value && settled.value))));

  function toggleProperties(): void {
    // also open if it was asked for once although the column is folded
    const open = properties.value || (formOpen.value && selected() !== null);
    properties.value = !open;
    if (open) {
      formOpen.value = false;
    }
  }

  return {
    possible,
    large,
    showLibrary,
    showProperties,
    /** State of the button, also while no element is chosen */
    propertiesOn: computed(() => properties.value || (formOpen.value && selected() !== null)),
    toggleLarge: (): void => {
      chosen.value = !chosen.value;
      // with the menu there may be less room, and the form would jump up as a dialog
      formOpen.value = false;
    },
    toggleLibrary: (): void => { library.value = !library.value; },
    toggleProperties,
  };
}
