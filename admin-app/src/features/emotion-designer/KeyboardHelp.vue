<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Keys of the grid (keyboard.ts) in words
import { useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { returnFocus } from '../../focus';

const open = defineModel<boolean>('open', { required: true });
const { t } = useI18n();
returnFocus(open);
const id = useId();
const focusClose = (): void => document.getElementById(`${id}-close`)?.focus();
const KEYS = ['arrows', 'ends', 'space', 'arrowsMoving', 'shiftArrows', 'escape', 'enter', 'delete', 'duplicate', 'undo', 'save'] as const;
</script>

<template>
  <v-dialog content-class="designer-dialog" v-model="open" max-width="640" scrollable :aria-labelledby="`${id}-title`" @after-enter="focusClose">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('designer.keys.title') }}</v-card-title>
      <v-card-text tabindex="0">
        <dl class="keys">
          <template v-for="key in KEYS" :key="key">
            <dt>{{ t(`designer.keys.${key}.key`) }}</dt>
            <dd>{{ t(`designer.keys.${key}.text`) }}</dd>
          </template>
        </dl>
        <p class="mt-4">{{ t('designer.keys.also') }}</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn :id="`${id}-close`" @click="open = false">{{ t('confirm.close') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.keys {
  display: grid;
  grid-template-columns: minmax(120px, auto) 1fr;
  gap: 8px 16px;
}
.keys dt {
  font-weight: 500;
}
.keys dd {
  margin: 0;
}
</style>
