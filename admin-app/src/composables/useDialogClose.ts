// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Closing of a dialog with a form: asks first if something was entered. Texts: i18n/shared.ts.
import { computed, type ComputedRef, ref, type Ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useConfirm } from './confirm';
import { leaveGuard } from './useUnsavedChanges';

export interface DialogClose {
  /** For "persistent": a click beside the dialog closes it only as long as nothing was entered */
  changed: ComputedRef<boolean>;
  /** For "cancel" and @update:model-value */
  close: () => Promise<void>;
  /** For @keydown.esc */
  onEscape: (event: KeyboardEvent) => void;
  /** What is entered now counts as the start, e.g. after a record was loaded */
  keep: () => void;
}

/**
 * To be called in setup(), after the watcher that fills the form when the dialog opens.
 *
 * $state: what the user can enter; $busy: closing is not possible now; $filled: opened with what was entered elsewhere
 */
export function useDialogClose(open: Ref<boolean>, state: () => unknown, busy: () => boolean = () => false, filled: () => boolean = () => false): DialogClose {
  const { t } = useI18n();
  const ask = useConfirm();
  const current = computed(() => JSON.stringify(state()));
  const before = ref(current.value);
  const keep = (): void => { before.value = current.value; };
  watch(open, (value) => {
    if (value) {
      before.value = filled() ? '' : current.value;
    }
  }, { immediate: true });

  const isChanged = (): boolean => current.value !== before.value;
  const confirmLeave = leaveGuard(isChanged, () => ask({
    title: t('unsaved.title'),
    text: t('unsaved.text'),
    confirmLabel: t('unsaved.discard'),
    cancelLabel: t('unsaved.stay'),
    danger: true,
    suggestCancel: true,
  }));

  async function close(): Promise<void> {
    if (!busy() && await confirmLeave()) {
      open.value = false;
    }
  }

  function onEscape(event: KeyboardEvent): void {
    // in an open list it only closes the list
    if (!(event.target as Element).closest('.v-select--active-menu, .v-autocomplete--active-menu')) {
      void close();
    }
  }

  return { changed: computed(() => busy() || isChanged()), close, onEscape, keep };
}
