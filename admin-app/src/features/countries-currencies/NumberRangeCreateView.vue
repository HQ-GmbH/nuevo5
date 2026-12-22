<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A new number range, for own document types and plugins; opened with a name for a range that documents miss.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import type { NumberRange } from '../../api/types/countries-currencies';
import { toNumber } from './helpers';
import { useRecord } from './record';
import RecordFrame from './RecordFrame.vue';

const { t } = useI18n();
const { query } = useRoute();
const given = (key: string): string => (typeof query[key] === 'string' ? query[key] : '');

const edit = ref({ name: '', description: '', number: 0 as number | string | null });
const page = useRecord<NumberRange>({
  id: () => undefined,
  path: '/number-ranges',
  route: 'number-range',
  list: 'number-ranges',
  type: 'number-range',
  fill: (next) => {
    edit.value = { name: next?.name ?? '', description: next?.description ?? '', number: next?.number ?? 0 };
  },
  body: () => ({ ...edit.value, number: toNumber(edit.value.number) }),
});
const { errors } = page;
// After the empty state is remembered, so that a suggestion can be saved at once
edit.value.name = given('name');
edit.value.description = given('description');
const next = computed(() => {
  const number = toNumber(edit.value.number);

  return number !== null && Number.isInteger(number) && number >= 0 ? number + 1 : null;
});
</script>

<template>
  <RecordFrame :title="t('numberRanges.create')" :existing="false" :page="page" :back="{ name: 'number-ranges' }" :back-label="t('numberRanges.back')" :delete-label="null">
    <v-card variant="outlined" class="mb-4">
      <v-card-text>
        <p v-if="given('name') === ''">{{ t('numberRanges.createText') }}</p>
        <v-text-field v-model="edit.description" class="range-field mb-3" :label="`${t('numberRanges.description')} *`" :hint="t('numberRanges.descriptionHint')" persistent-hint maxlength="255" :error-messages="errors('description')" />
        <v-text-field v-model="edit.name" class="range-field mb-3" :label="`${t('numberRanges.name')} *`" :hint="t('numberRanges.nameHint')" persistent-hint maxlength="25" autocapitalize="none" :error-messages="errors('name')" />
        <v-text-field v-model="edit.number" class="range-field" type="number" min="0" step="1" :label="`${t('numberRanges.newNumber')} *`" :hint="t('numberRanges.startHint')" persistent-hint :error-messages="errors('number')" />
        <p v-if="next !== null" class="mt-3 mb-0" role="status">{{ t('numberRanges.nextWillBe', { next }) }}</p>
      </v-card-text>
    </v-card>
  </RecordFrame>
</template>

<style scoped>
.range-field {
  max-width: 480px;
}
</style>
