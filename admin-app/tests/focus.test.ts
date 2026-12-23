// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { afterEach, describe, expect, it, vi } from 'vitest';
import { effectScope, nextTick, ref } from 'vue';
import { focusAfterRemoval, focusFirstError, focusIfDisabled, focusIfLost, returnFocus, useRemovalFocus } from '../src/focus';

const element = (overlay = false) => ({ isConnected: true, focus: vi.fn(), closest: () => (overlay ? {} : null) });

describe('returnFocus', () => {
  afterEach(() => vi.unstubAllGlobals());

  async function close(active: (page: { body: object; dialog: object }) => object, connected = true) {
    const [button, body, dialog] = [element(), element(), element(true)];
    const page = { body, activeElement: button as object };
    vi.stubGlobal('document', page);
    const open = ref(false);
    const scope = effectScope();
    scope.run(() => returnFocus(open));
    open.value = true;
    page.activeElement = active({ body, dialog });
    button.isConnected = connected;
    open.value = false;
    await nextTick();
    scope.stop();
    return button.focus;
  }

  it('goes back to the button that opened the dialog', async () => {
    expect(await close(({ dialog }) => dialog)).toHaveBeenCalledTimes(1);
    expect(await close(({ body }) => body)).toHaveBeenCalledTimes(1);
  });

  it('keeps a place the page has focused, and ignores a button that is gone', async () => {
    expect(await close(() => element())).not.toHaveBeenCalled();
    expect(await close(({ dialog }) => dialog, false)).not.toHaveBeenCalled();
  });
});

describe('returnFocus from a menu', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('goes to the button of the menu, whose entries are gone', async () => {
    const button = { ...element(), getAttribute: () => 'menu-1' };
    const entry = { ...element(), closest: () => ({ id: 'menu-1' }) };
    const page = { body: element(), activeElement: entry as object, querySelectorAll: () => [button] };
    vi.stubGlobal('document', page);
    const open = ref(false);
    const scope = effectScope();
    scope.run(() => returnFocus(open));
    open.value = true;
    page.activeElement = page.body;
    // Vuetify keeps the content of a closed menu for a while
    open.value = false;
    await nextTick();
    scope.stop();
    expect([button.focus.mock.calls.length, entry.focus.mock.calls.length]).toEqual([1, 0]);
  });
});

describe('focus after an action', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('goes to a message only if the button is gone', async () => {
    const [body, field, message] = [element(), element(), element()];
    const page = { body, activeElement: field as object };
    vi.stubGlobal('document', page);
    await focusIfLost(() => message as unknown as HTMLElement);
    expect(message.focus).not.toHaveBeenCalled();
    page.activeElement = body;
    await focusIfLost(() => message as unknown as HTMLElement);
    expect(message.focus).toHaveBeenCalledTimes(1);
  });

  it('leaves a button that is disabled now, but no other place', async () => {
    const [body, field, button, message] = [element(), { ...element(), matches: () => false }, { ...element(), matches: () => true }, element()];
    const page = { body, activeElement: field as object };
    vi.stubGlobal('document', page);
    vi.stubGlobal('requestAnimationFrame', (callback: () => void) => { callback(); });
    const calls = [];
    for (const active of [field, button, body]) {
      page.activeElement = active;
      await focusIfDisabled(() => message as unknown as HTMLElement);
      calls.push(message.focus.mock.calls.length);
    }
    expect(calls).toEqual([0, 1, 2]);
  });

  it('goes to the first field with an error', async () => {
    const field = element();
    const root = (found: object | null) => () => ({ querySelector: () => found }) as unknown as HTMLElement;
    expect([await focusFirstError(root(field)), await focusFirstError(root(null)), await focusFirstError(() => null)]).toEqual([true, false, false]);
    expect(field.focus).toHaveBeenCalledTimes(1);
  });
});

describe('focusAfterRemoval', () => {
  it('takes the next entry, at the end the one before, else the input', async () => {
    const [first, second, input] = [element(), element(), element()];
    const root = (...buttons: object[]) => () => ({ querySelectorAll: () => buttons, querySelector: () => input }) as unknown as HTMLElement;
    await focusAfterRemoval(root(first, second), 1);
    expect(second.focus).toHaveBeenCalledTimes(1);
    await focusAfterRemoval(root(first), 1);
    expect(first.focus).toHaveBeenCalledTimes(1);
    await focusAfterRemoval(root(), 0);
    expect(input.focus).toHaveBeenCalledTimes(1);
  });
});

describe('useRemovalFocus', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('takes the entry that follows the deleted one, unless something else has the focus', async () => {
    let buttons = [element(), element(), element()];
    const [, second, third] = buttons;
    const page = { body: element(), activeElement: null as object | null };
    vi.stubGlobal('document', page);
    const { remember, restore } = useRemovalFocus(() => ({ querySelectorAll: () => buttons, querySelector: () => null }) as unknown as HTMLElement);
    remember({ currentTarget: second } as unknown as Event);
    buttons = buttons.filter((button) => button !== second);
    page.activeElement = element();
    await restore();
    expect(third?.focus).not.toHaveBeenCalled();
    page.activeElement = page.body;
    await restore();
    expect(third?.focus).toHaveBeenCalledTimes(1);
  });
});
