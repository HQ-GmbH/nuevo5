// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Document of SandboxPreview.vue, without Vue so it can be tested.

/**
 * HTML for the sandboxed frame. The frame takes over the Content-Security-Policy of the page: <style> elements need its
 * nonce, else mails and documents would be shown without their styles. Scripts get none, and the sandbox forbids them
 * anyway. Links open in a new window, which the sandbox forbids as well: a click does nothing instead of replacing the
 * preview.
 */
export function previewDocument(html: string, nonce: string | null): string {
  const styled = nonce === null || !/^[A-Za-z0-9+/=_-]+$/.test(nonce) ? html : html.replace(/<style\b(?![^>]*\snonce\s*=)/gi, `<style nonce="${nonce}"`);
  const base = '<base target="_blank">';
  const head = /<head\b[^>]*>/i.exec(styled);
  if (head) {
    const end = head.index + head[0].length;
    return `${styled.slice(0, end)}${base}${styled.slice(end)}`;
  }
  const start = /^\s*(?:<!doctype[^>]*>)?\s*(?:<html\b[^>]*>)?/i.exec(styled)?.[0] ?? '';

  return `${start === '' ? '<!doctype html>' : start}${base}${styled.slice(start.length)}`;
}

/** Whether the document loads something from other hosts, which the preview cannot show. */
export function hasExternalContent(html: string, ownOrigin: string): boolean {
  for (const [, address = ''] of html.matchAll(/(?:\ssrc\s*=\s*["']?|url\(\s*["']?|<link\b[^>]*\shref\s*=\s*["']?)((?:https?:)?\/\/[^"'\s)>]+)/gi)) {
    try {
      if (new URL(address, ownOrigin).origin !== ownOrigin) {
        return true;
      }
    } catch {
      return true;
    }
  }

  return false;
}
