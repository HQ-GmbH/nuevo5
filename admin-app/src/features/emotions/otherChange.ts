// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Who changed a shopping world while it was open here, for the message about the conflict. Texts: i18n/hints.ts.
import type { AdminApiClient } from '../../api/client';
import type { Emotion } from '../../api/types/emotions';
import { formatDateTime } from '../../format';

export interface OtherChange {
  time: string;
  /** null: not known, or the role may not see names of others */
  by: { name: string; self: boolean } | null;
}

/**
 * The answer 409 does not say who or when; both come from the current state. null: not known, e.g. because the shopping
 * world was changed by deleting another one, which leaves the date and the name of the last saving.
 */
export async function loadOtherChange(api: AdminApiClient, open: Emotion): Promise<OtherChange | null> {
  try {
    const { modifiedAt, modifiedBy = null } = await api.get<Emotion>(`/emotions/${open.id}`);

    return modifiedAt === null || modifiedAt === open.modifiedAt ? null : { time: modifiedAt, by: modifiedBy };
  } catch {
    // the message works without it
    return null;
  }
}

export function otherChangeTitle(change: OtherChange | null, t: (key: string, values?: Record<string, string>) => string, locale: string): string {
  if (change === null) {
    return t('emotionHints.changed.unknown');
  }
  const time = formatDateTime(change.time, locale);
  if (change.by === null) {
    return t('emotionHints.changed.time', { time });
  }

  return change.by.self ? t('emotionHints.changed.self', { time }) : t('emotionHints.changed.name', { name: change.by.name, time });
}
