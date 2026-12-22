<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// What applies after a change of a shop, before it is saved. What can make the shop or the backend unreachable stands
// first, in a warning. The focus is on "cancel", so Enter alone saves nothing.
import { computed, nextTick, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ShopConsequence } from '../../api/types/shops';
import { returnFocus } from '../../focus';
import { consequenceText, sortConsequences } from './shopForm';

const props = defineProps<{ question: { consequences: ShopConsequence[]; answer: (confirmed: boolean) => void } | null }>();
const { t } = useI18n();
const id = useId();
const open = computed(() => props.question !== null);
returnFocus(open);
// The last question stays readable while the dialog closes
const shown = ref(sortConsequences([]));
const cancelButton = ref<{ $el: HTMLElement } | null>(null);

watch(() => props.question, (question) => {
  if (question) {
    shown.value = sortConsequences(question.consequences);
    void nextTick(() => cancelButton.value?.$el.focus());
  }
}, { immediate: true });

function answer(confirmed: boolean): void {
  props.question?.answer(confirmed);
}
const stillActive = (item: ShopConsequence): boolean => item.type === 'deactivated' && item.names.length > 0;
</script>

<template>
  <!-- persistent: while the dialog opens, a click on its buttons goes to the page behind and would cancel unnoticed -->
  <v-dialog :model-value="open" persistent max-width="680" scrollable :aria-labelledby="`${id}-title`" :aria-describedby="`${id}-text`" @update:model-value="answer(false)">
    <v-card @keydown.esc.stop="answer(false)">
      <v-card-title :id="`${id}-title`" tag="h2">{{ t('shopForm.consequences.title') }}</v-card-title>
      <v-card-text :id="`${id}-text`">
        <v-alert v-if="shown.critical.length > 0" type="warning" variant="tonal" class="mb-4">
          <h3 class="text-subtitle-1">{{ t('shopForm.consequences.critical') }}</h3>
          <ul class="ms-4 my-2">
            <li v-for="item in shown.critical" :key="item.type" class="mt-1">
              {{ t(...consequenceText(item)) }}
              <template v-if="stillActive(item)">{{ t('shopForm.consequence.deactivated_language_shops', { names: item.names.join(', ') }) }}</template>
            </li>
          </ul>
          <p class="mb-0">{{ t('shopForm.consequences.criticalText') }}</p>
        </v-alert>
        <template v-if="shown.other.length > 0">
          <h3 v-if="shown.critical.length > 0" class="text-subtitle-1">{{ t('shopForm.consequences.other') }}</h3>
          <ul class="ms-6">
            <li v-for="item in shown.other" :key="item.type" class="mt-1">{{ t(...consequenceText(item)) }}</li>
          </ul>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn ref="cancelButton" variant="text" @click="answer(false)">{{ t('confirm.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" @click="answer(true)">{{ t('shopForm.consequences.confirm') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
