// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Element types and grid modes of the designer: core first, and no mistake of a plugin gets through.
import { describe, expect, it, vi } from 'vitest';
import type { Component } from 'vue';
import { CORE_TYPES, createRegistry, type EmotionElementType, type EmotionLayoutMode } from '../src/features/emotion-designer/registry';

const FORM: Component = { name: 'TestForm' };
const RULES = { sections: 2, maxElementRows: null, resizeRow: true };

function setup() {
  const report = vi.fn<(message: string) => void>();
  return { report, registry: createRegistry(report) };
}

describe('registration', () => {
  it('takes types of plugins once and refuses the second with a message', () => {
    const { registry, report } = setup();
    const type: EmotionElementType = { xType: 'size-guide', icon: 'M0 0' };
    expect([registry.addType(type), registry.addType({ xType: 'size-guide' })]).toEqual([true, false]);
    expect(registry.type('size-guide')).toBe(type);
    expect(report).toHaveBeenCalledTimes(1);
    expect(registry.type('unknown')).toBeNull();
  });

  it('protects the types of the core', () => {
    const { registry, report } = setup();
    expect(CORE_TYPES).toHaveLength(13);
    expect(registry.addType({ xType: 'emotion-components-banner' })).toBe(false);
    expect(registry.type('emotion-components-banner')).toBeNull();
    expect(registry.addCoreType({ xType: 'emotion-components-banner' })).toBe(true);
    expect([registry.addCoreType({ xType: 'emotion-components-banner' }), registry.addCoreType({ xType: 'size-guide' })]).toEqual([false, false]);
    expect(report).toHaveBeenCalledTimes(3);
  });

  it('refuses names and rules that are not valid', () => {
    const { registry } = setup();
    expect(['', 'a b', '<b>', undefined].map((xType) => registry.addType({ xType } as EmotionElementType))).toEqual([false, false, false, false]);
    const modes = [
      { mode: 'fluid', label: 'x', rules: RULES }, { mode: 'masonry', label: 'x', rules: RULES }, { mode: 'a b', label: 'x', rules: RULES },
      { mode: 'half', label: 'x', rules: { ...RULES, sections: 0 } }, { mode: 'half', label: 'x', rules: { ...RULES, maxElementRows: 1.5 } },
    ];
    expect(modes.map((mode) => registry.addMode(mode))).toEqual(modes.map(() => false));
  });

  it('refuses anything that is no description instead of failing', () => {
    const { registry, report } = setup();
    const wrong = [null, undefined, 'x', {}, { mode: 'story', rules: RULES }, { mode: 'story', label: 'x' }];
    expect(wrong.map((entry) => [registry.addType(entry as unknown as EmotionElementType), registry.addMode(entry as unknown as EmotionLayoutMode)])).toEqual(wrong.map(() => [false, false]));
    expect(report).toHaveBeenCalledTimes(12);
    expect(registry.modes()).toEqual([]);
  });

  it('knows the rules of the modes; unknown ones are shown only', () => {
    const { registry } = setup();
    expect([registry.addMode({ mode: 'story', label: 'Story', rules: RULES }), registry.addMode({ mode: 'story', label: 'Other', rules: RULES })]).toEqual([true, false]);
    expect(registry.modes().map((mode) => mode.label)).toEqual(['Story']);
    expect(registry.rules('story')).toEqual(RULES);
    expect(registry.rules('rows')).toMatchObject({ maxElementRows: 1, resizeRow: false });
    expect([registry.rules('masonry'), registry.rules('toString')]).toEqual([null, null]);
  });
});

describe('code of an element type', () => {
  it('loads the form and falls back to the generic one', async () => {
    const { registry, report } = setup();
    registry.addType({ xType: 'good', form: () => Promise.resolve({ default: FORM }) });
    registry.addType({ xType: 'none' });
    registry.addType({ xType: 'offline', form: () => Promise.reject(new Error('404')) });
    registry.addType({ xType: 'throws', form: () => { throw new Error('x'); } });
    registry.addType({ xType: 'empty', form: () => Promise.resolve({} as { default: Component }) });
    expect(await registry.form('good')).toEqual({ component: FORM, failed: false });
    expect([await registry.form('none'), await registry.form('unknown')]).toEqual(Array(2).fill({ component: null, failed: false }));
    expect([await registry.form('offline'), await registry.form('throws'), await registry.form('empty')]).toEqual(Array(3).fill({ component: null, failed: true }));
    expect(report).toHaveBeenCalledTimes(3);
  });

  it('survives errors and wrong answers and does not report values', () => {
    const { registry, report } = setup();
    registry.addType({ xType: 'good', summary: (values) => ({ text: String(values.title), mediaPath: 'media/image/a.jpg' }), validate: () => ({ title: 'required' }) });
    registry.addType({ xType: 'bad', summary: (values) => { throw new Error(String(values.title)); }, validate: () => null as unknown as Record<string, string> });
    registry.addType({ xType: 'odd', summary: () => ({ text: 5, mediaPath: null }) as unknown as { text: string }, validate: () => ({ a: 'x', b: 7 }) as unknown as Record<string, string> });
    const values = { title: 'secret' };
    expect([registry.summary('good', values), registry.validate('good', values)]).toEqual([{ text: 'secret', mediaPath: 'media/image/a.jpg' }, { title: 'required' }]);
    expect([registry.summary('bad', values), registry.validate('bad', values)]).toEqual([{}, {}]);
    expect([registry.summary('odd', values), registry.validate('odd', values)]).toEqual([{}, { a: 'x' }]);
    expect([registry.summary('unknown', values), registry.validate('unknown', values)]).toEqual([{}, {}]);
    expect(report).toHaveBeenCalledTimes(2);
    expect(JSON.stringify(report.mock.calls)).not.toContain('secret');
  });
});
