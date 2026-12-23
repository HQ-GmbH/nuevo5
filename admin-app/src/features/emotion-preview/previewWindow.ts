// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Window of a preview. The theme of the shop needs cookies and requests to its own address, which a frame isolated from
// the backend does not have; an open frame would let the scripts of the shop into the backend. So the preview gets a
// window of its own, without a connection to this one (docs/backend/emotion-preview.md).

const HEIGHT = 900;

/** Features for window.open(): the inner width is what the breakpoints of the theme look at. */
export function windowFeatures(width: number, screenHeight: number): string {
  return `popup,noopener,noreferrer,width=${width},height=${Math.max(400, Math.min(HEIGHT, screenHeight - 100))}`;
}

/** With a key pressed the browser decides, e.g. a new tab, as with every link. */
export function openPreview(event: MouseEvent, url: string, width: number): void {
  if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
    return;
  }
  event.preventDefault();
  window.open(url, '_blank', windowFeatures(width, window.screen.availHeight));
}
