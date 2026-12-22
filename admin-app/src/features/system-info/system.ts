// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Order and colours of the results of the server check, without Vue.
import type { CheckStatus, ServerCheck, WebserverResult } from '../../api/types/system-info';

const ORDER: Record<CheckStatus, number> = { error: 0, warning: 1, ok: 2 };

/** What needs attention first, else in the order of the server. */
export function sortChecks(checks: readonly ServerCheck[]): ServerCheck[] {
  return [...checks].sort((a, b) => ORDER[a.status] - ORDER[b.status]);
}

export function statusColor(status: WebserverResult['status']): string | undefined {
  return { ok: 'success', warning: 'warning', error: 'error', skipped: undefined }[status];
}

/** Part of the text key for the explanation of a check: names have dots ("session.auto_start"), keys must not. */
export function checkKey(name: string): string {
  return name.replace(/\W+/g, '_');
}

/** Values of the requirements: "1" and "0" mean on and off. */
export function isSwitch(check: ServerCheck): boolean {
  return ['0', '1'].includes(check.required) && ['0', '1', ''].includes(check.version);
}
