// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import type { AdminApiClient } from '../src/api/client';
import type { EmotionPreview } from '../src/api/types/emotions';
import texts from '../src/features/emotion-preview/i18n';
import PreviewButton from '../src/features/emotion-preview/PreviewButton.vue';
import { openPreview, windowFeatures } from '../src/features/emotion-preview/previewWindow';
import { i18n } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined, insert: () => undefined, remove: () => undefined,
  parentNode: element, nextSibling: () => null, patchProp: () => undefined,
});

const click = (more: Partial<MouseEvent> = {}): MouseEvent => ({ ctrlKey: false, metaKey: false, shiftKey: false, altKey: false, preventDefault: vi.fn(), ...more }) as unknown as MouseEvent;

afterEach(() => vi.unstubAllGlobals());

describe('window of the preview', () => {
  it('has the width of the device and no connection to the backend', () => {
    expect(windowFeatures(340, 1080)).toBe('popup,noopener,noreferrer,width=340,height=900');
    expect(windowFeatures(1260, 700)).toContain('height=600');
    expect(windowFeatures(1260, 0)).toContain('height=400');
  });

  it('leaves clicks with a key to the browser', () => {
    const open = vi.fn();
    vi.stubGlobal('window', { open, screen: { availHeight: 1000 } });
    const modified = click({ metaKey: true });
    openPreview(modified, 'https://shop.example/x', 480);
    expect([modified.preventDefault, open].map((mock) => vi.mocked(mock).mock.calls.length)).toEqual([0, 0]);
    const plain = click();
    openPreview(plain, 'https://shop.example/x', 480);
    expect(plain.preventDefault).toHaveBeenCalledOnce();
    expect(open).toHaveBeenCalledWith('https://shop.example/x', '_blank', 'popup,noopener,noreferrer,width=480,height=900');
  });

  it('has the same texts in both languages', () => {
    expect(Object.keys(texts.en.emotionPreview)).toEqual(Object.keys(texts.de.emotionPreview));
  });
});

describe('leaving the designer', () => {
  it.each([true, false])('ends the preview, also one that is still being created (%s)', async (early) => {
    setActivePinia(createPinia());
    const remove = vi.fn().mockResolvedValue(undefined);
    useSessionStore().use({ delete: remove, get: vi.fn().mockResolvedValue({ data: [] }) } as unknown as AdminApiClient);
    let finish: (preview: EmotionPreview) => void = () => undefined;
    const create = (): Promise<EmotionPreview> => new Promise((resolve) => { finish = resolve; });
    let button: unknown = null;
    const app = createApp({ render: () => h(PreviewButton, { id: 12, name: 'x', changed: false, devices: [0], streams: false, create, ref: (instance: unknown) => { button = instance ?? button; } }) });
    app.config.warnHandler = () => undefined;
    app.config.errorHandler = () => undefined;
    app.provide(ssrContextKey, {});
    app.use(i18n).mount(element());
    const { show } = (button as { $: { setupState: { show: () => Promise<void> } } }).$.setupState;
    const shown = show();
    if (early) {
      app.unmount();
      expect(remove).not.toHaveBeenCalled();
    }
    expect((button as { $: { setupState: { hiddenOn: (alias: string) => boolean } } }).$.setupState.hiddenOn('xl')).toBe(false);
    expect((button as { $: { setupState: { hiddenOn: (alias: string) => boolean } } }).$.setupState.hiddenOn('xs')).toBe(true);
    finish({ previewId: 40, expiresAt: '2026-12-23T10:00:00+01:00', shops: [], devices: [] });
    await shown;
    if (!early) {
      app.unmount();
    }
    expect(remove.mock.calls).toEqual([['/emotions/12/preview']]);
  });
});
