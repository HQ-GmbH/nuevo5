// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Every dialog needs a name for screen readers (WCAG 4.1.2). Vuetify gives it none, so <v-dialog> takes the first
// <v-card-title> in it. An own aria-label or aria-labelledby stays. Registered in plugins/vuetify.ts.
import { computed, defineComponent, h, inject, type InjectionKey, onBeforeUnmount, provide, type ShallowRef, shallowRef, useId } from 'vue';
import { VCardTitle, VDialog } from 'vuetify/components';

interface Title {
  id: string;
}
const TITLE: InjectionKey<ShallowRef<Title | null>> = Symbol('title of the dialog');

export const NamedDialog = defineComponent({
  name: 'NamedDialog',
  inheritAttrs: false,
  setup(_props, { attrs, slots }) {
    const title = shallowRef<Title | null>(null);
    provide(TITLE, title);

    return () => h(VDialog, attrs['aria-label'] || attrs['aria-labelledby'] || title.value === null ? attrs : { ...attrs, 'aria-labelledby': title.value.id }, slots);
  },
});

export const NamedCardTitle = defineComponent({
  name: 'NamedCardTitle',
  inheritAttrs: false,
  setup(_props, { attrs, slots }) {
    const title = inject(TITLE, null);
    const generated = useId();
    const own: Title = { id: typeof attrs.id === 'string' ? attrs.id : generated };
    // Further titles in the dialog, e.g. of cards in it, do not change its name
    if (title !== null && title.value === null) {
      title.value = own;
    }
    onBeforeUnmount(() => {
      if (title?.value === own) {
        title.value = null;
      }
    });
    const isName = computed(() => title?.value === own);

    return () => h(VCardTitle, isName.value ? { ...attrs, id: own.id } : attrs, slots);
  },
});
