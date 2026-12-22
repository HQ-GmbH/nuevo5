<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// What else changes with a new code, name or zone, before saving: to be checked, changed as well, unchanged. The focus is
// on "cancel" first, so Enter alone saves nothing.
import { computed, nextTick, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { returnFocus } from '../../focus';
import { groupConsequences } from './helpers';
import type { ConsequencesQuestion } from './record';

const props = defineProps<{ question: ConsequencesQuestion | null }>();
const { t } = useI18n();
/** Their only example is the code of the country itself */
const ABOUT_THE_RECORD = ['seller_country', 'leaves_eu', 'joins_eu'];
const id = useId();
const open = computed(() => props.question !== null);
returnFocus(open);
// The last question stays readable while the dialog closes
const shown = ref<ReturnType<typeof groupConsequences>>([]);
const cancelButton = ref<{ $el: HTMLElement } | null>(null);

watch(() => props.question, (question) => {
  if (question) {
    shown.value = groupConsequences(question.consequences);
    void nextTick(() => cancelButton.value?.$el.focus());
  }
}, { immediate: true });

function answer(confirmed: boolean): void {
  props.question?.answer(confirmed);
}
</script>

<template>
  <v-dialog :model-value="open" max-width="640" scrollable :aria-labelledby="`${id}-title`" :aria-describedby="`${id}-text`" @update:model-value="answer(false)">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2">{{ t('baseData.consequences.title') }}</v-card-title>
      <v-card-text>
        <p :id="`${id}-text`">{{ t('baseData.consequences.intro') }}</p>
        <section v-for="{ effect, items } in shown" :key="effect" class="mt-4">
          <h3 class="text-subtitle-1">{{ t(`baseData.consequences.effect.${effect}`) }}</h3>
          <ul class="ms-6">
            <li v-for="item in items" :key="item.type" class="mt-1">
              {{ t(`baseData.consequences.type.${item.type}`, item.count) }}
              <template v-if="item.examples.length > 0 && !ABOUT_THE_RECORD.includes(item.type)">{{ t('baseData.consequences.examples', { names: item.examples.join(', ') }) }}</template>
            </li>
          </ul>
        </section>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn ref="cancelButton" variant="text" @click="answer(false)">{{ t('confirm.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" @click="answer(true)">{{ t('baseData.consequences.confirm') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
