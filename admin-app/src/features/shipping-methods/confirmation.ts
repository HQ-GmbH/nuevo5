// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Question before a change that leaves countries or payment methods without a shipping method, and deleting with it.
import { ref, type Ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { type AdminApiClient, ApiError, type Problem } from '../../api/client';
import type { UsagePreview } from '../../api/types/common';
import type { ShippingConsequence, ShippingMethodProblem } from '../../api/types/shipping-methods';
import { useConfirm } from '../../composables/confirm';
import { deleteRecord } from '../../composables/useDelete';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { pluginChecks } from '../../usages';

/** Consequences of a refused change; null: refused for another reason. */
export function consequencesOf(problem: Problem): ShippingConsequence[] | null {
  return problem.code === 'confirm_changes' ? (problem as ShippingMethodProblem).consequences ?? [] : null;
}

/** To be called in setup(). */
export function useConsequences(): (consequences: readonly ShippingConsequence[], deleting: boolean) => Promise<boolean> {
  const { t } = useI18n();
  const ask = useConfirm();
  const text = ({ type, count, examples }: ShippingConsequence): string => {
    const names = examples.join(', ');

    return t(`shippingMethod.confirm.${type}`, { names: count > examples.length ? t('shippingMethod.confirm.more', { names }) : names, n: count }, count);
  };

  return (consequences, deleting) => ask({
    title: t(deleting ? 'shippingMethod.confirm.deleteTitle' : 'shippingMethod.confirm.title'),
    text: consequences.map(text).join(' '),
    confirmLabel: t(deleting ? 'shippingMethod.confirm.yesDelete' : 'shippingMethod.confirm.yes'),
    danger: deleting,
  });
}

/** The user said no to the consequences */
class Refused extends Error {}

/** Deletes one shipping method or several at once, after the questions. To be called in setup(). */
export function useShippingDelete(done: (count: number) => void): {
  remove: (methods: ReadonlyArray<{ id: number; name: string }>) => Promise<void>;
  busy: Ref<boolean>;
  error: Ref<string | null>;
} {
  const { t } = useI18n();
  const session = useSessionStore();
  const ask = useConfirm();
  const askConsequences = useConsequences();
  const busy = ref(false);
  const error = ref<string | null>(null);

  /** Sends the request again with the confirmation if the user agrees to what the API found */
  async function confirmed<T>(send: (confirmed: boolean) => Promise<T>): Promise<T> {
    try {
      return await send(false);
    } catch (reason) {
      const consequences = reason instanceof ApiError ? consequencesOf(reason.problem) : null;
      if (consequences === null) {
        throw reason;
      }
      if (!(await askConsequences(consequences, true))) {
        throw new Refused();
      }

      return send(true);
    }
  }

  async function removeOne(api: AdminApiClient, method: { id: number; name: string }): Promise<boolean> {
    const client: Pick<AdminApiClient, 'get' | 'delete'> = {
      get: (path) => api.get(path),
      delete: (path) => confirmed((yes) => api.delete(yes ? `${path}${path.includes('?') ? '&' : '?'}confirmed=1` : path)),
    };

    return await deleteRecord(client, { type: 'shipping-method', id: method.id, path: `/shipping-methods/${method.id}` }, (findings) => ask({
      title: t(findings.forceable ? 'confirm.deleteTitle' : 'confirm.blockedTitle', { label: method.name }),
      text: findings.forceable ? t('shippingMethod.remove.text') : t('confirm.blockedText'),
      confirmLabel: t('confirm.delete'),
      danger: true,
      usages: findings.usages,
      suggestion: findings.suggestion,
      blocked: !findings.forceable,
    })) === 'deleted';
  }

  async function removeMany(api: AdminApiClient, methods: ReadonlyArray<{ id: number; name: string }>): Promise<boolean> {
    const query = new URLSearchParams(methods.map(({ id }) => ['ids[]', String(id)]));
    const records = (await api.get<UsagePreview>(`/usages/shipping-method?${query}`)).data;
    const used = new Set(records.filter(({ usages }) => usages.length > 0).map(({ id }) => id));
    if (used.size > 0) {
      await ask({
        title: t('shippingMethod.remove.blockedTitle'),
        text: t('shippingMethod.remove.blockedMany', { names: methods.filter(({ id }) => used.has(id)).map(({ name }) => name).join(', ') }),
        confirmLabel: t('confirm.delete'),
        blocked: true,
        usages: pluginChecks(records),
      });

      return false;
    }
    if (!(await ask({
      title: t('shippingMethod.remove.titleMany', methods.length),
      text: `${methods.map(({ name }) => name).join(', ')}. ${t('shippingMethod.remove.text')}`,
      confirmLabel: t('confirm.delete'),
      danger: true,
    }))) {
      return false;
    }
    await confirmed((yes) => api.post('/shipping-methods/batch-delete', { ids: methods.map(({ id }) => id), ...(yes ? { confirmed: true } : {}) }));

    return true;
  }

  async function remove(methods: ReadonlyArray<{ id: number; name: string }>): Promise<void> {
    const [first] = methods;
    if (busy.value || first === undefined) {
      return;
    }
    busy.value = true;
    error.value = null;
    try {
      const api = session.api();
      if (await (methods.length === 1 ? removeOne(api, first) : removeMany(api, methods))) {
        done(methods.length);
      }
    } catch (reason) {
      if (reason instanceof Refused) {
        return;
      }
      if (!(reason instanceof ApiError)) {
        throw reason;
      }
      error.value = t(problemKey(reason.problem));
    } finally {
      busy.value = false;
    }
  }

  return { remove, busy, error };
}
