<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Updates by hand, first in a copy of the shop (docs/backend/software-updates.md). Text only, nothing is started here.
import { useI18n } from 'vue-i18n';

const STEPS = ['backup', 'copy', 'update', 'check', 'shop'] as const;

const { t } = useI18n();
</script>

<template>
  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('softwareUpdates.manual.title') }}</v-card-title>
    <v-card-text>
      <p>{{ t('softwareUpdates.manual.text') }}</p>
      <ol class="steps">
        <li v-for="step in STEPS" :key="step"><strong>{{ t(`softwareUpdates.manual.${step}.title`) }}</strong><br>{{ t(`softwareUpdates.manual.${step}.text`) }}</li>
      </ol>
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
