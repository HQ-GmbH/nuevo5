<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// The other way: updates by hand, first in a copy of the shop (docs/backend/software-updates.md). Text only, nothing is
// started here.
import { useI18n } from 'vue-i18n';

defineProps<{ open: boolean }>();

const STEPS = ['backup', 'copy', 'update', 'check', 'shop'] as const;

const { t } = useI18n();
</script>

<template>
  <v-card variant="outlined" class="mb-4">
    <v-card-text>
      <details :open="open">
        <summary><h2 class="d-inline">{{ t('softwareUpdates.manual.title') }}</h2></summary>
        <p class="mt-3">{{ t('softwareUpdates.manual.text') }}</p>
        <ol class="steps">
          <li v-for="step in STEPS" :key="step"><strong>{{ t(`softwareUpdates.manual.${step}.title`) }}</strong><br>{{ t(`softwareUpdates.manual.${step}.text`) }}</li>
        </ol>
      </details>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.steps {
  padding-inline-start: 1.5rem;
  overflow-wrap: anywhere;
}
.steps li + li {
  margin-top: 12px;
}
</style>
