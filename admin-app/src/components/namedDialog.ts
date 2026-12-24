// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Every dialog needs a name for screen readers (WCAG 4.1.2). Vuetify gives it none, so <v-dialog> takes the first
// <v-card-title> in it. An own aria-label or aria-labelledby stays. Registered in plugins/vuetify.ts.
import { computed, defineComponent, h, inject, type InjectionKey, onBeforeUnmount, onUnmounted, provide, type ShallowRef, shallowRef, useId } from 'vue';
import { VCardTitle, VDialog } from 'vuetify/components';

interface Title {
  id: string;
}
/** $name: the title that names the dialog, $all: every title in it */
interface Titles {
  name: ShallowRef<Title | null>;
  all: Set<Title>;
}
const TITLES: InjectionKey<Titles> = Symbol('titles of the dialog');

export const NamedDialog = defineComponent({
  name: 'NamedDialog',
  inheritAttrs: false,
  setup(_props, { attrs, slots }) {
    const title = shallowRef<Title | null>(null);
    provide(TITLES, { name: title, all: new Set<Title>() });

    return () => h(VDialog, attrs['aria-label'] || attrs['aria-labelledby'] || title.value === null ? attrs : { ...attrs, 'aria-labelledby': title.value.id }, slots);
  },
});

export const NamedCardTitle = defineComponent({
  name: 'NamedCardTitle',
  inheritAttrs: false,
  setup(_props, { attrs, slots }) {
    const titles = inject(TITLES, null);
    const generated = useId();
    const own: Title = { id: typeof attrs.id === 'string' ? attrs.id : generated };
    // Further titles in the dialog, e.g. of cards in it, do not change its name
    if (titles !== null) {
      titles.all.add(own);
      titles.name.value ??= own;
    }
    onBeforeUnmount(() => {
      titles?.all.delete(own);
      if (titles?.name.value === own) {
        titles.name.value = null;
      }
    });
    // Going back a step draws the new title before the old one is removed: the title drawn last takes over
    onUnmounted(() => {
      if (titles !== null) {
        titles.name.value ??= [...titles.all].at(-1) ?? null;
      }
    });
    const isName = computed(() => titles?.name.value === own);

    return () => h(VCardTitle, isName.value ? { ...attrs, id: own.id } : attrs, slots);
  },
});
