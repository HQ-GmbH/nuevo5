// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Cards of a page that report unsaved input. No browser and no template, see shopFormPage.test.ts.
import { describe, expect, it } from 'vitest';
import { type ComputedRef, createRenderer, defineComponent, h, nextTick, ref } from 'vue';
import { provideDirtyParts, reportDirtyPart } from '../src/composables/useDirtyParts';

const element = (): object => ({});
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

describe('cards with unsaved input', () => {
  it('are counted as long as they are on the page', async () => {
    const [first, second, shown] = [ref(false), ref(false), ref(true)];
    const card = (dirty: typeof first) => defineComponent(() => {
      reportDirtyPart(() => dirty.value);
      return () => null;
    });
    const [One, Two] = [card(first), card(second)];
    let count: ComputedRef<number> | null = null;
    const app = createApp(defineComponent(() => {
      count = provideDirtyParts();
      return () => h('div', [h(One), shown.value ? h(Two) : null]);
    }));
    app.mount(element());
    const dirty = (): number => count!.value;
    expect(dirty()).toBe(0);
    first.value = true;
    expect(dirty()).toBe(1);
    second.value = true;
    expect(dirty()).toBe(2);
    shown.value = false;
    await nextTick();
    expect(dirty()).toBe(1);
    app.unmount();
  });

  it('work without a page that asks', () => {
    const app = createApp(defineComponent(() => {
      reportDirtyPart(() => true);
      return () => null;
    }));
    expect(() => app.mount(element())).not.toThrow();
  });
});
