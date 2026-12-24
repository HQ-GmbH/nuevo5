// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Runs actions of plugins for the pages of the records and for the lists: question, lock, message, failures and loading
// again. What is offered comes from actionsFor() in registry.ts; ExtensionActionItems.vue and ExtensionActionMessage.vue
// show it. Texts: i18nRecord.ts.
import { onScopeDispose, shallowReactive, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { type Ask, useConfirm } from '../composables/confirm';
import type { ActionTarget, ExtensionAction, ExtensionText } from './types';

/** Result of the last action, ready to be shown. */
export interface ActionOutcome {
  type: 'success' | 'warning' | 'error';
  text: string;
  /** Records the action did not work for; the reason is plain text of the plugin */
  failed: ReadonlyArray<{ id: number; reason: string }>;
}

export interface ActionRunner {
  /** The action at work, null while its question is open. Only one runs at a time. */
  readonly running: ExtensionAction | null;
  readonly outcome: ActionOutcome | null;
  /** True if the action has ended without an error; false also if the user has said no. Never rejects. */
  run: (action: ExtensionAction, target?: ActionTarget) => Promise<boolean>;
  /** Puts the message away */
  dismiss: () => void;
}

interface Options {
  /** Loads the record or the list again after an action that asks for it */
  reload: () => unknown;
  /** What the actions belong to, e.g. the ID of the record on the page: after a change the result of an action still at work is dropped */
  scope?: () => unknown;
  ask?: Ask;
}

/** Titles of answers without an explanation for the user */
const TITLES = /^(?:Error|Bad Request|Not Found|Conflict|Unprocessable (?:Content|Entity))$/;
const GENERAL: Readonly<Record<number, string>> = { 0: 'offline', 403: 'forbidden', 404: 'notFound', 409: 'conflict', 422: 'invalid' };

/** Plugins without TypeScript may return anything. */
function failures(value: unknown): Array<{ id: number; reason: string }> {
  return (Array.isArray(value) ? value : []).flatMap((item: unknown) => {
    const { id, reason } = (item ?? {}) as { id?: unknown; reason?: unknown };
    return Number.isInteger(Number(id)) ? [{ id: Number(id), reason: typeof reason === 'string' ? reason : '' }] : [];
  });
}

/** To be called in setup(). One runner per page: several places share its lock and its message. */
export function useExtensionActions({ reload, scope, ask = useConfirm() }: Options): ActionRunner {
  const { t } = useI18n();
  const words = ({ key, values }: ExtensionText): string => t(key, values);
  /** Counts the changes of the scope */
  let turn = 0;
  let locked = false;

  /** Null: the user has cancelled the question for the password */
  function errorText(error: unknown, action: ExtensionAction): string | null {
    const { status, code, message } = (error ?? {}) as { status?: unknown; code?: unknown; message?: unknown };
    if (code === 'password_cancelled') {
      return null;
    }
    if (typeof status === 'number' && [400, 404, 409, 422].includes(status) && typeof message === 'string' && message !== '' && !TITLES.test(message)) {
      return message;
    }
    const general = typeof status === 'number' ? GENERAL[status] : undefined;

    return general !== undefined ? t(`extensions.problem.${general}`) : t('extensions.action.failed', { action: words(action.label), plugin: action.owner.label });
  }

  async function perform(action: ExtensionAction, target: ActionTarget, current: number): Promise<boolean> {
    const count = target.ids?.length ?? 0;
    if (count > action.max) {
      state.outcome = { type: 'warning', text: t('extensions.action.tooMany', { count, max: action.max }), failed: [] };
      return false;
    }
    if (action.confirm !== null) {
      const { title, text, confirmLabel, danger } = action.confirm;
      const confirmed = await ask({ title: words(title), ...(text !== null ? { text: words(text) } : {}), confirmLabel: words(confirmLabel), danger });
      if (!confirmed || current !== turn) {
        return false;
      }
    }
    state.running = action;
    try {
      const result = await action.run(target);
      if (current !== turn) {
        return true;
      }
      const failed = failures(result.failed);
      if (result.message !== undefined || failed.length > 0) {
        state.outcome = { type: failed.length > 0 ? 'warning' : 'success', text: result.message !== undefined ? words(result.message) : t('extensions.action.someFailed'), failed };
      }
      if (result.reload === true) {
        // the action itself has worked
        await Promise.resolve().then(reload).catch((error: unknown) => { console.error(error); });
      }
      return true;
    } catch (error) {
      console.error(`Action "${action.key}" of the plugin "${action.owner.plugin}" failed`, error);
      const text = current === turn ? errorText(error, action) : null;
      if (text !== null) {
        state.outcome = { type: 'error', text, failed: [] };
      }
      return false;
    }
  }

  const state = shallowReactive<{ -readonly [K in keyof ActionRunner]: ActionRunner[K] }>({
    running: null,
    outcome: null,
    async run(action, target = {}) {
      if (locked) {
        return false;
      }
      const current = turn;
      locked = true;
      state.outcome = null;
      try {
        return await perform(action, target, current);
      } finally {
        if (current === turn) {
          locked = false;
          state.running = null;
        }
      }
    },
    dismiss() {
      state.outcome = null;
    },
  });

  function leave(): void {
    turn += 1;
    locked = false;
    state.running = null;
    state.outcome = null;
  }
  if (scope !== undefined) {
    watch(scope, leave, { flush: 'sync' });
  }
  onScopeDispose(leave);

  return state;
}
