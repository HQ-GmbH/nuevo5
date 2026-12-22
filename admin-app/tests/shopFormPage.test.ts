// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Page of a form: fields are saved at once, the rest later; neither may lose the other. No browser and no template, see
// taxesCustomerGroupsPages.test.ts; the test uses the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import type { AdminApiClient } from '../src/api/client';
import type { ShopForm, ShopFormPreview } from '../src/api/types/forms';
import type { FormEdit } from '../src/features/forms/forms';
import module from '../src/features/forms/module';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element,
  createText: element,
  createComment: element,
  setText: () => undefined,
  setElementText: () => undefined,
  insert: () => undefined,
  remove: () => undefined,
  parentNode: element,
  nextSibling: () => null,
  patchProp: () => undefined,
});

interface PageState {
  data: ShopForm | null;
  edit: FormEdit;
  dirty: boolean;
  problems: ShopForm['mailProblems'];
  fieldsChanged: (answer: ShopForm, names: Record<string, string>) => void;
  rendered: (preview: ShopFormPreview) => void;
  submit: () => Promise<void>;
}

const FORM: ShopForm = {
  id: 5, name: 'Kontakt', active: true, email: 'a@example.org', emailSubject: 'Von {sVars.email}', emailTemplate: '{sVars.email}', text: '', text2: '', metaTitle: '', metaKeywords: '', metaDescription: '',
  shopIds: [], attributes: {}, fields: [{ id: 1, name: 'email', label: 'E-Mail', type: 'email', class: 'normal', value: '', note: '', errorMessage: '', required: true, position: 1, changed: 'a' }],
  mailProblems: [], addresses: [], changed: 'one',
};

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('forms');
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
});
afterEach(() => vi.unstubAllGlobals());

async function open(): Promise<{ state: () => PageState; put: ReturnType<typeof vi.fn>; close: () => void }> {
  const get = vi.fn((path: string) => Promise.resolve(path.startsWith('/forms/') ? FORM : { data: [] }));
  const put = vi.fn().mockResolvedValue({ ...FORM, changed: 'saved' });
  useSessionStore().use({ get, put, post: vi.fn(() => new Promise(() => undefined)) } as unknown as AdminApiClient);
  const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
  await router.push('/forms/5');
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.config.errorHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());
  const state = (): PageState => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: PageState }).setupState;
  await vi.waitFor(() => expect(state().data?.id).toBe(5));

  return { state, put, close: () => app.unmount() };
}

describe('page of a form', () => {
  it('keeps the unsaved mail when a field gets another name', async () => {
    const { state, put, close } = await open();
    state().edit.emailTemplate = 'Neu {sVars.email}';
    state().fieldsChanged({ ...FORM, emailSubject: 'Von {sVars.mail}', emailTemplate: '{sVars.mail}', changed: 'two' }, { email: 'mail' });
    expect(state().edit).toMatchObject({ emailSubject: 'Von {sVars.mail}', emailTemplate: 'Neu {sVars.mail}' });
    await state().submit();
    expect(put).toHaveBeenCalledWith('/forms/5', { emailTemplate: 'Neu {sVars.mail}', changed: 'two' });
    expect(state().dirty).toBe(false);
    close();
  });

  it('does not overwrite what someone else saved meanwhile', async () => {
    const { state, put, close } = await open();
    state().edit.name = 'Kontakt 2';
    state().fieldsChanged({ ...FORM, name: 'Anders', fields: [], changed: 'two' }, {});
    expect(state().data?.fields).toEqual([]);
    await state().submit();
    // the old "changed": the API answers with the conflict
    expect(put).toHaveBeenCalledWith('/forms/5', { name: 'Kontakt 2', changed: 'one' });
    close();
  });

  it('notices a foreign change also when a field gets another name', async () => {
    const { state, put, close } = await open();
    state().edit.name = 'Kontakt 2';
    state().edit.emailTemplate = 'Neu {sVars.email}';
    state().fieldsChanged({ ...FORM, name: 'Anders', emailSubject: 'Von {sVars.mail}', emailTemplate: '{sVars.mail}', changed: 'two' }, { email: 'mail' });
    await state().submit();
    // the own rename is taken over, the foreign name leads to the conflict
    expect(put).toHaveBeenCalledWith('/forms/5', { name: 'Kontakt 2', emailTemplate: 'Neu {sVars.mail}', changed: 'one' });
    close();
  });

  it('shows no problems of a translated mail', async () => {
    const { state, close } = await open();
    const problem = { field: 'emailTemplate', code: 'smarty', line: 1, text: '{if}', suggestion: null } as const;
    const preview = { translated: ['emailTemplate'], mail: { problems: [problem] } } as unknown as ShopFormPreview;
    state().rendered(preview);
    expect(state().problems).toEqual([]);
    state().rendered({ ...preview, translated: ['name'] });
    expect(state().problems).toEqual([problem]);
    close();
  });
});
