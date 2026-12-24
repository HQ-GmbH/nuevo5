// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Explanations and intervals of cron jobs in words. Their names come from the server, which sorts the list by them.
import { useI18n } from 'vue-i18n';
import { actionKey, splitInterval } from './cronjobs';

/** To be called in setup(). */
export function useCronjobTexts(): {
  explanation: (action: string) => string | null;
  intervalText: (seconds: number) => string;
} {
  const { t, te } = useI18n();
  return {
    explanation: (action) => {
      const key = `cronjobs.known.${actionKey(action)}.text`;

      return te(key) ? t(key) : null;
    },
    intervalText: (seconds) => {
      if (seconds === 0) {
        return t('cronjobs.everyCall');
      }
      const { amount, unit } = splitInterval(seconds);

      return t(`cronjobs.every.${unit}`, { count: amount }, amount);
    },
  };
}
