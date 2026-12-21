<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Fields of an address of a customer (C3a2, C3a3) or an order (C3b4), shown according to the basic settings of the shop.
import { computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { AddressFormOptions } from '../../api/types/customers';
import type { AddressEdit } from './customers';

const props = withDefaults(defineProps<{ options: AddressFormOptions; errors: Record<string, string>; withVatId?: boolean }>(), { withVatId: true });
const address = defineModel<AddressEdit>({ required: true });
const { t, te } = useI18n();

const salutationItems = computed(() => props.options.salutations.map((item) => ({ title: item.label, value: item.value })));
const countryItems = computed(() => props.options.countries.map((country) => ({ title: country.active ? country.name : `${country.name} (${t('customer.inactive')})`, value: country.id })));
const country = computed(() => props.options.countries.find((item) => item.id === address.value.countryId) ?? null);
const stateItems = computed(() => (country.value?.states ?? []).map((state) => ({ title: state.name, value: state.id })));
const settings = computed(() => props.options.settings);

function errorText(name: string): string[] {
  const code = props.errors[name];
  if (!code) {
    return [];
  }
  return [te(`customer.error.${code}`) ? t(`customer.error.${code}`, { min: settings.value.minPasswordLength }) : t('form.error.invalid')];
}

watch(() => address.value.countryId, (id, previous) => {
  if (previous !== undefined && id !== previous) {
    address.value.stateId = null;
  }
});
</script>

<template>
  <v-row density="compact">
    <v-col cols="12" :md="withVatId ? 4 : 6"><v-text-field v-model="address.company" :label="t('customers.company')" :error-messages="errorText('company')" /></v-col>
    <v-col cols="12" :md="withVatId ? 4 : 6"><v-text-field v-model="address.department" :label="t('customer.department')" :error-messages="errorText('department')" /></v-col>
    <v-col v-if="withVatId" cols="12" md="4"><v-text-field v-model="address.vatId" :label="t('customer.vatId')" :error-messages="errorText('vatId')" /></v-col>
    <v-col cols="12" md="4"><v-select v-model="address.salutation" :items="salutationItems" :label="t('customers.salutation')" :clearable="!settings.salutationRequired" :error-messages="errorText('salutation')" /></v-col>
    <v-col cols="12" md="8"><v-text-field v-model="address.title" :label="t('customers.title')" :error-messages="errorText('title')" /></v-col>
    <v-col cols="12" md="6"><v-text-field v-model="address.firstname" :label="t('customers.firstname')" :error-messages="errorText('firstname')" /></v-col>
    <v-col cols="12" md="6"><v-text-field v-model="address.lastname" :label="t('customers.lastname')" :error-messages="errorText('lastname')" /></v-col>
    <v-col cols="12"><v-text-field v-model="address.street" :label="t('customer.street')" :error-messages="errorText('street')" /></v-col>
    <v-col v-if="settings.showAdditionalAddressLine1" cols="12" md="6"><v-text-field v-model="address.additionalAddressLine1" :label="t('customer.additionalAddressLine1')" :error-messages="errorText('additionalAddressLine1')" /></v-col>
    <v-col v-if="settings.showAdditionalAddressLine2" cols="12" md="6"><v-text-field v-model="address.additionalAddressLine2" :label="t('customer.additionalAddressLine2')" :error-messages="errorText('additionalAddressLine2')" /></v-col>
    <v-col cols="12" md="4"><v-text-field v-model="address.zipcode" :label="t('customers.zipcode')" :error-messages="errorText('zipcode')" /></v-col>
    <v-col cols="12" md="8"><v-text-field v-model="address.city" :label="t('customers.city')" :error-messages="errorText('city')" /></v-col>
    <v-col cols="12" md="6"><v-autocomplete v-model="address.countryId" :items="countryItems" :label="t('customers.country')" :error-messages="errorText('countryId')" /></v-col>
    <v-col v-if="stateItems.length > 0" cols="12" md="6"><v-select v-model="address.stateId" :items="stateItems" :label="t('customer.state')" :clearable="!country?.stateRequired" :error-messages="errorText('stateId')" /></v-col>
    <v-col v-if="settings.showPhone" cols="12" md="6"><v-text-field v-model="address.phone" :label="t('customer.phone')" :error-messages="errorText('phone')" /></v-col>
  </v-row>
</template>
