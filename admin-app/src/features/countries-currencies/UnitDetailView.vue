<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A unit for content and base price, with an example as customers see it.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Unit } from '../../api/types/countries-currencies';
import TranslationButton from '../../components/TranslationButton.vue';
import { useShops } from '../../composables/useShops';
import { formatMoney, formatNumber } from '../../format';
import { useRecord } from './record';
import RecordFrame from './RecordFrame.vue';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const { shops } = useShops();

const edit = ref({ name: '', unit: '' });
const page = useRecord<Unit>({
  id: () => props.id,
  path: '/units',
  route: 'unit',
  list: 'units',
  type: 'unit',
  fill: (next) => {
    edit.value = { name: next?.name ?? '', unit: next?.unit ?? '' };
  },
  body: () => ({ ...edit.value }),
});
const { record, errors, canSave } = page;

const example = computed(() => t('units.example', {
  content: formatNumber(0.7, 1),
  name: edit.value.name.trim(),
  price: formatMoney(10, shops.value.find((shop) => shop.default)?.currency ?? 'EUR'),
}));
</script>

<template>
  <RecordFrame
    :title="id ? (record?.name ?? t('units.one')) : t('units.create')"
    :existing="!!id"
    :page="page"
    :back="{ name: 'units' }"
    :back-label="t('units.back')"
    :delete-label="record?.name ?? null"
  >
    <template #actions><TranslationButton v-if="record" type="unit" :record-id="record.id" /></template>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('units.baseTitle') }}</v-card-title>
      <v-card-text>
        <div class="d-flex flex-wrap ga-4">
          <v-text-field v-model="edit.name" class="unit-field" :label="`${t('units.name')} *`" :hint="t('units.nameHint')" persistent-hint maxlength="255" :readonly="!canSave" :error-messages="errors('name')" />
          <v-text-field v-model="edit.unit" class="unit-field" :label="`${t('units.unit')} *`" :hint="t('units.unitHint')" persistent-hint maxlength="255" :readonly="!canSave" :error-messages="errors('unit')" />
        </div>
        <p v-if="edit.name.trim() !== ''" class="mt-3 mb-0" role="status">{{ example }}</p>
        <p v-if="record" class="mt-3 mb-0">{{ t('units.articleCount', { count: formatNumber(record.articleCount, 0) }, record.articleCount) }}</p>
      </v-card-text>
    </v-card>
  </RecordFrame>
</template>

<style scoped>
.unit-field {
  flex: 1 1 260px;
  max-width: 420px;
}
</style>
