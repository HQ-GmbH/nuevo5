// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Whether the current page has input that is not saved, for the mark in the bar of open records. Pages report it through
// composables/useUnsavedChanges.ts, the frame of the classic backend itself.
import { computed, onScopeDispose, shallowReactive } from 'vue';

const checks = shallowReactive(new Set<() => boolean>());

export const pageIsDirty = computed(() => [...checks].some((check) => check()));

/** To be called in setup(); ends with the component. */
export function reportDirty(check: () => boolean): void {
  checks.add(check);
  onScopeDispose(() => checks.delete(check));
}
