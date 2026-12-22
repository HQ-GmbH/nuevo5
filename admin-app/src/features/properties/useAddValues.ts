// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Adds values to a property one after the other, so they keep their order. What could not be added is kept with the reason.
import { type Ref, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';

export interface FailedValue {
  value: string;
  text: string;
}

export function useAddValues(): { add: (groupId: number, values: readonly string[]) => Promise<boolean>; adding: Ref<boolean>; failed: Ref<FailedValue[]> } {
  const { t, te } = useI18n();
  const session = useSessionStore();
  const adding = ref(false);
  const failed = ref<FailedValue[]>([]);

  /** true if every value was added. */
  async function add(groupId: number, values: readonly string[]): Promise<boolean> {
    if (adding.value) {
      return false;
    }
    adding.value = true;
    failed.value = [];
    try {
      for (const [index, value] of values.entries()) {
        try {
          await session.api().post('/property-values', { groupId, value });
        } catch (error) {
          if (!(error instanceof ApiError)) {
            throw error;
          }
          const code = error.problem.errors?.[0]?.code;
          const text = t(code !== undefined && te(`form.error.${code}`) ? `form.error.${code}` : problemKey(error.problem));
          if (error.status === 422 || error.status === 409) {
            failed.value = [...failed.value, { value, text }];
          } else {
            // server not reachable, signed out or no right: the others would fail as well
            failed.value = [...failed.value, ...values.slice(index).map((rest) => ({ value: rest, text }))];
            break;
          }
        }
      }
    } finally {
      adding.value = false;
    }

    return failed.value.length === 0;
  }

  return { add, adding, failed };
}
