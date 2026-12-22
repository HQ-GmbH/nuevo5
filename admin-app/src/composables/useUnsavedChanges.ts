// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Question before unsaved input is lost: when leaving the page, on reload or closing of the window, and for tabs or shops
// inside the page (confirmLeave). Texts: i18n/shared.ts.
import { onBeforeUnmount, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { onBeforeRouteLeave, onBeforeRouteUpdate } from 'vue-router';
import { reportDirty } from '../dirtyPages';
import { type Ask, useConfirm } from './confirm';

/**
 * Asks once, also if several places ask at the same time (e.g. a second click on the menu while the dialog is open).
 */
export function leaveGuard(dirty: () => boolean, ask: () => Promise<boolean>): () => Promise<boolean> {
  let pending: Promise<boolean> | null = null;

  return () => {
    if (!dirty()) {
      return Promise.resolve(true);
    }
    pending ??= ask().finally(() => {
      pending = null;
    });

    return pending;
  };
}

/** To be called in setup() of a page or of a component inside it. */
export function useUnsavedChanges(dirty: () => boolean, ask: Ask = useConfirm()): { confirmLeave: () => Promise<boolean> } {
  const { t } = useI18n();
  reportDirty(dirty);
  const confirmLeave = leaveGuard(dirty, () => ask({
    title: t('unsaved.title'),
    text: t('unsaved.text'),
    confirmLabel: t('unsaved.discard'),
    cancelLabel: t('unsaved.stay'),
    danger: true,
    suggestCancel: true,
  }));

  // browsers show their own text here and only after the user has typed something
  const onBeforeUnload = (event: BeforeUnloadEvent): void => {
    if (dirty()) {
      event.preventDefault();
    }
  };
  onMounted(() => window.addEventListener('beforeunload', onBeforeUnload));
  onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload));

  onBeforeRouteLeave(() => confirmLeave());
  // same page with another record; a changed query only (filters of a list) keeps the input
  onBeforeRouteUpdate((to, from) => to.path === from.path || confirmLeave());

  return { confirmLeave };
}
