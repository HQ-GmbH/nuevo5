<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Preview of foreign HTML (mails, newsletters, documents) in a frame that may do nothing: no scripts, no forms, no
// links, no access to the page (empty sandbox). The HTML never becomes part of the page. Pictures and styles of other
// hosts are blocked by the Content-Security-Policy; the preview says so. Texts: i18n/shared.ts.
import { mdiCellphone, mdiMonitor } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { hasExternalContent, previewDocument } from '../preview';

const props = withDefaults(defineProps<{
  html: string;
  /** Name of the frame for screen readers, e.g. "Preview of the mail" */
  title: string;
  /** Height in pixels */
  height?: number;
  /** Offers the width of a phone */
  devices?: boolean;
  /**
   * HTML rendered by the shop itself with a theme: its fonts load only if the frame keeps the origin of the shop.
   * Scripts, forms and links stay forbidden. Not for HTML from outside, e.g. mails.
   */
  shopAssets?: boolean;
}>(), { height: 480, devices: true });
const { t } = useI18n();

const device = ref<'desktop' | 'mobile'>('desktop');
const nonce = document.querySelector<HTMLMetaElement>('meta[name="csp-nonce"]')?.content || null;
const content = computed(() => previewDocument(props.html, nonce));
const external = computed(() => hasExternalContent(props.html, window.location.origin));
</script>

<template>
  <div class="sandbox-preview">
    <div v-if="devices" class="mb-2">
      <v-btn-toggle v-model="device" mandatory density="compact" variant="outlined" :aria-label="t('preview.width')">
        <v-btn value="desktop" :prepend-icon="mdiMonitor">{{ t('preview.desktop') }}</v-btn>
        <v-btn value="mobile" :prepend-icon="mdiCellphone">{{ t('preview.mobile') }}</v-btn>
      </v-btn-toggle>
    </div>
    <p v-if="external" class="text-body-2 mb-2">{{ t('preview.external') }}</p>
    <div class="sandbox-preview__stage">
      <iframe :sandbox="shopAssets ? 'allow-same-origin' : ''" referrerpolicy="no-referrer" :srcdoc="content" :title="title" class="sandbox-preview__frame" :class="{ 'sandbox-preview__frame--mobile': devices && device === 'mobile' }" :style="{ height: `${height}px` }" />
    </div>
  </div>
</template>

<style scoped>
.sandbox-preview__stage {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  background: rgba(var(--v-theme-on-surface), 0.05);
  text-align: center;
}
.sandbox-preview__frame {
  display: block;
  width: 100%;
  margin-inline: auto;
  border: 0;
  background: #fff;
}
.sandbox-preview__frame--mobile {
  width: 375px;
  max-width: 100%;
}
</style>
