// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// What removing the sample data leaves, as text for the question before and for the result.
import type { ComposerTranslation } from 'vue-i18n';
import type { DemoDataKept } from '../../api/types/setup-checklist';
import { formatNumber } from '../../format';

/** More names than this help nobody in a dialog. */
const MAX_NAMES = 5;
/** Reasons that are no place of use */
const STATES = ['changed', 'order'];

interface Texts {
  t: ComposerTranslation;
  te: (key: string) => boolean;
}

function typeName(type: string, { t, te }: Texts): string {
  const key = `usage.type.${type}`;

  return te(key) ? t(key) : type;
}

function reasonText(kept: DemoDataKept, texts: Texts): string {
  const { t } = texts;
  const states = kept.reasons.filter((reason) => STATES.includes(reason.type)).map((reason) => t(`setupChecklist.demo.reason.${reason.type}`));
  const used = [...new Set(kept.reasons.filter((reason) => !STATES.includes(reason.type)).map((reason) => reason.label ?? typeName(reason.type, texts)))];

  return [...states, ...(used.length > 0 ? [t('setupChecklist.demo.reason.used', { where: used.join(', ') })] : [])].join(', ');
}

function names(kept: DemoDataKept[], texts: Texts, reasons: boolean): string {
  const shown = kept.slice(0, MAX_NAMES).map((entry) => (reasons ? `${entry.name} (${reasonText(entry, texts)})` : entry.name)).join(', ');

  return kept.length > MAX_NAMES ? `${shown} ${texts.t('usage.more', { n: formatNumber(kept.length - MAX_NAMES, 0) })}` : shown;
}

interface Group {
  title: string;
  entries: DemoDataKept[];
  reasons: boolean;
}

/** One group per kind: first what is only deactivated, then what stays as it is. */
function groups(kept: DemoDataKept[], texts: Texts): Group[] {
  const deactivated = kept.filter((entry) => entry.deactivated);
  const others = kept.filter((entry) => !entry.deactivated);

  return [
    ...(deactivated.length > 0 ? [{ title: texts.t('setupChecklist.demo.deactivated'), entries: deactivated, reasons: false }] : []),
    ...[...new Set(others.map((entry) => entry.type))].map((type) => ({ title: typeName(type, texts), entries: others.filter((entry) => entry.type === type), reasons: true })),
  ];
}

/** For the result: names and reasons. */
export function keptLines(kept: DemoDataKept[], texts: Texts): { title: string; names: string }[] {
  return groups(kept, texts).map(({ title, entries, reasons }) => ({ title, names: names(entries, texts, reasons) }));
}

/** For the question: only how many of each kind. */
export function keptCounts(kept: DemoDataKept[], texts: Texts): string {
  return groups(kept, texts).map(({ title, entries }) => `${title}: ${formatNumber(entries.length, 0)}`).join('; ');
}
