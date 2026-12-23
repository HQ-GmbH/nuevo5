// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Switches, checkboxes and radio groups that only show their value: Vuetify marks them for the eye only (a class, see
// styles/backend.css). One watcher for all pages gives screen readers the same information.

const BOX = '.v-input:is(.v-switch, .v-checkbox) input[type=checkbox]';
const GROUP = '.v-input.v-radio-group [role=radiogroup]';

type Control = Pick<Element, 'closest' | 'getAttribute' | 'removeAttribute' | 'setAttribute'>;

/** Sets or removes aria-readonly as the class of the field says. Only on a difference, the watcher sees attributes. */
export function markReadonly(control: Control): void {
  const readonly = control.closest('.v-input')?.classList.contains('v-input--readonly') === true;
  if (readonly === (control.getAttribute('aria-readonly') === 'true')) {
    return;
  }
  if (readonly) {
    control.setAttribute('aria-readonly', 'true');
  } else {
    control.removeAttribute('aria-readonly');
  }
}

/** Watches all fields below $root, also those of dialogs and later pages. Returns the function that ends it. */
export function watchReadonlyControls(root: HTMLElement): () => void {
  const find = (): void => root.querySelectorAll(`${BOX}, ${GROUP}`).forEach(markReadonly);
  let planned = 0;
  const changes = new MutationObserver(() => {
    planned ||= requestAnimationFrame(() => {
      planned = 0;
      find();
    });
  });
  changes.observe(root, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
  find();

  return () => {
    changes.disconnect();
    cancelAnimationFrame(planned);
  };
}
