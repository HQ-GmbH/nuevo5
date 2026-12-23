// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// What the element modules share: one registration, known files, stored names, a layout that waits for dialogs
import { afterEach, describe, expect, it, vi } from 'vitest';
import { effectScope, nextTick, ref } from 'vue';
import type { EmotionComponent } from '../src/api/types/emotions';
import { emotionRegistry } from '../src/features/emotion-designer/registry';
import { initialMedia } from '../src/features/emotion-designer/media';
import { useSteady } from '../src/features/emotion-designer/useSteady';
import { manufacturerNamesById } from '../src/features/emotion-elements-catalog/catalogForm';
import core from './fixtures/shared/emotion-components.json';

const CORE = core as unknown as EmotionComponent[];

describe('core elements', () => {
  it('are registered once, each with a form', async () => {
    const add = vi.spyOn(emotionRegistry, 'addCoreType');
    await import('../src/features/emotion-designer/coreElements');
    expect(add.mock.calls.map(([{ xType }]) => xType).sort()).toEqual(CORE.map(({ xType }) => xType).sort());
    expect(add.mock.results.every(({ value }) => value === true)).toBe(true);
    expect(add.mock.calls.every(([{ form }]) => typeof form === 'function')).toBe(true);
  });
});

describe('known files', () => {
  const file = { id: 5, name: 'a', url: '/a.jpg', path: 'media/image/a.jpg', thumbnail: null, width: 10, height: 20 };

  it('are those of media fields, also of several', () => {
    const fields = [{ name: 'file', type: 'media' }, { name: 'video', type: 'media', media: { accept: 'video' } }, { name: 'text', type: 'text' }] as never;
    const known = initialMedia(fields, { file: ['media/image/a.jpg', 'media/image/gone.jpg'], video: 'media/image/a.jpg', text: 'media/image/a.jpg' } as never, { 'media/image/a.jpg': file } as never);
    expect(Object.keys(known)).toEqual(['file', 'video']);
    expect(known.file).toMatchObject([{ mediaId: 5, type: 'IMAGE', file: 'media/image/a.jpg' }]);
    expect(known.video).toMatchObject([{ mediaId: 5, type: 'VIDEO' }]);
    expect(initialMedia(fields, {}, {})).toEqual({ file: [], video: [] });
  });
});

describe('names of deleted manufacturers', () => {
  it('come from the stored rows', () => {
    expect(manufacturerNamesById([{ supplierId: 4, name: 'Beispiel' }, { supplierId: 5, name: ' ' }, { name: 'x' }] as never)).toEqual({ 4: 'Beispiel' });
    expect(manufacturerNamesById(undefined)).toEqual({});
  });
});

describe('useSteady', () => {
  afterEach(() => vi.useRealTimers());

  it('waits until no dialog is open', async () => {
    vi.useFakeTimers();
    const width = ref(1300);
    let busy = true;
    const scope = effectScope();
    const wide = scope.run(() => useSteady(() => width.value >= 1200, () => busy))!;
    width.value = 800;
    await nextTick();
    vi.advanceTimersByTime(1000);
    expect(wide.value).toBe(true);
    busy = false;
    vi.advanceTimersByTime(300);
    expect(wide.value).toBe(false);
    // Turned there and back while a dialog is open: nothing happens
    busy = true;
    width.value = 1300;
    await nextTick();
    width.value = 800;
    await nextTick();
    expect(vi.getTimerCount()).toBe(0);
    width.value = 1300;
    await nextTick();
    scope.stop();
    expect(vi.getTimerCount()).toBe(0);
  });
});
