<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Below the grid or the table of the designer: what the shop fills itself, and the way to its settings.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Emotion } from '../../api/types/emotions';
import AutofillResult from './AutofillResult.vue';
import type { GridAutofill } from './useGridAutofill';
import { useSourceNames } from './useSourceNames';

const props = defineProps<{ emotion: Emotion; filling: GridAutofill; display: 'grid' | 'table' }>();
const { t } = useI18n();
const sources = computed(() => props.emotion.autofill?.sources ?? []);
const names = useSourceNames(() => sources.value);
</script>

<template>
  <section class="mt-4" aria-labelledby="designer-autofill">
    <h2 id="designer-autofill" class="mb-2">{{ t('autofill.designer.title') }}</h2>
    <p class="mb-2">{{ t(`autofill.designer.${display}`) }}</p>
    <AutofillResult :filling="filling" :settings="emotion.settings" :sources="sources" :names="names" in-designer />
    <router-link :to="{ name: 'emotion-autofill', params: { id: String(emotion.id) } }">{{ t('autofill.designer.change') }}</router-link>
  </section>
</template>
