// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// What is wrong with the parts of plugins, as texts for ExtensionProblems.vue and ExtensionNotice.vue.
import { extensionProblems, extensions } from './state';
import type { ExtensionEntry } from './types';

export interface ProblemLine {
  plugin: string;
  /** Text "extensions.status.<status>" */
  status: string;
  values: Record<string, string>;
}

const KNOWN = ['sdk_too_old', 'sdk_too_new', 'invalid_manifest', 'prefix_taken', 'not_public', 'invalid_files'];

export function statusLine(entry: ExtensionEntry): ProblemLine {
  return {
    plugin: entry.plugin,
    status: KNOWN.includes(entry.status) ? entry.status : 'other',
    values: { plugin: entry.label, prefix: entry.prefix, needed: (entry.sdk ?? []).join(' / '), own: extensions.sdk },
  };
}

/** For one plugin, or for all. */
export function problemLines(plugin: string | null = null): ProblemLine[] {
  return [
    ...extensionProblems.value.map(statusLine),
    ...extensions.failed.map((item): ProblemLine => ({ plugin: item.plugin, status: item.reason, values: { plugin: item.label } })),
  ].filter((line) => plugin === null || line.plugin === plugin);
}
