<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Why a newsletter cannot be created from its texts, in plain words.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { TemplateError } from '../../api/client';

const props = defineProps<{ error: TemplateError }>();
const { t, te } = useI18n();

const field = computed(() => (te(`newsletters.field.${props.error.field}`) ? t(`newsletters.field.${props.error.field}`) : t('newsletters.textError.unknownField')));
</script>

<template>
  <v-alert type="warning" variant="tonal" density="compact" role="alert" :title="t('newsletters.textError.title')">
    <p>{{ t(`newsletters.textError.${error.code}`, { field }) }} <template v-if="error.line !== null">{{ t('newsletters.textError.line', { line: error.line }) }}</template></p>
    <p class="text-body-2 message">{{ error.message }}</p>
    <slot />
  </v-alert>
</template>

<style scoped>
.message {
  overflow-wrap: anywhere;
}
</style>
