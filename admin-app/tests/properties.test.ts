// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Properties: order of the values as in the shop, input of the pages, preview of a set (rendered on the server side).
import { createSSRApp, defineComponent, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { beforeAll, describe, expect, it } from 'vitest';
import type { PropertySetGroup } from '../src/api/types/properties';
import texts from '../src/features/properties/i18n';
import { decimalNumber, numberInput, reasonKey, SORT_ALPHANUMERIC, SORT_NUMERIC, SORT_POSITION, sortAlphabetically, sortModeKey, sortValues, stepProblem, valuesFromText, wholeNumber } from '../src/features/properties/properties';
import ShopPreview from '../src/features/properties/ShopPreview.vue';
import { i18n } from '../src/i18n';

const values = (...texts: string[]): Array<{ value: string; position: number }> => texts.map((value, index) => ({ value, position: texts.length - index }));
const order = (mode: number, ...texts: string[]): string[] => sortValues(values(...texts), mode).map((item) => item.value);

describe('sortValues', () => {
  it('sorts as the shop does', () => {
    expect(order(SORT_ALPHANUMERIC, 'rot', 'Blau', '10 cm', '9 cm')).toEqual(['9 cm', '10 cm', 'Blau', 'rot']);
    expect(order(SORT_NUMERIC, '10', '1,25', '0,5', 'x')).toEqual(['x', '0,5', '1,25', '10']);
    expect(order(SORT_POSITION, 'S', 'M', 'L')).toEqual(['L', 'M', 'S']);
  });

  it('puts umlauts where strnatcasecmp() of the shop puts them', () => {
    expect(order(SORT_ALPHANUMERIC, 'Ähre', 'Zebra', 'grün', 'Grau', 'a 10', 'A9', 'a')).toEqual(['a', 'A9', 'a 10', 'Grau', 'grün', 'Zebra', 'Ähre']);
    expect(sortAlphabetically(values('Zebra', 'Ähre', '10', '9')).map((item) => item.value)).toEqual(['9', '10', 'Ähre', 'Zebra']);
  });

  it('keeps equal values and the given list', () => {
    const list = [{ value: 'b' }, { value: 'a' }];
    expect(sortValues(list, SORT_POSITION)).toEqual(list);
    sortValues(list, SORT_ALPHANUMERIC);
    expect(list[0]?.value).toBe('b');
  });
});

describe('input', () => {
  it('reads whole numbers within limits', () => {
    expect(wholeNumber(' 7 ', 0, 10)).toBe(7);
    for (const input of ['', '-1', '1.5', '11', 'x', '99999999999']) {
      expect(wholeNumber(input, 0, 10), input).toBeNull();
    }
  });

  it('takes one value per line', () => {
    expect(valuesFromText(' Rot \r\n\nBlau\nrot\nGrün, hell')).toEqual(['Rot', 'Blau', 'Grün, hell']);
    expect(valuesFromText(' \n ')).toEqual([]);
  });

  it('names every sort mode', () => {
    for (const mode of [0, 1, 3, 9]) {
      expect(texts.de.properties.sortMode).toHaveProperty(sortModeKey(mode));
      expect(texts.de.properties.sortMode).toHaveProperty(`${sortModeKey(mode)}Hint`);
    }
  });
});

describe('slider', () => {
  it('reads numbers with comma or point', () => {
    expect(decimalNumber(' ')).toBeNull();
    expect(decimalNumber(' 2,5 ')).toBe(2.5);
    expect(decimalNumber('-0.125')).toBe(-0.125);
    expect(decimalNumber('0')).toBe(0);
    for (const input of ['x', '1.500,5', '1,23456', '1e3', ',5']) {
      expect(decimalNumber(input), input).toBeUndefined();
    }
  });

  it('writes numbers in the language', () => {
    expect(numberInput(2.5, 'de')).toBe('2,5');
    expect(numberInput(2.5, 'en')).toBe('2.5');
    expect(numberInput(null, 'de')).toBe('');
  });

  it('checks the step size against the decimals', () => {
    expect(stepProblem('', 0)).toBeNull();
    expect(stepProblem('0,1', 1)).toBeNull();
    expect(stepProblem('0,25', 1)).toBe('decimals');
    expect(stepProblem('0', 1)).toBe('invalid');
    expect(stepProblem('-1', 1)).toBe('invalid');
    expect(stepProblem('abc', 1)).toBe('invalid');
  });

  it('has a text for every reason', () => {
    for (const reason of ['none', 'ambiguous', 'unit', null] as const) {
      expect(texts.de.properties.slider.reason).toHaveProperty(reasonKey(reason));
    }
  });
});

describe('ShopPreview', () => {
  const group = (id: number, name: string, filterable: boolean, ...examples: string[]): PropertySetGroup => ({ id, name, filterable, slider: false, sliderUnit: '', valueCount: examples.length, articleCount: 0, examples: values(...examples) });
  beforeAll(() => {
    i18n.global.locale.value = 'de';
    i18n.global.mergeLocaleMessage('de', texts.de);
  });
  async function render(groups: PropertySetGroup[], sortMode: number): Promise<string> {
    const app = createSSRApp(ShopPreview, { groups, sortMode }).use(i18n);
    for (const name of ['VCard', 'VCardText', 'VCardTitle']) {
      app.component(name, defineComponent({ setup: (_props, { slots }) => () => h('div', slots.default?.()) }));
    }
    // without the attributes of scoped styles
    return (await renderToString(app)).replace(/ data-v-[0-9a-f]+/g, '');
  }

  it('shows filters and article page in the chosen order', async () => {
    const html = await render([group(1, 'Größe', true, '10', '9'), group(2, 'Pflege', false, 'Waschbar'), group(3, 'Leer', true)], SORT_ALPHANUMERIC);
    expect(html.indexOf('<li>9</li>')).toBeLessThan(html.indexOf('<li>10</li>'));
    expect(html).toContain('<li>9</li>');
    expect(html).not.toContain('<li>Waschbar</li>');
    expect(html).toContain('Waschbar</dd>');
    expect(html).toContain('nicht zu sehen: Leer');
  });

  it('shows a slider instead of the values', async () => {
    const html = await render([{ ...group(1, 'Länge', true, '10 cm', '20 cm'), slider: true, sliderUnit: 'cm' }], 0);
    expect(html).toContain(texts.de.properties.slider.preview);
    expect(html).not.toContain('<li>10 cm</li>');
  });

  it('explains an empty set and escapes values', async () => {
    expect(await render([], 0)).toContain(texts.de.properties.preview.empty);
    expect(await render([group(1, 'A', true, '<b>x</b>')], 0)).not.toContain('<b>x</b>');
  });
});
