<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A country: name and codes, selling, tax, states with the question for them when registering, free text fields. The
// states have pages of their own on the server, so saving the country does not touch them.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Country, CountryState } from '../../api/types/countries-currencies';
import type { FieldValue } from '../../api/types/common';
import AttributeForm from '../../components/AttributeForm.vue';
import EntityField from '../../components/EntityField.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useSessionStore } from '../../stores/session';
import CountryStates from './CountryStates.vue';
import { standardName, toNumber } from './helpers';
import { useRecord } from './record';
import RecordFrame from './RecordFrame.vue';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const session = useSessionStore();

type StateMode = 'hidden' | 'optional' | 'required';
const STATE_MODES: StateMode[] = ['hidden', 'optional', 'required'];

function editOf(source: Country | null) {
  return {
    name: source?.name ?? '',
    isoName: source?.isoName ?? '',
    iso: source?.iso ?? '',
    iso3: source?.iso3 ?? '',
    areaId: source?.areaId ?? null,
    position: (source?.position ?? 0) as number | string | null,
    description: source?.description ?? '',
    active: source?.active ?? true,
    allowShipping: source?.allowShipping ?? true,
    taxFree: source?.taxFree ?? false,
    taxFreeUstId: source?.taxFreeUstId ?? false,
    stateMode: (source?.forceStateInRegistration ? 'required' : source?.displayStateInRegistration ? 'optional' : 'hidden') as StateMode,
  };
}

const edit = ref(editOf(null));
const attributes = ref<Record<string, FieldValue>>({});
const states = ref<CountryState[]>([]);

const page = useRecord<Country>({
  id: () => props.id,
  path: '/countries',
  route: 'country',
  list: 'countries',
  type: 'country',
  fill: (next) => {
    edit.value = editOf(next);
    attributes.value = { ...next?.attributes };
    states.value = next?.states ?? [];
  },
  body: () => {
    const { stateMode, position, ...fields } = edit.value;

    return {
      ...fields,
      position: toNumber(position) ?? 0,
      displayStateInRegistration: stateMode !== 'hidden',
      forceStateInRegistration: stateMode === 'required',
      attributes: attributes.value,
    };
  },
  deleteText: () => t('countries.deleteText'),
});
const { record, errors, canSave } = page;

const codeName = computed(() => (edit.value.iso.length === 2 ? standardName('region', edit.value.iso) : null));
const isoHint = computed(() => (codeName.value ? `${t('countries.isoHint')} ${t('countries.codeName', { name: codeName.value })}` : t('countries.isoHint')));
const unknownCode = computed(() => /^[A-Z]{2}$/.test(edit.value.iso) && codeName.value === null);
const activeStates = computed(() => states.value.filter((state) => state.active).length);

/** Only the states: unsaved input of the country stays */
async function reloadStates(): Promise<void> {
  if (record.value) {
    states.value = (await session.api().get<Country>(`/countries/${record.value.id}`)).states;
  }
}
</script>

<template>
  <RecordFrame
    :title="id ? (record?.name ?? t('countries.one')) : t('countries.create')"
    :existing="!!id"
    :page="page"
    :back="{ name: 'countries' }"
    :back-label="t('countries.back')"
    :delete-label="record?.name ?? null"
  >
    <template #actions><TranslationButton v-if="record" type="country" :record-id="record.id" /></template>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('countries.baseTitle') }}</v-card-title>
      <v-card-text class="d-flex flex-wrap ga-4">
        <div class="country-field">
          <v-text-field v-model="edit.name" :label="`${t('countries.name')} *`" :hint="t('countries.nameHint')" persistent-hint maxlength="255" :readonly="!canSave" :error-messages="errors('name')" />
          <v-btn v-if="canSave && codeName && codeName !== edit.name" variant="text" size="small" @click="edit.name = codeName">{{ t('baseData.useStandardName', { name: codeName }) }}</v-btn>
        </div>
        <v-text-field v-model="edit.iso" class="country-field" :label="`${t('countries.iso')} *`" :hint="isoHint" persistent-hint maxlength="2" autocapitalize="characters" :readonly="!canSave" :error-messages="errors('iso')" :messages="unknownCode ? [t('countries.codeUnknown')] : undefined" />
        <v-text-field v-model="edit.iso3" class="country-field" :label="`${t('countries.iso3')} *`" :hint="t('countries.iso3Hint')" persistent-hint maxlength="3" autocapitalize="characters" :readonly="!canSave" :error-messages="errors('iso3')" />
        <v-text-field v-model="edit.isoName" class="country-field" :label="t('countries.isoName')" :hint="t('countries.isoNameHint')" persistent-hint maxlength="70" :readonly="!canSave" :error-messages="errors('isoName')" />
        <EntityField v-model="edit.areaId" class="country-field" type="country-area" :label="`${t('countries.area')} *`" :hint="t('countries.areaHint')" :readonly="!canSave" :error-messages="errors('areaId')" />
        <v-text-field v-model="edit.position" class="country-field" type="number" step="1" :label="t('baseData.position')" :hint="t('baseData.positionHint')" persistent-hint :readonly="!canSave" :error-messages="errors('position')" />
        <v-textarea v-model="edit.description" class="country-wide" rows="2" auto-grow :label="t('countries.description')" :hint="t('countries.descriptionHint')" persistent-hint maxlength="10000" :readonly="!canSave" :error-messages="errors('description')" />
      </v-card-text>
    </v-card>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('countries.salesTitle') }}</v-card-title>
      <v-card-text>
        <v-switch v-model="edit.active" color="primary" :label="t('countries.activeLabel')" :hint="t('countries.activeHint')" persistent-hint :readonly="!canSave" :error-messages="errors('active')" />
        <v-switch v-model="edit.allowShipping" color="primary" :label="t('countries.allowShipping')" :hint="t('countries.allowShippingHint')" persistent-hint :readonly="!canSave" :error-messages="errors('allowShipping')" />
        <template v-if="record">
          <v-alert v-if="edit.active && edit.allowShipping && record.usage.shippingMethods === 0" type="warning" variant="tonal" density="compact" class="mt-3">{{ t('countries.noShippingMethod') }}</v-alert>
          <p v-else class="mt-3 mb-0">{{ t('countries.shippingMethods', record.usage.shippingMethods) }}</p>
          <p v-if="record.usage.paymentMethods > 0" class="mt-1 mb-0">{{ t('countries.paymentMethods', record.usage.paymentMethods) }}</p>
        </template>
        <p v-else class="mt-3 mb-0">{{ t('countries.noShippingMethod') }}</p>
      </v-card-text>
    </v-card>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('countries.taxTitle') }}</v-card-title>
      <v-card-text>
        <v-switch v-model="edit.taxFree" color="primary" :label="t('countries.taxFree')" :hint="t('countries.taxFreeHint')" persistent-hint :readonly="!canSave" :error-messages="errors('taxFree')" />
        <v-switch v-model="edit.taxFreeUstId" color="primary" :label="t('countries.taxFreeUstId')" :hint="t('countries.taxFreeUstIdHint')" persistent-hint :readonly="!canSave" :error-messages="errors('taxFreeUstId')" />
        <p v-if="edit.taxFree && edit.taxFreeUstId" class="mt-2 mb-0" role="status">{{ t('countries.taxFreeBoth') }}</p>
        <p v-if="record" class="mt-3 mb-0">
          {{ t(record.euMember ? 'countries.euMember' : 'countries.notEuMember') }}
          {{ t('countries.taxRules', record.usage.taxRules) }}
          <router-link :to="{ name: 'taxes' }">{{ t('countries.toTaxes') }}</router-link>
        </p>
      </v-card-text>
    </v-card>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('countries.stateMode') }}</v-card-title>
      <v-card-text>
        <v-radio-group v-model="edit.stateMode" :aria-label="t('countries.stateMode')" :readonly="!canSave" :error-messages="[...errors('displayStateInRegistration'), ...errors('forceStateInRegistration')]" hide-details="auto">
          <v-radio v-for="mode in STATE_MODES" :key="mode" :value="mode" :label="t(`countries.stateModes.${mode}`)" :disabled="mode === 'required' && activeStates === 0 && edit.stateMode !== 'required'" />
        </v-radio-group>
        <p v-if="activeStates === 0" class="mt-2 mb-0" role="status">{{ t(edit.stateMode === 'hidden' ? 'countries.stateModeNoStates' : 'countries.stateMissing') }}</p>
      </v-card-text>
    </v-card>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('baseData.attributes') }}</v-card-title>
      <v-card-text>
        <AttributeForm v-model="attributes" table="s_core_countries_attributes" :errors="page.attributeErrors.value" :readonly="!canSave" />
      </v-card-text>
    </v-card>

    <template #after>
      <CountryStates v-if="record" :country-id="record.id" :states="states" @changed="reloadStates" />
      <p v-else class="mt-6">{{ t('countries.statesLater') }}</p>
    </template>
  </RecordFrame>
</template>

<style scoped>
.country-field {
  flex: 1 1 260px;
  max-width: 420px;
}
.country-wide {
  flex: 1 1 100%;
  max-width: 860px;
}
</style>
