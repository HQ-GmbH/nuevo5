// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// A plugin that should say whether it needs a record and cannot (faulty or of another SDK version) comes from the API as
// a usage of its own type, whose label is a whole sentence for the user.
import { ApiError } from './api/client';
import type { Usage, UsagePreview } from './api/types/common';

const PLUGIN_CHECK = 'plugin-check';

export function isPluginCheck(usage: Pick<Usage, 'type'>): boolean {
  return usage.type === PLUGIN_CHECK;
}

/** Usages without the plugins that cannot answer. */
export function realUsages(usages: readonly Usage[]): Usage[] {
  return usages.filter((usage) => !isPluginCheck(usage));
}

/** The sentence for several records: it is the same for each of them. */
export function pluginChecks(records: UsagePreview['data']): Usage[] {
  return records.flatMap((record) => record.usages).filter(isPluginCheck).slice(0, 1);
}

/** The sentence in a refusal of the API; null if that has another reason. */
export function pluginCheckText(error: unknown): string | null {
  return (error instanceof ApiError ? error.problem.usages?.find(isPluginCheck)?.label : null) ?? null;
}
