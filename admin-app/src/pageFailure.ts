// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// A page that cannot be shown at all: its files cannot be loaded (e.g. after an update) or drawing it fails. The layout
// shows the page for errors instead (layouts/ShellLayout.vue).
import { shallowRef } from 'vue';

/** Address of the page that failed */
export const pageFailure = shallowRef<string | null>(null);

export function reportPageFailure(path: string): void {
  pageFailure.value = path;
}

/**
 * Whether Vue reports an error of setup() or of drawing, so that there is nothing to see. Errors of clicks and requests
 * leave the page as it is, with the input in it. The built version reports the number instead of the text.
 */
export function stopsPage(info: string): boolean {
  return ['setup function', 'render function'].includes(info) || /runtime-[01]$/.test(info);
}
