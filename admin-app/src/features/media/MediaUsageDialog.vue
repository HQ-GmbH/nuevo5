<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Question before something happens to media that are in use: which ones, where, and what the user can do. The first
// focus is on "cancel".
import { nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { UsedMedium } from '../../api/types/media';
import { returnFocus } from '../../focus';
import MediaUsageList from './MediaUsageList.vue';

defineProps<{
  title: string;
  text: string;
  items: readonly UsedMedium[];
  choices: ReadonlyArray<{ value: string; label: string; danger?: boolean }>;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ choose: [value: string] }>();
const { t } = useI18n();
returnFocus(open);

const SHOWN = 20;
const cancelButton = ref<{ $el: HTMLElement } | null>(null);

function focusCancel(): void {
  void nextTick(() => cancelButton.value?.$el.focus());
}

function choose(value: string): void {
  open.value = false;
  emit('choose', value);
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable role="alertdialog" :aria-label="title" @after-enter="focusCancel">
    <v-card>
      <v-card-title tag="h2" class="text-wrap">{{ title }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ text }}</p>
        <section v-for="item in items.slice(0, SHOWN)" :key="item.mediaId" class="mb-3">
          <h3 class="text-subtitle-2 mb-1 mt-0">{{ item.name }}</h3>
          <MediaUsageList :usages="item.usages" />
        </section>
        <p v-if="items.length > SHOWN">{{ t('usage.more', { n: items.length - SHOWN }) }}</p>
      </v-card-text>
      <v-card-actions class="flex-wrap">
        <v-spacer />
        <v-btn ref="cancelButton" @click="open = false">{{ t('mediaManager.cancel') }}</v-btn>
        <v-btn v-for="choice in choices" :key="choice.value" :color="choice.danger ? 'error' : 'primary'" :variant="choice.danger ? 'text' : 'flat'" @click="choose(choice.value)">{{ choice.label }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
