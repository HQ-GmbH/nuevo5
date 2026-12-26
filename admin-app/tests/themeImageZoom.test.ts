// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// When the magnifier of the shop theme shows and hides. The script runs here without a page, see themeRangeSlider.test.ts.
import { describe, expect, it } from 'vitest';

const source = Object.values(import.meta.glob<string>('../../themes/Frontend/Responsive/frontend/_public/src/js/jquery.image-zoom.js', { query: '?raw', import: 'default', eager: true }))[0];

interface Zoom {
  onMouseMove: (event: { pageX: number; pageY: number }) => void;
  onMouseOut: (event: { relatedTarget: unknown }) => void;
}

/** The image covers 0 to 400 in both directions, the original is five times as large. */
function setup(): { zoom: Zoom; visible: () => boolean; lens: () => unknown; load: (index?: number) => void; inside: object } {
  let plugin: Record<string, unknown> = {};
  const jQuery = Object.assign(() => undefined, { plugin: (_name: string, definition: Record<string, unknown>) => { plugin = definition; }, publish: () => undefined });
  const images: { width: number; height: number; onload: () => void }[] = [];
  class Picture {
    width = 2000;
    height = 2000;
    onload = (): void => undefined;
    constructor() { images.push(this); }
  }
  // eslint-disable-next-line @typescript-eslint/no-implied-eval
  new Function('jQuery', 'Image', source ?? '')(jQuery, Picture);
  let shown = false;
  let position: unknown = null;
  const inside = {};
  const zoom = {
    ...plugin,
    opts: { showTitle: false },
    flyoutWidth: 500,
    flyoutHeight: 500,
    $activeImage: { innerWidth: () => 400 },
    $container: { offset: () => ({ left: 0, top: 0 }), has: (target: unknown) => (target === inside ? [target] : []) },
    $lens: { css: () => undefined, outerWidth: () => 100, outerHeight: () => 100 },
    $flyout: { css: () => undefined },
    setActiveImage(this: Record<string, unknown>) { Object.assign(this, { $activeImageElement: { attr: () => 'image.jpg' }, imageWidth: 400, imageHeight: 400, imageOffset: { left: 0, top: 0 } }); },
    setLensPosition: (x: number, y: number) => { position = [x, y]; },
    showLens: () => { shown = true; },
    hideLens: () => { shown = false; },
    showZoom: () => undefined,
    hideZoom: () => undefined,
  } as unknown as Zoom;

  return { zoom, visible: () => shown, lens: () => position, load: (index = images.length - 1) => images[index]?.onload(), inside };
}

// The theme is missing where only the backend is checked
describe.skipIf(source === undefined)('magnifier of the shop theme', () => {
  it('shows for a mouse that rests before the image has been loaded', () => {
    const { zoom, visible, lens, load } = setup();
    zoom.onMouseMove({ pageX: 100, pageY: 100 });
    zoom.onMouseMove({ pageX: 200, pageY: 200 });
    expect(visible()).toBe(false);
    load();
    expect(visible()).toBe(true);
    expect(lens()).toEqual([150, 150]);
  });

  it('stays when the lens appears below the mouse and ends outside', () => {
    const { zoom, visible, load, inside } = setup();
    zoom.onMouseMove({ pageX: 100, pageY: 100 });
    load();
    zoom.onMouseOut({ relatedTarget: inside });
    expect(visible()).toBe(true);
    zoom.onMouseOut({ relatedTarget: {} });
    expect(visible()).toBe(false);
  });

  it('does not show after the mouse has left', () => {
    const { zoom, visible, load } = setup();
    zoom.onMouseMove({ pageX: 100, pageY: 100 });
    zoom.onMouseOut({ relatedTarget: null });
    load();
    expect(visible()).toBe(false);
  });
});
