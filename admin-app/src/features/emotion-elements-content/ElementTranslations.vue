<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Below the form of an element: in which shops it is translated, and the dialog for it. Only for saved elements, because
// translations are stored by the ID of the element.
import { mdiEarth } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import TranslationButton from '../../components/TranslationButton.vue';
import { shopTitle, useShops } from '../../composables/useShops';
import type { TranslationSource } from '../../translations';
import type { DesignerField } from '../emotion-designer/document';
import { type ElementTranslation, overviewOf, readTranslation, translationBody, translationFields } from './elementTranslations';

const props = defineProps<{
  emotionId: number;
  /** null: not saved yet */
  elementId: number | null;
  /** Name of the element for the title */
  label: string;
  fields: readonly DesignerField[];
  translatedShopIds: readonly number[];
  canSave: boolean;
}>();
const emit = defineEmits<{ translated: [result: { elementId: number; shopId: number; translated: boolean }] }>();
const { t, locale } = useI18n();
const { shops, failed, loaded, reload } = useShops();

const translation = computed(() => translationFields(props.fields));
const left = computed(() => new Intl.ListFormat(locale.value, { type: 'conjunction' }).format(translation.value.left.map(({ form, label }) => form?.label ?? label)));
const source = computed((): TranslationSource => {
  const { shown } = translation.value;
  const id = props.elementId ?? 0;
  return {
    overview: async () => {
      if (!loaded.value) {
        await reload();
      }
      if (failed.value) {
        throw new Error('The shops could not be loaded');
      }
      return overviewOf({ id, label: props.label, translatedShopIds: props.translatedShopIds }, shown, shops.value, props.canSave);
    },
    path: (shopId) => `/emotions/${props.emotionId}/elements/${id}/translations/${shopId}`,
    read: (answer) => readTranslation(answer as ElementTranslation, shown, props.canSave),
    write: (changes) => translationBody(changes, shown),
    note: [t('elementTranslation.note'), left.value === '' ? '' : t('elementTranslation.left', { fields: left.value })].filter(Boolean).join(' '),
  };
});

/** In a sentence, so without the dash of language shops */
const names = computed(() => shops.value.filter(({ id }) => props.translatedShopIds.includes(id)).map((shop) => shopTitle(shop).replace(/^– /, '')));

function saved({ shopId, translated }: { shopId: number; translated: boolean }): void {
  if (props.elementId !== null) {
    emit('translated', { elementId: props.elementId, shopId, translated });
  }
}
</script>

<template>
  <!-- a shop alone needs no translation -->
  <div v-if="translation.shown.length > 0 && (!loaded || shops.length > 1)" class="mb-4">
    <p v-if="elementId === null" class="text-body-2 text-medium-emphasis"><v-icon :icon="mdiEarth" size="18" class="me-1" aria-hidden="true" />{{ t('elementTranslation.saveFirst') }}</p>
    <template v-else>
      <TranslationButton type="emotionelement" :record-id="elementId" :source="source" @saved="saved" />
      <p v-if="loaded" class="text-body-2 text-medium-emphasis">{{ names.length === 0 ? t('elementTranslation.none') : t('elementTranslation.shops', { shops: names.join(', ') }) }}</p>
    </template>
  </div>
</template>
