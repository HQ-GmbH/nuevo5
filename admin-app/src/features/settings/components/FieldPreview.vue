<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// What a setting looks like in the shop: header and footer of e-mails, colour of the captcha, product boxes.
import { mdiEyeOutline } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { FieldValue } from '../../../api/types/common';
import type { SettingsField } from '../../../api/types/settings';
import SandboxPreview from '../../../components/SandboxPreview.vue';
import { previewHtml, rgbColor } from '../settings';

const props = defineProps<{ field: SettingsField; value: FieldValue }>();
const { t } = useI18n();

const open = ref(false);
const color = computed(() => rgbColor(props.value));
const boxText = computed(() => {
  switch (props.value) {
    case 'basic':
      return t('settings.boxBasic');
    case 'minimal':
      return t('settings.boxMinimal');
    case 'image':
      return t('settings.boxImage');
    default:
      return null;
  }
});
</script>

<template>
  <div v-if="field.preview === 'html'" class="mb-4">
    <v-btn size="small" variant="text" :prepend-icon="mdiEyeOutline" :aria-expanded="open" @click="open = !open">{{ t('settings.previewHtml') }}</v-btn>
    <template v-if="open">
      <p class="text-body-2 text-medium-emphasis my-2">{{ t('settings.previewHtmlNote') }}</p>
      <SandboxPreview :html="previewHtml(String(value ?? ''))" :title="t('settings.previewHtmlFrame', { field: field.label })" :height="260" />
    </template>
  </div>
  <p v-else-if="field.preview === 'rgb' && color" class="text-body-2 mb-4">
    {{ t('settings.previewColor') }} <span class="sample" :style="{ color }">Ab3xK</span>
  </p>
  <figure v-else-if="field.preview === 'product-box' && boxText" class="box-preview mb-4" :aria-label="t('settings.boxLabel')">
    <div class="box" :class="`box--${value}`" aria-hidden="true">
      <span class="box__image" /><span class="box__line" />
      <template v-if="value === 'basic'"><span class="box__text" /><span class="box__text" /></template>
      <span class="box__price" />
      <span v-if="value === 'basic'" class="box__button" />
    </div>
    <figcaption class="text-body-2">{{ boxText }}</figcaption>
  </figure>
</template>

<style scoped>
.sample {
  display: inline-block;
  padding: 4px 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: #fff;
  color: #0f2524;
  font-size: 1.25rem;
  font-weight: 700;
  letter-spacing: 0.2em;
}
.box-preview {
  display: flex;
  align-items: center;
  gap: 16px;
  margin-inline: 0;
}
.box {
  display: flex;
  flex-direction: column;
  gap: 6px;
  width: 96px;
  height: 136px;
  padding: 8px;
  border: 1px solid rgba(var(--v-border-color), 0.4);
  border-radius: 4px;
}
.box > span {
  height: 6px;
  border-radius: 2px;
  background: rgba(var(--v-theme-on-surface), 0.25);
}
.box > .box__image {
  height: 44px;
  background: rgba(var(--v-theme-primary), 0.35);
}
.box--minimal > .box__image {
  height: 72px;
}
.box--image > .box__image {
  height: 92px;
}
.box > .box__line {
  background: rgba(var(--v-theme-on-surface), 0.55);
}
.box > .box__price {
  width: 50%;
  background: rgb(var(--v-theme-primary));
}
.box > .box__button {
  height: 14px;
  margin-top: auto;
  background: rgb(var(--v-theme-primary));
}
</style>
