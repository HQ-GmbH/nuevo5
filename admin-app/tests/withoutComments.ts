// nuevo5 – new backend. Copyright (c) 2027 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
/** Rendered page without the comments Vue leaves as placeholders. */
export function withoutComments(html: string): string {
  return html.split('<!--').map((part, index) => (index === 0 ? part : part.slice(part.indexOf('-->') + 3))).join('');
}
