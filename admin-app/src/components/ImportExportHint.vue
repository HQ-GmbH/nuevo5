<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Info icon with a short help text next to a field of the article import and export. Opens on hover, on keyboard
// focus and on click or tap; Escape closes it. The button names the field, the text is read when it opens
// (role="note" in a live region), so the help is reachable without a mouse.
import { mdiInformationOutline } from '@mdi/js';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

defineProps<{
  /** Name of the field, for the button ("Help: …") */
  label: string;
  text: string;
}>();

const { t } = useI18n();
const open = ref(false);
</script>

<template>
  <v-menu v-model="open" :close-on-content-click="false" open-on-hover open-on-focus location="top" max-width="360">
    <template #activator="{ props: activator }">
      <v-btn
        v-bind="activator"
        :icon="mdiInformationOutline"
        :aria-label="t('importExport.help', { label })"
        size="x-small"
        variant="text"
        density="comfortable"
        class="import-export-hint"
        @keydown.esc="open = false"
      />
    </template>
    <v-card max-width="360" elevation="4">
      <v-card-text class="text-body-2" role="note" aria-live="polite">{{ text }}</v-card-text>
    </v-card>
  </v-menu>
</template>

<style scoped>
.import-export-hint {
  vertical-align: middle;
}
</style>
