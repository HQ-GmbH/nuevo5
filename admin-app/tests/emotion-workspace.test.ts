// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Large view of the designer and the frame around it: what is shown when, and what is remembered.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope, nextTick, ref } from 'vue';
import { DOUBLE_CLICK_MS, useWorkspace } from '../src/features/emotion-designer/useWorkspace';
import { useWholeWindow, wholeWindow } from '../src/wholeWindow';

let stored: Map<string, string>;
beforeEach(() => {
  vi.useFakeTimers();
  stored = new Map();
  vi.stubGlobal('localStorage', { getItem: (key: string) => stored.get(key) ?? null, setItem: (key: string, value: string) => { stored.set(key, value); } });
});
afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

function open(start = 1400) {
  const width = ref(start);
  const selected = ref<string | null>(null);
  const formOpen = ref(false);
  const mouse = { holds: false };
  const scope = effectScope();
  const workspace = scope.run(() => useWorkspace({ width: () => width.value, selected: () => selected.value, formOpen, dragging: () => mouse.holds }))!;

  return { width, selected, formOpen, mouse, workspace };
}

describe('large view of the designer', () => {
  it('is the default, needs a window with a menu and remembers the choice', () => {
    const { width, workspace } = open();
    expect([workspace.large.value, workspace.showLibrary.value]).toEqual([true, true]);
    width.value = 700;
    expect([workspace.possible.value, workspace.large.value]).toEqual([false, false]);
    width.value = 1400;
    workspace.toggleLarge();
    workspace.toggleLibrary();
    // the normal view always has its columns
    expect([workspace.large.value, workspace.showLibrary.value, workspace.showProperties.value]).toEqual([false, true, true]);
    const next = open().workspace;
    expect(next.large.value).toBe(false);
    next.toggleLarge();
    expect([next.large.value, next.showLibrary.value]).toEqual([true, false]);
  });

  it('shows the properties of a chosen element after the time of a double click', () => {
    const { selected, workspace } = open();
    vi.advanceTimersByTime(DOUBLE_CLICK_MS);
    expect(workspace.showProperties.value).toBe(false);
    selected.value = '1';
    expect(workspace.showProperties.value).toBe(false);
    vi.advanceTimersByTime(DOUBLE_CLICK_MS);
    expect(workspace.showProperties.value).toBe(true);
    // stays for the next element
    selected.value = '2';
    expect(workspace.showProperties.value).toBe(true);
    selected.value = null;
    expect(workspace.showProperties.value).toBe(false);
  });

  it('opens folded properties once when the form is asked for', () => {
    const { selected, formOpen, workspace } = open();
    workspace.toggleProperties();
    selected.value = '1';
    vi.advanceTimersByTime(DOUBLE_CLICK_MS);
    expect([workspace.showProperties.value, workspace.propertiesOn.value]).toEqual([false, false]);
    formOpen.value = true;
    expect([workspace.showProperties.value, workspace.propertiesOn.value]).toEqual([true, true]);
    workspace.toggleProperties();
    expect([workspace.showProperties.value, formOpen.value]).toEqual([false, false]);
    workspace.toggleProperties();
    expect(workspace.showProperties.value).toBe(true);
  });

  it('does not come while the mouse holds an element', () => {
    const { selected, mouse, workspace } = open();
    selected.value = '1';
    mouse.holds = true;
    vi.advanceTimersByTime(3 * DOUBLE_CLICK_MS);
    expect(workspace.showProperties.value).toBe(false);
    mouse.holds = false;
    vi.advanceTimersByTime(DOUBLE_CLICK_MS);
    expect(workspace.showProperties.value).toBe(true);
  });

  it('does not open the form as a dialog when the menu comes back', () => {
    const { formOpen, workspace } = open();
    formOpen.value = true;
    workspace.toggleLarge();
    expect(formOpen.value).toBe(false);
  });

  it('works without storage', () => {
    vi.stubGlobal('localStorage', { getItem: () => { throw new Error('denied'); }, setItem: () => { throw new Error('denied'); } });
    const { workspace } = open();
    workspace.toggleLarge();
    expect(workspace.large.value).toBe(false);
  });
});

describe('whole window', () => {
  it('ends with the page, but not with the one before it', async () => {
    const wanted = ref(true);
    const first = effectScope();
    first.run(() => useWholeWindow(() => wanted.value));
    expect(wholeWindow.value).not.toBeNull();
    wanted.value = false;
    expect(wholeWindow.value).toBeNull();
    wanted.value = true;

    const second = effectScope();
    second.run(() => useWholeWindow(() => true));
    first.stop();
    await nextTick();
    expect(wholeWindow.value).not.toBeNull();
    second.stop();
    expect(wholeWindow.value).toBeNull();
  });
});
