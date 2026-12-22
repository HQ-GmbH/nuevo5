<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// The colours on a small sketch of a shop page: an impression while choosing, not the real page
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ colors: Record<string, string> }>();
const { t } = useI18n();

const color = (name: string, fallback: string): string => props.colors[name] ?? fallback;
const page = computed(() => ({ backgroundColor: color('body-bg', '#FFFFFF'), color: color('text-color', '#333333') }));
const primary = computed(() => ({ backgroundColor: color('btn-primary-bottom-bg', color('brand-primary', '#333333')), color: color('btn-primary-text-color', '#FFFFFF') }));
const secondary = computed(() => ({ backgroundColor: color('btn-default-bottom-bg', '#FFFFFF'), color: color('btn-default-text-color', color('text-color', '#333333')), borderColor: color('btn-default-border-color', '#CCCCCC') }));
const panel = computed(() => ({ backgroundColor: color('panel-bg', '#FFFFFF'), borderColor: color('panel-border', color('border-color', '#CCCCCC')) }));
const heading = computed(() => ({ backgroundColor: color('panel-header-bg', color('panel-bg', '#FFFFFF')), color: color('panel-header-color', color('text-color', '#333333')) }));
</script>

<template>
  <figure class="sketch" :aria-label="t('themes.sketch.title')">
    <div class="page" :style="page" aria-hidden="true">
      <div class="bar" :style="{ backgroundColor: color('brand-primary', '#333333') }" />
      <div class="panel" :style="panel">
        <div class="heading" :style="heading">{{ t('themes.sketch.heading') }}</div>
        <p>{{ t('themes.sketch.text') }} <span class="link" :style="{ color: color('link-color', '#333333') }">{{ t('themes.sketch.link') }}</span></p>
        <span class="button" :style="secondary">{{ t('themes.sketch.secondary') }}</span>
        <span class="button" :style="primary">{{ t('themes.sketch.primary') }}</span>
      </div>
    </div>
    <figcaption class="text-body-2 mt-2">{{ t('themes.sketch.note') }}</figcaption>
  </figure>
</template>

<style scoped>
.sketch {
  max-width: 420px;
  margin: 0;
}
.page {
  padding: 0 16px 16px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.3);
  border-radius: 4px;
  overflow: hidden;
}
.bar {
  height: 10px;
  margin: 0 -16px 16px;
}
.panel {
  padding: 0 12px 12px;
  border: 1px solid;
}
.heading {
  margin: 0 -12px 8px;
  padding: 8px 12px;
  font-weight: 700;
}
.link {
  text-decoration: underline;
}
.button {
  display: inline-block;
  margin: 8px 8px 0 0;
  padding: 6px 14px;
  border: 1px solid transparent;
}
</style>
