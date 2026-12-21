// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { afterEach, describe, expect, it, vi } from 'vitest';
import { effectScope, nextTick, ref } from 'vue';
import { focusAfterRemoval, returnFocus } from '../src/focus';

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
