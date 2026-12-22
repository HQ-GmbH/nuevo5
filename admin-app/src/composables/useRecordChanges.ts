// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// useUnsavedChanges for pages whose form counts as changed from the start while a record is created: there the question
// comes only after the user has typed something. Texts: i18n/shared.ts.
import { onBeforeUnmount, onMounted, type Ref, ref } from 'vue';
import { useUnsavedChanges } from './useUnsavedChanges';

/** To be called in setup(). While saving, the page itself moves on to the new record. */
export function useRecordChanges(state: { dirty: Readonly<Ref<boolean>>; saving: Readonly<Ref<boolean>>; creating?: Readonly<Ref<boolean>> }): void {
  const typed = ref(false);
  const onInput = (event: Event): void => {
    typed.value ||= event.target instanceof Element && event.target.closest('#main') !== null;
  };
  onMounted(() => document.addEventListener('input', onInput));
  onBeforeUnmount(() => document.removeEventListener('input', onInput));

  useUnsavedChanges(() => !state.saving.value && state.dirty.value && (state.creating?.value !== true || typed.value));
}
