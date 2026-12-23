// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts of the checks. A check or finding without a text of its own still shows its key.
import { useI18n } from 'vue-i18n';
import { formatDate, formatDateTime, formatNumber } from '../../format';

export interface ShownFinding {
  code: string;
  count: number;
  params: Record<string, string | number>;
}

/** "1" and "0" of a requirement mean on and off; an extension without a version is missing. */
export function requirementValue(params: ShownFinding['params'], name: 'required' | 'found'): 'on' | 'off' | 'absent' | null {
  const [required, found, value] = [params.required, params.found, params[name]].map((item) => String(item ?? ''));
  if (name === 'found' && value === '' && params.group === 'extension') {
    return 'absent';
  }
  if (['0', '1'].includes(required ?? '') && ['0', '1', ''].includes(found ?? '')) {
    return value === '1' ? 'on' : 'off';
  }

  return value === '' ? 'absent' : null;
}

/** To be called in setup(). */
export function useCheckTexts(): {
  title: (key: string) => string;
  meaning: (key: string) => string;
  advice: (key: string) => string;
  finding: (key: string, item: ShownFinding) => string;
} {
  const { t, te } = useI18n();
  const text = (path: string, fallback: string): string => (te(path) ? t(path) : fallback);

  return {
    // "security" is the summary of all security checks for users who may not see them
    title: (key) => text(`systemChecks.checks.${key}.title`, key === 'security' ? t('systemChecks.group.security') : key),
    meaning: (key) => text(`systemChecks.checks.${key}.meaning`, ''),
    advice: (key) => text(`systemChecks.checks.${key}.advice`, ''),
    finding: (key, item) => {
      const path = item.code === 'check_failed' ? 'systemChecks.failed' : `systemChecks.checks.${key}.finding.${item.code}`;
      const values: Record<string, string> = { count: formatNumber(item.count, 0) };
      for (const [name, value] of Object.entries(item.params)) {
        values[name] = name === 'until' || name === 'asOf' ? formatDate(String(value)) : name === 'since' ? (value === '' ? t('systemChecks.never') : formatDateTime(String(value))) : typeof value === 'number' ? formatNumber(value, 0) : value === '' ? t('systemChecks.missing') : value;
      }
      if (key === 'requirements') {
        // results from before an update have no name yet
        values.name ??= '–';
        for (const name of ['required', 'found'] as const) {
          const state = requirementValue(item.params, name);
          values[name] = state === null ? String(item.params[name]) : t(`systemChecks.requirement.${state}`);
        }
      }

      return te(path) ? t(path, values, item.count) : item.code;
    },
  };
}
