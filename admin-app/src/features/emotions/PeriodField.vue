<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Start or end of the period: a day and, if wanted, a time.
import { useI18n } from 'vue-i18n';
import type { TimeEdit } from './emotions';

defineProps<{ label: string; errorMessages: string[]; readonly?: boolean }>();
const value = defineModel<TimeEdit>({ required: true });
const { t } = useI18n();
</script>

<template>
  <fieldset class="period">
    <legend class="font-weight-medium mb-1">{{ label }}</legend>
    <div class="d-flex flex-wrap ga-3">
      <v-text-field :model-value="value.date" type="date" :label="t('emotions.settings.date')" :readonly="readonly" :clearable="!readonly" hide-details="auto" :error-messages="errorMessages" class="period__date" @update:model-value="(date: string | null) => { value = { ...value, date: date ?? '' }; }" />
      <v-text-field :model-value="value.time" type="time" :label="t('emotions.settings.clock')" :readonly="readonly" :clearable="!readonly" hide-details="auto" class="period__time" @update:model-value="(time: string | null) => { value = { ...value, time: time ?? '' }; }" />
    </div>
  </fieldset>
</template>

<style scoped>
.period {
  min-width: 0;
  border: 0;
}
.period__date {
  flex: 1 1 170px;
}
.period__time {
  flex: 1 1 130px;
}
</style>
