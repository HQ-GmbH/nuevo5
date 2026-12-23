// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Dialogs with a form: closing asks only if something was entered; a corrected field loses its error.
import { createRenderer, nextTick, ref } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { FieldError } from '../src/api/client';
import type { ConfirmQuestion } from '../src/composables/confirm';
import { type DialogClose, useDialogClose } from '../src/composables/useDialogClose';
import { useErrorReset } from '../src/composables/useErrorReset';
import type { SaveMessage } from '../src/composables/useSave';
import { i18n } from '../src/i18n';

const questions: ConfirmQuestion[] = [];
let confirmed = false;
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => (question: ConfirmQuestion) => {
  questions.push(question);
  return Promise.resolve(confirmed);
} }));

const element = (): object => ({});
const { createApp } = createRenderer<object, object>({
  createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined, insert: () => undefined, remove: () => undefined,
  parentNode: element, nextSibling: () => null, patchProp: () => undefined,
});

let unmount: () => void = () => undefined;
function setup<T>(run: () => T): T {
  let result!: T;
  const app = createApp({ setup: () => {
    result = run();
    return () => null;
  } });
  app.use(i18n).mount(element());
  unmount = () => app.unmount();

  return result;
}

beforeEach(() => {
  questions.length = 0;
  confirmed = false;
});
afterEach(() => unmount());

describe('closing a dialog', () => {
  const open = ref(false);
  const name = ref('');
  const busy = ref(false);
  async function dialog(filled = false): Promise<DialogClose> {
    open.value = false;
    name.value = '';
    busy.value = false;
    const state = setup(() => useDialogClose(open, () => [name.value], () => busy.value, () => filled));
    open.value = true;
    await nextTick();

    return state;
  }

  it('asks only if something was entered, and stays by default', async () => {
    const { changed, close } = await dialog();
    expect(changed.value).toBe(false);
    name.value = 'Winter';
    expect(changed.value).toBe(true);
    await close();
    expect([open.value, questions[0]?.cancelLabel, questions[0]?.suggestCancel]).toEqual([true, i18n.global.t('unsaved.stay'), true]);
    confirmed = true;
    await close();
    expect(open.value).toBe(false);
    open.value = true;
    name.value = '';
    await nextTick();
    await close();
    expect([open.value, questions.length]).toEqual([false, 2]);
  });

  it('waits for what is running', async () => {
    const { close } = await dialog();
    busy.value = true;
    await close();
    expect([open.value, questions.length]).toEqual([true, 0]);
  });

  it('counts what was filled in elsewhere, until it is kept', async () => {
    const { changed, keep, close } = await dialog(true);
    expect(changed.value).toBe(true);
    keep();
    await close();
    expect([changed.value, open.value, questions.length]).toEqual([false, false, 0]);
  });

  it('leaves Escape to an open list', async () => {
    const { onEscape } = await dialog();
    const press = (inList: boolean): void => onEscape({ target: { closest: () => (inList ? {} : null) } } as unknown as KeyboardEvent);
    press(true);
    await nextTick();
    expect(open.value).toBe(true);
    press(false);
    await vi.waitFor(() => expect(open.value).toBe(false));
  });
});

describe('errors of a form', () => {
  it('go with the correction, the message with the last one', async () => {
    const name = ref('');
    const ids = ref<number[]>([]);
    const errors = ref<FieldError[]>([{ field: 'settings.name', code: 'required' }, { field: 'settings.ids.0', code: 'not_found' }]);
    const message = ref<SaveMessage | null>({ type: 'error', text: 'x' });
    setup(() => useErrorReset({ name: () => name.value, ids: () => ids.value }, { errors, message }, 'settings'));
    name.value = 'Winter';
    await nextTick();
    expect([errors.value.map(({ field }) => field), message.value?.type]).toEqual([['settings.ids.0'], 'error']);
    ids.value = [1];
    await nextTick();
    expect([errors.value, message.value]).toEqual([[], null]);
    message.value = { type: 'error', text: 'offline' };
    name.value = 'Herbst';
    await nextTick();
    expect(message.value?.text).toBe('offline');
  });
});
