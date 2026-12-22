// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Names and intervals of cron jobs in words.
import { useI18n } from 'vue-i18n';
import { actionKey, splitInterval } from './cronjobs';

/** To be called in setup(). */
export function useCronjobTexts(): {
  title: (job: { name: string; action: string; origin: string }) => string;
  explanation: (action: string) => string | null;
  intervalText: (seconds: number) => string;
} {
  const { t, te } = useI18n();
  const known = (action: string, part: 'name' | 'text'): string | null => {
    const key = `cronjobs.known.${actionKey(action)}.${part}`;

    return te(key) ? t(key) : null;
  };

  return {
    // The names in the database are a mix of German and English
    title: (job) => (job.origin === 'own' ? null : known(job.action, 'name')) ?? job.name,
    explanation: (action) => known(action, 'text'),
    intervalText: (seconds) => {
      if (seconds === 0) {
        return t('cronjobs.everyCall');
      }
      const { amount, unit } = splitInterval(seconds);

      return t(`cronjobs.every.${unit}`, { count: amount }, amount);
    },
  };
}
