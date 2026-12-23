// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Forms of the text and media elements and translations of elements: rules and rendered forms, without a browser.
import { createPinia, setActivePinia } from 'pinia';
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, createSSRApp, h, nextTick, type VNode } from 'vue';
import { renderToString } from 'vue/server-renderer';
import type { AdminApiClient } from '../src/api/client';
import type { EmotionComponent } from '../src/api/types/emotions';
import type { ConfigField, Shop } from '../src/api/types/common';
import { arrange, videoHints, videoIdOf, youtubeHints, youtubeId } from '../src/features/emotion-elements-content/contentForms';
import { CONTENT_ELEMENTS } from '../src/features/emotion-elements-content/elements';
import { overviewOf, readTranslation, translationBody, translationFields } from '../src/features/emotion-elements-content/elementTranslations';
import texts from '../src/features/emotion-elements-content/i18n';
import { addProblem, fieldsOf, findProblems, formValues, newElement, openEmotion } from '../src/features/emotion-designer/document';
import { createRegistry } from '../src/features/emotion-designer/registry';
import ElementForm from '../src/features/emotion-designer/ElementForm.vue';
import type { ElementField, ElementValue } from '../src/features/emotion-designer/types';
import { useDesigner, type Designer } from '../src/features/emotion-designer/useDesigner';
import { hasFormat } from '../src/features/emotion-designer/values';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import { translationChanges, translationEdit } from '../src/translations';
import detail from './fixtures/shared/emotion.json';
import core from './fixtures/shared/emotion-components.json';
import shopList from './fixtures/shared/shops.json';

const CORE = core as unknown as EmotionComponent[];
const SHOPS = shopList.data as Shop[];
const kind = (name: string): EmotionComponent => CORE.find(({ xType }) => xType === `emotion-components-${name}`)!;
const formsOf = (component: EmotionComponent): ElementField[] => fieldsOf(component).flatMap(({ form }) => (form === null ? [] : [form as unknown as ElementField]));

/** Renders and returns the fields of the named component inside, and a way to enter values there. */
async function rendered(name: string, render: () => VNode, prepare: () => Promise<void> = () => Promise.resolve()): Promise<{ fields: ConfigField[]; enter: (values: object) => void }> {
  type Inner = { $options: { __name?: string }; $props: { fields: ConfigField[] }; $emit: (event: string, values: object) => void };
  let found: Inner | undefined;
  const app = createSSRApp({ async setup() { await prepare(); return render; } });
  app.use(i18n);
  app.config.warnHandler = () => undefined;
  app.mixin({
    created() { const own = this as unknown as Inner; if (own.$options.__name === name) { found = own; } },
    // the form of an element is loaded on demand
    serverPrefetch: () => new Promise((resolve) => { setTimeout(resolve, 20); }),
  });
  await renderToString(app);
  expect(found, name).toBeDefined();

  return { fields: found!.$props.fields, enter: (values) => found!.$emit('update:modelValue', values) };
}

describe('address of a video', () => {
  it.each([
    ['https://www.youtube.com/watch?v=abcdefghijk'], ['https://www.youtube.com/watch?list=x&v=abcdefghijk&t=5'], ['https://youtu.be/abcdefghijk?t=5'], ['http://m.youtube.com/shorts/abcdefghijk'],
    ['https://www.youtube-nocookie.com/embed/abcdefghijk?rel=0'], [' youtube.com/v/abcdefghijk '],
  ])('%s gives the ID', (address) => expect(youtubeId(address)).toBe('abcdefghijk'));

  it.each([['abcdefghijk'], ['https://example.com/watch?v=abcdefghijk'], ['https://youtu.be/short'], ['https://youtube.com.example.com/embed/abcdefghijk'], ['https://www.youtube.com/@channel'], ['']])('%s gives none', (address) => expect(youtubeId(address)).toBeNull());

  it('is stored without spaces around it', () => {
    expect([' abcdefghijk ', 'https://youtu.be/abcdefghijk', 'no id'].map(videoIdOf)).toEqual(['abcdefghijk', 'abcdefghijk', 'no id']);
  });
});

describe('hints', () => {
  it('names settings of a YouTube video that do not fit together', () => {
    expect(youtubeHints({ load_video_on_confirmation: true, video_loop: true, video_start: null, video_end: null })).toEqual([]);
    expect(youtubeHints({ load_video_on_confirmation: false, video_loop: true, video_start: '10', video_end: 5 })).toEqual(['consent', 'loop', 'end']);
  });

  it('names settings of a video that do not fit together', () => {
    expect(videoHints({ autoplay: true, muted: true, controls: true, videoMode: 'scale' })).toEqual([]);
    expect(videoHints({ autoplay: true, muted: false, controls: true, videoMode: 'cover' })).toEqual(['sound', 'controls']);
    // Values that cannot be read are missing and give no hint
    expect(videoHints({})).toEqual([]);
  });
});

describe('consent of a YouTube video', () => {
  it('is preset for new elements only', () => {
    const fields = fieldsOf(kind('youtube'));
    const consent = fields.find(({ name }) => name === 'load_video_on_confirmation')!;
    expect(formValues(fields, newElement(kind('youtube')).values).values.load_video_on_confirmation).toBe(true);
    expect(formValues(fields, { [consent.id]: '0' }).values.load_video_on_confirmation).toBe(false);
    // Elements from before the field: the shop loads the video right away
    expect(formValues(fields, {}).values.load_video_on_confirmation).toBe(false);
  });
});

describe('formats', () => {
  it('are those of the server', () => {
    expect(['https://example.com', '/seite', 'example.com', 'javascript:alert(1)'].map((text) => hasFormat('url', text))).toEqual([true, true, false, false]);
    expect(['abc_-1', 'https://youtu.be/x', ''].map((text) => hasFormat('youtube-id', text))).toEqual([true, false, true]);
    expect(['rgba(0, 0, 0, .2)', '#fff', 'black', 'red;color:blue', 'url(x)'].map((text) => hasFormat('css-color', text))).toEqual([true, true, true, false, false]);
    expect(hasFormat('banner-areas', 'x')).toBe(true);
  });

  it('refuse new values, but never what is stored', () => {
    const components = new Map(CORE.map((component) => [component.id, component]));
    const iframe = kind('iframe');
    const [url] = fieldsOf(iframe);
    const emotion = structuredClone(detail) as never as { elements: Array<Record<string, unknown>> };
    emotion.elements = [{ ...emotion.elements[0], id: 5, componentId: iframe.id, xType: iframe.xType, values: [{ fieldId: url!.id, name: 'iframe_url', value: 'example.com' }] }];
    const saved = openEmotion(emotion as never, components, () => null);
    const change = (value: string, more = {}) => findProblems(saved, { ...saved, elements: { e5: { ...saved.elements.e5!, values: { [url!.id]: value }, ...more } } }, components, () => ({}));
    expect(change('example.org')).toEqual([{ key: 'e5', field: 'iframe_url', code: 'format' }]);
    expect(change('https://example.org')).toEqual([]);
    // Another change, and a copy of the element
    expect(change('example.com', { cssClass: 'box' })).toEqual([]);
    expect(change('example.com', { id: null, copyOf: 5 })).toEqual([]);
    expect(change('example.com', { id: null, copyOf: null })).toHaveLength(1);
  });
});

describe('forms', () => {
  const forms = CONTENT_ELEMENTS.map(({ xType, form }) => [xType, form!] as const);

  // loading the editors for the first time takes a while on a busy machine
  beforeAll(async () => {
    await Promise.all(forms.map(([, load]) => load()));
  }, 60000);

  beforeEach(async () => {
    setActivePinia(createPinia());
    useSessionStore().use({ get: vi.fn().mockResolvedValue({ data: [] }) } as unknown as AdminApiClient);
    i18n.global.locale.value = 'de';
    await loadModuleMessages('emotion-designer');
  });

  it('are registered for the types of the core', () => {
    const registry = createRegistry(() => undefined);
    expect(CONTENT_ELEMENTS.map((type) => registry.addCoreType(type))).toEqual([true, true, true, true, true]);
    for (const { xType } of CONTENT_ELEMENTS) {
      expect(addProblem(CORE.find((component) => component.xType === xType)!, true)).toBeNull();
    }
    expect(registry.summary('emotion-components-html-code', { smarty: '<p>Hinweis</p>' })).toEqual({ text: 'Hinweis' });
    expect(registry.summary('emotion-components-html-video', { fallback_picture: 'media/image/a.jpg', html_text: '' })).toEqual({ text: '', mediaPath: 'media/image/a.jpg' });
    expect(registry.summary('emotion-components-html-video', { fallback_picture: null })).toEqual({ text: '' });
  });

  it('keeps every field, also one nobody knows', () => {
    const fields = [...formsOf(kind('youtube')), { ...formsOf(kind('iframe'))[0]!, name: 'extra' }];
    const arranged = arrange(fields, { main: ['video_id', 'gone'], groups: { playback: ['video_loop'] } });
    expect(arranged).toHaveLength(fields.length);
    expect([arranged[0]?.name, arranged.at(-1)?.name, arranged.at(-1)?.group]).toEqual(['video_id', 'video_loop', 'playback']);
    expect(arranged.some(({ name }) => name === 'extra')).toBe(true);
  });

  it.each(forms)('%s shows all fields and reports no change by itself', async (xType, load) => {
    const component = CORE.find((entry) => entry.xType === xType)!;
    const { default: form } = await load() as { default: Component };
    const update = vi.fn();
    const shown: ConfigField[] = [];
    const app = createSSRApp({
      render: () => h(form, {
        fields: formsOf(component), modelValue: formValues(fieldsOf(component), newElement(component).values).values, errors: {}, elementId: null, readonly: false, media: {}, 'onUpdate:modelValue': update,
      }),
    });
    app.use(i18n);
    // Only the rules of the form count here, the shared one has its own tests
    app.config.warnHandler = () => undefined;
    app.mixin({ created() { const own = this as unknown as { $options: { __name?: string }; $props: { fields?: ConfigField[] } }; if (own.$options.__name === 'ConfigForm') { shown.push(...own.$props.fields ?? []); } } });
    const html = await renderToString(app);
    expect(shown.map(({ name }) => name).sort()).toEqual(component.fields.map(({ name }) => name).sort());
    expect(update).not.toHaveBeenCalled();
    expect(html).not.toContain('elementForm.');
  });

  it('shows the ID again after the address of the same video was pasted', async () => {
    const { default: form } = await import('../src/features/emotion-elements-content/YoutubeForm.vue');
    const emit = vi.fn();
    const inner = await rendered('ContentFields', () => h(form, { fields: formsOf(kind('youtube')), modelValue: { video_id: 'abcdefghijk' }, errors: {}, elementId: 1, readonly: false, media: {}, 'onUpdate:modelValue': emit }));
    inner.enter({ video_id: 'https://youtu.be/abcdefghijk' });
    await nextTick();
    await nextTick();
    expect(emit.mock.calls).toEqual([[{ video_id: 'https://youtu.be/abcdefghijk' }], [{ video_id: 'abcdefghijk' }]]);
    emit.mockClear();
    inner.enter({ video_id: 'https://youtu.be/ABCDEFGHIJK' });
    expect(emit.mock.calls).toEqual([[{ video_id: 'ABCDEFGHIJK' }]]);
  });

  it('has the same texts in both languages', () => {
    const keys = (value: object, prefix = ''): string[] => Object.entries(value).flatMap(([key, child]) => (typeof child === 'object' && child !== null ? keys(child as object, `${prefix}${key}.`) : [`${prefix}${key}`]));
    expect(keys(texts.en)).toEqual(keys(texts.de));
  });
});

describe('element of a plugin', () => {
  // The server refuses changed values of an inactive plugin, which would stop saving the whole shopping world
  it.each([[true, false], [false, true]])('active %s: its values are read only %s', async (active, readOnly) => {
    setActivePinia(createPinia());
    const plugin = { ...structuredClone(kind('iframe')), id: 900, xType: 'plugin-element', plugin: { name: 'Example', active, label: 'Example' } } as unknown as EmotionComponent;
    const emotion = structuredClone(detail) as unknown as { elements: Array<Record<string, unknown>> };
    emotion.elements = [{ ...emotion.elements[0], id: 5, componentId: 900, xType: plugin.xType, values: [{ fieldId: plugin.fields[0]!.id, name: 'iframe_url', value: '/a' }] }];
    const get = vi.fn((path: string) => Promise.resolve(path === '/emotions/components' ? { data: [plugin] } : path === '/shops' ? { data: [] } : emotion));
    useSessionStore().use({ get } as unknown as AdminApiClient);
    await loadModuleMessages('emotion-designer');
    let designer!: Designer;
    const form = await rendered('ConfigForm', () => h(ElementForm, { designer, elementKey: 'e5', label: 'x', readonly: false, classicTo: null }), async () => {
      designer = useDesigner({ id: () => 12, ask: () => Promise.resolve('cancel'), label: (key) => key, announce: () => undefined });
      await designer.load();
    });
    expect(form.fields.map((field) => [field.name, field.readOnly])).toEqual([['iframe_url', readOnly]]);
    form.enter({ iframe_url: '/b' });
    expect(designer.dirty.value).toBe(active);
  });
});

describe('translations of an element', () => {
  const youtube = fieldsOf(kind('youtube'));
  const code = fieldsOf(kind('html-code'));
  const answer = (name: string, value: unknown, original: unknown, inherited: unknown = null) => ({ shopId: 2, changed: 'h:1', fields: [{ name, fieldId: 1, value, original, inherited }] });

  it('offers the translatable fields and all shops but the default one', () => {
    const { shown, left } = translationFields(code);
    expect([shown.map(({ name }) => name), left]).toEqual([['javascript', 'smarty'], []]);
    const overview = overviewOf({ id: 81, label: 'Code', translatedShopIds: [2] }, shown, SHOPS, true);
    expect(overview.fields.map(({ type, code: isCode }) => [type, isCode])).toEqual([['textarea', true], ['textarea', true]]);
    expect(overview.shops).toEqual([{ id: 2, name: 'Hauptshop Englisch', locale: 'en_GB', mainId: 1, fallbackId: 1, fallbackName: 'Hauptshop', active: true, translated: true }]);
    const list = { ...code[0]!, valueType: 'json', form: null };
    expect(translationFields([list]).left).toEqual([list]);
  });

  it('sends only changes, null for a removed text and the ID of a pasted address', () => {
    const { shown } = translationFields(youtube);
    const data = readTranslation(answer('video_id', 'abcdefghijk', 'original_id'), shown, true);
    expect(data).toEqual({ changed: 'h:1', shopId: 2, values: { video_id: { value: 'abcdefghijk', original: 'original_id', fallback: null } }, attributes: {}, canSave: true, translated: true });
    const edit = translationEdit(data);
    expect(translationChanges(data, edit)).toBeNull();
    const body = (value: string | null) => translationBody(translationChanges(data, { ...edit, values: { video_id: value } })!, shown);
    expect(body('')).toEqual({ values: { video_id: null } });
    expect(body('https://youtu.be/ABCDEFGHIJK')).toEqual({ values: { video_id: 'ABCDEFGHIJK' } });
    expect(body('kjihgfedcba')).toEqual({ values: { video_id: 'kjihgfedcba' } });
  });

  it('keeps "off" apart from no translation and leaves out what it cannot read', () => {
    const field = { ...youtube.find(({ name }) => name === 'video_hd')!, translatable: true };
    expect(readTranslation(answer('video_hd', null, '1'), [field], true).values).toEqual({ video_hd: { value: null, original: true, fallback: null } });
    expect(readTranslation(answer('video_hd', 'false', '1'), [field], true).values).toEqual({});
    expect(readTranslation(answer('other', 'x', 'y'), [field], true).values).toEqual({});
    // The shop is still translated, although the dialog cannot show the value
    expect([readTranslation(answer('video_hd', 'false', '1'), [field], true).translated, readTranslation(answer('video_hd', null, '1'), [field], true).translated]).toEqual([true, false]);
    expect(translationBody({ values: { video_hd: false } }, [field])).toEqual({ values: { video_hd: '0' } });
    expect(translationBody({ values: { video_hd: true as ElementValue as boolean } }, [field])).toEqual({ values: { video_hd: '1' } });
  });
});
