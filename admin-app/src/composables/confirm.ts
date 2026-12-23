// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// ConfirmDialog opened from code (useUnsavedChanges, useDelete), so a page needs no dialog in its template.
import { type AppContext, defineComponent, getCurrentInstance, h, reactive, render } from 'vue';
import type { Usage, UsageSuggestion } from '../api/types/common';
import ConfirmDialog from '../components/ConfirmDialog.vue';

export interface ConfirmQuestion {
  title: string;
  text?: string;
  warning?: string;
  confirmLabel: string;
  cancelLabel?: string;
  suggestCancel?: boolean;
  danger?: boolean;
  usages?: Usage[];
  suggestion?: UsageSuggestion;
  blocked?: boolean;
  requireText?: string;
}

/** Asks the user; true if confirmed. */
export type Ask = (question: ConfirmQuestion) => Promise<boolean>;

/** Time of the closing animation, then the dialog is removed. */
const CLOSE_MS = 400;

function open(context: AppContext | null, question: ConfirmQuestion): Promise<boolean> {
  return new Promise((resolve) => {
    const state = reactive({ open: true });
    const host = document.createElement('div');
    const finish = (answer: boolean): void => {
      if (!state.open) {
        return;
      }
      state.open = false;
      resolve(answer);
      setTimeout(() => render(null, host), CLOSE_MS);
    };
    const Dialog = defineComponent(() => () => h(ConfirmDialog, {
      ...question,
      open: state.open,
      onConfirm: () => finish(true),
      onCancel: () => finish(false),
      'onUpdate:open': (value: boolean) => {
        if (!value) {
          finish(false);
        }
      },
    }));
    const node = h(Dialog);
    // the plugins of the page (Vuetify, texts) also for the dialog
    node.appContext = context;
    // not at once: an Esc that asks the question (TranslationDialog) would reach the new dialog as well and close it
    setTimeout(() => render(node, host));
  });
}

/** To be called in setup(), or with the context of the application. */
export function useConfirm(context: AppContext | null = getCurrentInstance()?.appContext ?? null): Ask {
  return (question) => open(context, question);
}
