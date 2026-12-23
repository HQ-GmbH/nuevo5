// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Forms of articles, categories, manufacturers, blog and content types: order of the fields, rows of manufacturers,
// the question before entries get lost, and the category of old sliders. No browser and no template.
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import type { EntityItem } from '../src/api/types/common';
import type { Emotion, EmotionComponent } from '../src/api/types/emotions';
import CatalogForm from '../src/features/emotion-elements-catalog/CatalogForm.vue';
import { formRows, losesEntries, manufacturerIds, manufacturerNames, manufacturerRows } from '../src/features/emotion-elements-catalog/catalogForm';
import { CATALOG_ELEMENTS } from '../src/features/emotion-elements-catalog/elements';
import { fieldsOf, findProblems, formValues, newElement, openEmotion } from '../src/features/emotion-designer/document';
import { CORE_MODES } from '../src/features/emotion-designer/layout';
import { createRegistry } from '../src/features/emotion-designer/registry';
import type { ElementField, ElementValue, JsonRow } from '../src/features/emotion-designer/types';
import { i18n } from '../src/i18n';
import detail from './fixtures/shared/emotion.json';
import core from './fixtures/shared/emotion-components.json';

type Values = Record<string, ElementValue>;
interface Shown { attrs: Record<string, unknown> }

const mocks = vi.hoisted(() => ({ ask: vi.fn(), forms: [] as Shown[] }));
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => mocks.ask }));
vi.mock('../src/components/ConfigForm.vue', () => ({ default: {
  inheritAttrs: false,
  setup: (_props: unknown, context: Shown) => {
    mocks.forms.push(context);
    return () => null;
  },
} }));

const CORE = core as unknown as EmotionComponent[];
const COMPONENTS = new Map(CORE.map((component) => [component.id, component]));
const kind = (name: string): EmotionComponent => CORE.find(({ xType }) => xType === `emotion-components-${name}`)!;
const elementFields = (name: string): ElementField[] => fieldsOf(kind(name)).flatMap(({ form }) => (form === null ? [] : [form as unknown as ElementField]));
/** Values of a new element with changes; undefined: cannot be read */
function valuesOf(name: string, changes: Record<string, ElementValue | undefined> = {}): Values {
  const component = kind(name);
  const all = { ...formValues(fieldsOf(component), newElement(component).values).values, ...changes };
  return Object.fromEntries(Object.entries(all).filter(([, value]) => value !== undefined)) as Values;
}
const names = (name: string, changes: Record<string, ElementValue | undefined> = {}): string[] => formRows(elementFields(name), valuesOf(name, changes)).map((row) => row.map((field) => field.name).join('+'));

/** Shows the form; "form" finds the part with a field. */
async function show(name: string, values: Values): Promise<{ changes: Values[]; form: (field: string) => Record<string, unknown> }> {
  const changes: Values[] = [];
  mocks.forms.length = 0;
  await renderToString(createSSRApp({ render: () => h(CatalogForm as Component, { fields: elementFields(name), modelValue: values, errors: {}, elementId: 1, readonly: false, 'onUpdate:modelValue': (next: Values) => changes.push(next) }) }).use(i18n));
  return { changes, form: (field) => mocks.forms.map(({ attrs }) => attrs).find((attrs) => (attrs.fields as ElementField[]).some((entry) => entry.name === field))! };
}
const type = (form: Record<string, unknown>, change: Values): Promise<void> => (form['onUpdate:modelValue'] as (next: object) => Promise<void>)({ ...(form['model-value'] ?? form.modelValue) as object, ...change });

beforeEach(() => {
  mocks.ask.mockReset();
});

describe('fields of the forms', () => {
  it('shows what applies to the choice, speeds side by side', () => {
    const slider = ['article_slider_title', 'article_slider_arrows', 'article_slider_rotation', 'article_slider_scrollspeed+article_slider_rotatespeed', 'no_border'];
    expect(names('article-slider', { article_slider_type: 'newcomer' })).toEqual(['article_slider_type', 'article_slider_category', 'article_slider_max_number', ...slider]);
    expect(names('article-slider', { article_slider_type: 'product_stream' })).toEqual(['article_slider_type', 'article_slider_stream', 'article_slider_max_number', ...slider]);
    // all selected articles are shown
    expect(names('article-slider', { article_slider_type: 'selected_article' })).toEqual(['article_slider_type', 'selected_articles', ...slider]);
    expect(names('article', { article_type: 'selected_variant' })).toEqual(['article_type', 'variant', 'productImageOnly', 'no_border']);
    expect(names('category-teaser', { image_type: 'random_article_image' })).toEqual(['category_selection', 'blog_category', 'image_type']);
    expect(names('blog')).toEqual(['blog_entry_selection', 'entry_amount']);
  });

  it('leaves out what cannot be read and entries without a type', () => {
    expect(names('blog', { entry_amount: undefined })).toEqual(['blog_entry_selection']);
    const fields = elementFields('content-type').map((field) => (field.name === 'ids' ? { ...field, entity: undefined } : field));
    expect(formRows(fields, valuesOf('content-type', { mode: '2' })).flat().map(({ name }) => name)).toEqual(['content_type', 'mode']);
  });

  it('knows every field of the six elements and shows those of plugins at the end', () => {
    for (const { xType } of CATALOG_ELEMENTS) {
      const name = xType.replace('emotion-components-', '');
      const extra = { ...elementFields('blog')[1]!, name: 'plugin_field' };
      const all = [extra, ...elementFields(name)].map((field) => ({ ...field, visibleWhen: undefined })) as ElementField[];
      const rows = formRows(all, { ...valuesOf(name), plugin_field: '' }).flat().map((field) => field.name);
      expect([...rows].sort()).toEqual(all.map((field) => field.name).sort());
      expect(rows.at(-1)).toBe('plugin_field');
    }
  });

  it('marks the category as required and offers manufacturers as records', () => {
    const field = (name: string, changes: Values, wanted: string) => formRows(elementFields(name), valuesOf(name, changes)).flat().find((entry) => entry.name === wanted);
    expect(field('article-slider', { article_slider_type: 'topseller' }, 'article_slider_category')).toMatchObject({ required: true, visibleWhen: undefined });
    expect(field('manufacturer-slider', { manufacturer_type: 'selected_manufacturers' }, 'selected_manufacturers')).toMatchObject({ type: 'entity', multiple: true, entity: { type: 'manufacturer', key: 'id', sortable: true } });
  });
});

describe('manufacturers', () => {
  const rows: JsonRow[] = [{ position: '0', name: 'Old name', supplierId: '7', extra: {} }, { supplierId: 8, name: 'B' }, { note: 'no manufacturer' }];
  const items = [{ value: 7, label: 'New name' }, { value: 9, label: 'C' }] as EntityItem[];

  it('reads old spellings', () => {
    expect(manufacturerIds(rows)).toEqual([7, 8]);
    expect([manufacturerIds([{ supplierId: 3 }, { supplierId: '3' }, { supplierId: 'x' }]), manufacturerIds(null), manufacturerIds(undefined)]).toEqual([[3], [], []]);
  });

  it('keeps names, unknown keys and rows, and counts the positions', () => {
    const next = manufacturerRows(rows, [8, 7, 9], items);
    expect(next).toEqual([{ supplierId: 8, name: 'B' }, { position: 1, name: 'Old name', supplierId: '7', extra: {} }, { position: 2, name: 'C', supplierId: 9 }, { note: 'no manufacturer' }]);
    expect(Object.keys(next[1]!)).toEqual(['position', 'name', 'supplierId', 'extra']);
    expect(manufacturerRows(rows, [7, 8], items)[0]).toBe(rows[0]);
    expect(manufacturerRows(rows, [], [])).toEqual([]);
  });

  it('names the first three in the grid', () => {
    expect([manufacturerNames(rows), manufacturerNames(['A', 'B', 'C', 'D'].map((name) => ({ name }))), manufacturerNames(undefined)]).toEqual(['Old name, B', 'A, B, C …', '']);
  });

  it('stores a new one with its name, once', async () => {
    const { changes, form } = await show('manufacturer-slider', valuesOf('manufacturer-slider', { manufacturer_type: 'selected_manufacturers', selected_manufacturers: rows }));
    const attrs = form('selected_manufacturers');
    await type(attrs, { selected_manufacturers: [7, 8, 9] });
    expect(changes).toEqual([]);
    (attrs.onPicked as (name: string, items: object[]) => void)('selected_manufacturers', items);
    expect(changes).toHaveLength(1);
    expect((changes[0]!.selected_manufacturers as JsonRow[])[2]).toEqual({ position: 2, name: 'C', supplierId: 9 });
  });
});

describe('content type', () => {
  it('asks before entries get lost', async () => {
    const { changes, form } = await show('content-type', valuesOf('content-type', { content_type: 'recipe', mode: '2', ids: [4, 5] }));
    mocks.ask.mockResolvedValueOnce(false).mockResolvedValueOnce(true);
    await type(form('content_type'), { content_type: 'store' });
    expect(changes).toEqual([]);
    await type(form('content_type'), { content_type: 'store' });
    expect(changes.map(({ content_type }) => content_type)).toEqual(['store']);
    await type(form('mode'), { mode: '0' });
    expect(mocks.ask).toHaveBeenCalledTimes(2);
  });

  it('asks only if there is something to lose', () => {
    const fields = elementFields('content-type');
    expect([[], undefined, [1]].map((ids) => losesEntries(fields, ids === undefined ? {} : { ids }))).toEqual([false, true, true]);
    expect(losesEntries(elementFields('blog'), {})).toBe(false);
  });
});

describe('registration', () => {
  const registry = createRegistry();
  CATALOG_ELEMENTS.forEach((entry) => registry.addCoreType(entry));

  it('takes all six', () => {
    expect(CATALOG_ELEMENTS.map(({ xType }) => registry.type(xType)?.form !== undefined)).toEqual(Array(6).fill(true));
    expect(registry.summary('emotion-components-manufacturer-slider', valuesOf('manufacturer-slider', { manufacturer_type: 'selected_manufacturers', selected_manufacturers: [{ name: 'A' }] }))).toEqual({ text: 'A' });
  });

  it('requires the category of a slider only for new and changed elements', () => {
    const slider = kind('article-slider');
    const raw = (name: string): number => fieldsOf(slider).find((field) => field.name === name)!.ids[0]!;
    const state = openEmotion(detail as unknown as Emotion, COMPONENTS, (mode) => CORE_MODES[mode] ?? null);
    const key = Object.keys(state.elements)[0]!;
    const old = { ...newElement(slider), id: 5, values: { ...newElement(slider).values, [raw('article_slider_type')]: 'newcomer' } };
    const saved = { ...state, elements: { ...state.elements, [key]: old } };
    const problems = (changed: typeof old): string[] => findProblems(saved, { ...saved, elements: { ...saved.elements, [key]: changed } }, COMPONENTS, (xType, values) => registry.validate(xType, values)).map(({ field, code }) => `${field} ${code}`);
    expect(problems(old)).toEqual([]);
    // only moved or with another class
    expect(problems({ ...old, cssClass: 'wide' })).toEqual([]);
    expect(problems({ ...old, values: { ...old.values, [raw('article_slider_title')]: 'New' } })).toEqual(['article_slider_category required']);
    expect(problems({ ...old, values: { ...old.values, [raw('article_slider_type')]: 'product_stream' } })).toEqual(['article_slider_stream required']);
    // a new element
    expect(problems({ ...old, id: null } as unknown as typeof old)).toEqual(['article_slider_category required']);
    // cannot be read: shown as text, not missing
    expect(registry.validate('emotion-components-article-slider', { article_slider_type: 'newcomer' })).toEqual({});
  });
});
