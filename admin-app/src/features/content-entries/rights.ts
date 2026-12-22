// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
/** Name of the right of a type (docs/backend/content-types.md). */
export function entryRight(name: string): string {
  return `custom${name.toLowerCase()}`;
}
