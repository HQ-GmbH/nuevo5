// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Forms of the text and media elements, without Vue so they can be tested: order and groups of the fields, video ID from
// an address and hints about settings that do not fit together (docs/backend/emotion-elements-content.md).
import type { ConfigField } from '../../api/types/common';
import type { ElementField, ElementValue } from '../emotion-designer/types';

/** Names of the fields in the order of the form; without a group first, then the groups. */
export interface FormLayout {
  main: readonly string[];
  groups?: Readonly<Record<string, readonly string[]>>;
}

/**
 * Fields as ConfigForm shows them. A field the layout does not know, e.g. of a plugin or a later version, stands after
 * the main fields, so none gets lost.
 */
export function arrange(fields: readonly ElementField[], { main, groups = {} }: FormLayout): ConfigField[] {
  const grouped = Object.values(groups).flat();
  const names = [...main, ...fields.map(({ name }) => name).filter((name) => !main.includes(name) && !grouped.includes(name))];
  const pick = (list: readonly string[], group?: string): ConfigField[] => list.flatMap((name) => {
    const field = fields.find((entry) => entry.name === name);
    return field === undefined ? [] : [{ ...field, value: null, inherited: false, ...(group === undefined ? {} : { group }) } as unknown as ConfigField];
  });

  return [...pick(names), ...Object.entries(groups).flatMap(([group, list]) => pick(list, group))];
}

const VIDEO_ID = /^[A-Za-z0-9_-]{11}$/;

/** ID of the video in an address of YouTube; null: no such address. Nothing is requested. */
export function youtubeId(text: string): string | null {
  const address = text.trim();
  if (!/^(https?:\/\/)?([a-z]+\.)?(youtube(-nocookie)?\.com|youtu\.be)\//i.test(address)) {
    return null;
  }
  try {
    const url = new URL(/^https?:/i.test(address) ? address : `https://${address}`);
    const parts = url.pathname.split('/').filter((part) => part !== '');
    const id = url.hostname.toLowerCase().endsWith('youtu.be') ? parts[0] : url.searchParams.get('v') ?? (['embed', 'v', 'shorts', 'live'].includes(parts[0] ?? '') ? parts[1] : undefined);

    return id !== undefined && VIDEO_ID.test(id) ? id : null;
  } catch {
    return null;
  }
}

/** What is stored for a text typed or pasted as video: the ID of an address, else the text without spaces around it. */
export function videoIdOf(text: string): string {
  return youtubeId(text) ?? text.trim();
}

type Values = Readonly<Record<string, ElementValue>>;

/** Number of a field; what is typed arrives as text. */
function numberOf(value: ElementValue | undefined): number {
  return typeof value === 'number' || typeof value === 'string' ? Number(value) || 0 : 0;
}

/** Keys of the hints for a YouTube video. */
export function youtubeHints(values: Values): string[] {
  const [start, end] = [numberOf(values.video_start), numberOf(values.video_end)];

  return [
    ...(values.load_video_on_confirmation === false ? ['consent'] : []),
    ...(values.video_loop === true && (start > 0 || end > 0) ? ['loop'] : []),
    ...(end > 0 && end <= start ? ['end'] : []),
  ];
}

/** Keys of the hints for a video. */
export function videoHints(values: Values): string[] {
  return [
    ...(values.autoplay === true && values.muted === false ? ['sound'] : []),
    ...(values.controls === true && (values.videoMode === 'cover' || values.videoMode === 'stretch') ? ['controls'] : []),
  ];
}
