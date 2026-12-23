// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Line below the name on the three pages of a shopping world. Texts: i18n/pages.ts.
import type { Emotion } from '../../api/types/emotions';
import { deviceText } from './emotions';

type Translate = (key: string, values?: Record<string, string | number>) => string;

/** "Active, all devices"; landing pages are named, everything else is an ordinary shopping world. */
export function pageSubtitle({ settings: { active, landingPage, parentId, devices }, children }: Pick<Emotion, 'settings' | 'children'>, t: Translate): string {
  return [
    t(active ? 'emotions.state.active' : 'emotions.state.inactive'),
    ...(landingPage ? [parentId !== null ? t('emotions.settings.subpage') : t(children.length > 0 ? 'emotions.kind.master' : 'emotions.kind.landingPage')] : []),
    [0, 1, 2, 3, 4].every((device) => devices.includes(device)) ? t('emotions.devices.allOf') : devices.length === 0 ? t('emotions.devices.noneChosen') : deviceText(devices, t),
  ].join(', ');
}
