<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A zone: name, whether risk rules use it, its countries and tax rules.
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CountryArea } from '../../api/types/countries-currencies';
import { zoneName } from './helpers';
import { useRecord } from './record';
import RecordFrame from './RecordFrame.vue';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();

const edit = ref({ name: '', active: true });
const page = useRecord<CountryArea>({
  id: () => props.id,
  path: '/country-areas',
  route: 'country-area',
  list: 'country-areas',
  type: 'country-area',
  fill: (next) => {
    edit.value = { name: next?.name ?? '', active: next?.active ?? true };
  },
  body: () => ({ ...edit.value }),
  deleteText: () => t('countryAreas.deleteText'),
});
const { record, errors, canSave } = page;
</script>

<template>
  <RecordFrame
    :title="id ? (record ? zoneName(record.name) : t('countryAreas.one')) : t('countryAreas.create')"
    :existing="!!id"
    :page="page"
    :back="{ name: 'country-areas' }"
    :back-label="t('countryAreas.back')"
    :delete-label="record ? zoneName(record.name) : null"
  >
    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('countryAreas.baseTitle') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="edit.name" class="zone-field" :label="`${t('countryAreas.name')} *`" :hint="t('countryAreas.nameHint')" persistent-hint maxlength="255" :readonly="!canSave" :error-messages="errors('name')" />
        <v-switch v-model="edit.active" color="primary" class="mt-2" :label="t('countryAreas.activeLabel')" :hint="t('countryAreas.activeHint')" persistent-hint :readonly="!canSave" :error-messages="errors('active')" />
      </v-card-text>
    </v-card>

    <template v-if="record" #after>
      <v-card variant="outlined" class="mt-6">
        <v-card-title tag="h2" class="text-subtitle-1">{{ t('countryAreas.countries') }}</v-card-title>
        <v-card-text>
          <p v-if="record.countries.length === 0">{{ t('countryAreas.noCountries') }}</p>
          <ul v-else class="zone-countries ms-6">
            <li v-for="country in record.countries" :key="country.id">
              <router-link :to="{ name: 'country', params: { id: country.id } }">{{ country.name }}</router-link>
              <template v-if="!country.active"> ({{ t('baseData.inactive') }})</template>
            </li>
          </ul>
          <p class="mt-3 mb-0">{{ t('countryAreas.taxRuleCount', record.taxRuleCount) }}</p>
        </v-card-text>
      </v-card>
    </template>
  </RecordFrame>
</template>

<style scoped>
.zone-field {
  max-width: 420px;
}
.zone-countries {
  columns: 220px;
}
</style>
