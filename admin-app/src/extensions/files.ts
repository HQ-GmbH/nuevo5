// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Files of plugins: their address and their loading.
import type { ExtensionEntry } from './types';

/** Tests replace the import */
export const parts = {
  importModule: (url: string): Promise<{ default?: unknown }> => import(/* @vite-ignore */ url),
};

/** File in the folder of the plugin; its address changes with every version, as browsers keep files for a month. */
export function fileUrl(entry: Pick<ExtensionEntry, 'baseUrl' | 'hash'>, file: string): string {
  if (!/^(?:[a-z0-9_-][a-z0-9._-]*\/)*[a-z0-9_-][a-z0-9._-]*$/.test(file)) {
    throw new Error(`"${file}" is no file name of a plugin`);
  }
  return `${entry.baseUrl}${file}?v=${entry.hash}`;
}
