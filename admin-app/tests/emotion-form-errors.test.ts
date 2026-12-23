// @vitest-environment client-templates
// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// A form of an element that fails: the page and the input stay, the general form takes over.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, defineComponent, h, onErrorCaptured, ref, watch } from 'vue';
import type { AdminApiClient } from '../src/api/client';
import type { Emotion, EmotionComponent } from '../src/api/types/emotions';
import ElementForm from '../src/features/emotion-designer/ElementForm.vue';
import { dataOf } from '../src/features/emotion-designer/document';
import { emotionRegistry } from '../src/features/emotion-designer/registry';
import { type Designer, useDesigner } from '../src/features/emotion-designer/useDesigner';
import { i18n, loadModuleMessages } from '../src/i18n';
import { pageFailure, reportPageFailure, stopsPage } from '../src/pageFailure';
import { useSessionStore } from '../src/stores/session';
import detail from './fixtures/shared/emotion.json';
import core from './fixtures/shared/emotion-components.json';
import { createApp, page, TreeNode } from './support/nodeTree';

const iframe = (core as unknown as EmotionComponent[]).find(({ xType }) => xType === 'emotion-components-iframe')!;
const FIELD = iframe.fields[0]!.id;
const settle = (): Promise<void> => new Promise((resolve) => { setTimeout(resolve, 20); });

interface Form { modelValue: { iframe_url: string } }
/** Form of a plugin with one text and one button; $broken decides what goes wrong as long as it is set */
const broken = ref<'setup' | 'render' | 'click' | 'late click' | 'watcher' | 'load' | null>(null);
const pluginForm = defineComponent({
  props: ['modelValue', 'fields', 'errors', 'elementId', 'readonly', 'media'],
  emits: ['update:modelValue'],
  setup(props, { emit }) {
    const fail = (): never => { throw new Error('secret of the plugin'); };
    if (broken.value === 'setup') {
      fail();
    }
    watch(() => (props as unknown as Form).modelValue, () => { if (broken.value === 'watcher') { fail(); } });
    const click = (): void | Promise<never> => (broken.value === 'click' ? fail() : broken.value === 'late click' ? Promise.reject(new Error('later')) : undefined);
    return () => h('plugin-form', { send: (value: never) => emit('update:modelValue', value) }, [
      h('input', { value: broken.value === 'render' ? fail() : (props as unknown as Form).modelValue.iframe_url, type: (value: string) => emit('update:modelValue', { iframe_url: value }) }),
      h('button', { onClick: click }, 'Choose'),
    ]);
  },
}) as Component;

const load = vi.fn(() => (broken.value === 'load' ? Promise.reject(new Error('404')) : Promise.resolve({ default: pluginForm })));
emotionRegistry.addType({ xType: 'example-element', form: load });
emotionRegistry.addType({ xType: 'example-plain' });

/** The general form cannot be drawn */
const generalBroken = ref(false);
const stubs: Record<string, Component> = {
  'v-btn': defineComponent({ emits: ['click'], setup: (_props, { emit, slots }) => () => h('button', { onClick: () => emit('click') }, slots.default?.()) }),
  'v-text-field': defineComponent({ inheritAttrs: false, setup: (_props, { attrs }) => () => {
    if (generalBroken.value && attrs['maxlength'] !== '255') {
      throw new Error('general');
    }
    return h('text-field', attrs);
  } }),
};

interface Page { designer: Designer; root: TreeNode; select: (key: string) => Promise<void>; url: (key?: string) => unknown; type: (value: string) => Promise<void>; button: (text: string) => TreeNode; general: () => TreeNode[]; own: () => TreeNode[]; close: () => void }

/** The form in a page that behaves as ShellLayout.vue does. */
async function open(xType = 'example-element'): Promise<Page> {
  const kind = { ...structuredClone(iframe), id: 900, xType, plugin: { name: 'Example', active: true, label: 'Beispiel-Plugin' } } as unknown as EmotionComponent;
  const emotion = structuredClone(detail) as unknown as Emotion;
  const [first] = emotion.elements;
  emotion.elements = [5, 6].map((id) => ({ ...first!, id, componentId: 900, xType, values: [{ fieldId: FIELD, name: 'iframe_url', value: '/stored' }] })) as unknown as Emotion['elements'];
  const get = vi.fn((path: string) => Promise.resolve(path === '/emotions/components' ? { data: [kind] } : path === '/shops' ? { data: [] } : structuredClone(emotion)));
  useSessionStore().use({ get } as unknown as AdminApiClient);
  let designer!: Designer;
  const key = ref('e5');
  const app = createApp(defineComponent({
    setup() {
      designer = useDesigner({ id: () => 12, ask: () => Promise.resolve('cancel'), label: (name) => name, announce: () => undefined });
      onErrorCaptured((_error, _instance, info) => {
        if (stopsPage(info)) {
          reportPageFailure('/emotions/12/designer');
          return false;
        }
        return true;
      });
      return () => (pageFailure.value !== null ? h('error-page') : designer.emotion.value === null ? null : h(ElementForm, { designer, elementKey: key.value, label: 'x', readonly: false, classicTo: null }));
    },
  }));
  app.config.warnHandler = () => undefined;
  app.config.errorHandler = () => undefined;
  Object.entries(stubs).forEach(([name, stub]) => app.component(name, stub));
  const root = new TreeNode('root');
  app.use(i18n).mount(root);
  await designer.load();
  await settle();
  const inputs = (): TreeNode[] => root.all('plugin-form').flatMap((form) => form.all('input'));

  return {
    designer,
    root,
    select: async (name) => { key.value = name; await settle(); },
    url: (name = 'e5') => dataOf(designer.state.value, name).values[FIELD],
    type: async (value) => { (inputs()[0]!.props.type as (value: string) => void)(value); await settle(); },
    button: (text) => root.all('button').find((node) => node.text.includes(text))!,
    general: () => root.all('text-field').filter((node) => node.props.label !== 'CSS-Klasse'),
    own: () => root.all('plugin-form'),
    close: () => app.unmount(),
  };
}

let opened: Page | null = null;
const start = async (xType?: string): Promise<Page> => (opened = await open(xType));

beforeEach(async () => {
  setActivePinia(createPinia());
  vi.stubGlobal('document', page);
  vi.spyOn(console, 'error').mockImplementation(() => undefined);
  i18n.global.locale.value = 'de';
  await loadModuleMessages('emotion-designer');
  pageFailure.value = null;
  broken.value = null;
  generalBroken.value = false;
  load.mockClear();
});
afterEach(() => {
  opened?.close();
  opened = null;
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

const alert = (form: Page): string => form.root.all('v-alert').map((node) => node.text).join('');

describe('form of an element that fails', () => {
  it.each(['setup', 'load'] as const)('keeps the page and the input if "%s" fails', async (what) => {
    const form = await start();
    await form.type('/typed');
    broken.value = what;
    // the form of another element of this kind cannot be opened
    await form.select('e6');
    expect(pageFailure.value).toBeNull();
    expect([form.url(), form.designer.dirty.value]).toEqual(['/typed', true]);
    expect([form.own().length, form.general().length]).toEqual([0, 1]);
    expect(alert(form)).toContain('„Beispiel-Plugin“ konnte diesen Bereich nicht anzeigen. Du siehst das allgemeine Formular. Deine Eingaben bleiben erhalten.');
  });

  it('keeps the page and what was typed if drawing fails, and tries again', async () => {
    const form = await start();
    await form.type('/typed');
    broken.value = 'render';
    await settle();
    expect(pageFailure.value).toBeNull();
    expect([form.url(), form.own().length, form.general().length]).toEqual(['/typed', 0, 1]);
    expect(form.general()[0]?.props['model-value'] ?? form.general()[0]?.props.modelValue).toBe('/typed');

    // still broken: the general form comes back
    form.button('Erneut versuchen').click();
    await settle();
    expect([form.own().length, form.general().length]).toEqual([0, 1]);
    broken.value = null;
    form.button('Erneut versuchen').click();
    await settle();
    expect([form.own().length, form.general().length, alert(form)]).toEqual([1, 0, '']);
    expect(form.own()[0]?.all('input')[0]?.props.value).toBe('/typed');
    await form.type('/again');
    expect(form.url()).toBe('/again');
  });

  it.each(['click', 'late click', 'watcher'] as const)('leaves the form open after an error of a %s', async (what) => {
    const form = await start();
    await form.type('/typed');
    broken.value = what;
    form.button('Choose').click();
    await form.type('/more');
    expect(pageFailure.value).toBeNull();
    expect([form.url(), form.own().length, form.general().length]).toEqual(['/more', 1, 0]);
    expect(alert(form)).toContain('ein Fehler aufgetreten. Deine Eingaben bleiben erhalten.');
    broken.value = null;
    form.button('Bereich neu laden').click();
    await settle();
    expect([form.url(), form.own().length, alert(form)]).toEqual(['/more', 1, '']);
  });

  it('forgets the error with the next element', async () => {
    broken.value = 'load';
    const form = await start();
    expect(form.general()).toHaveLength(1);
    broken.value = null;
    await form.select('e6');
    expect([form.own().length, alert(form)]).toEqual([1, '']);
  });

  it.each([null, 7, { iframe_url: { a: 1 } }, { iframe_url: Symbol('x') }, { iframe_url: () => 1 }])('survives a wrong value of a form (%#)', async (value) => {
    const form = await start();
    (form.own()[0]!.props.send as (value: unknown) => void)(value);
    await settle();
    expect(pageFailure.value).toBeNull();
    expect(form.root.all('plugin-form').length + form.general().length).toBe(1);
  });

  it('guards the general form as well', async () => {
    generalBroken.value = true;
    const form = await start('example-plain');
    expect(pageFailure.value).toBeNull();
    expect([form.general().length, alert(form)]).toEqual([0, expect.stringContaining('nicht anzeigen. Deine Eingaben bleiben erhalten.')]);
    generalBroken.value = false;
    form.button('Erneut versuchen').click();
    await settle();
    expect([form.general().length, alert(form)]).toEqual([1, '']);
  });
});
