<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// States of a country. Each is saved on its own and keeps its id, on which addresses, orders and tax rules depend.
import { mdiDelete, mdiPencil } from '@mdi/js';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CountryState } from '../../api/types/countries-currencies';
import TranslationButton from '../../components/TranslationButton.vue';
import { useDelete } from '../../composables/useDelete';
import { useSessionStore } from '../../stores/session';
import CountryStateDialog from './CountryStateDialog.vue';
import { moduleProblemKey } from './helpers';

const props = defineProps<{ countryId: number; states: readonly CountryState[] }>();
const emit = defineEmits<{ changed: [] }>();
const { t } = useI18n();
const session = useSessionStore();

const dialog = ref(false);
const editing = ref<CountryState | null>(null);

function edit(state: CountryState | null): void {
  editing.value = state;
  dialog.value = true;
}

function saved(): void {
  dialog.value = false;
  emit('changed');
}

const remover = useDelete({
  type: 'country-state',
  path: (id) => `/countries/${props.countryId}/states/${id}`,
  text: () => t('countries.deleteStateText'),
  problemKey: moduleProblemKey,
  done: () => {
    document.getElementById('country-add-state')?.focus();
    emit('changed');
  },
});
</script>

<template>
  <v-card variant="outlined" class="mt-6">
    <v-card-title tag="h2" class="text-subtitle-1">{{ t('countries.statesTitle') }}</v-card-title>
    <v-card-text>
      <p>{{ t('countries.statesText') }}</p>
      <v-alert v-if="remover.error.value" type="error" variant="tonal" density="compact" role="alert" class="mb-3">{{ remover.error.value }}</v-alert>
      <p v-if="states.length === 0">{{ t('countries.noStates') }}</p>
      <v-table v-else density="compact">
        <caption class="d-sr-only">{{ t('countries.statesTitle') }}</caption>
        <thead>
          <tr>
            <th scope="col">{{ t('countries.stateName') }}</th>
            <th scope="col">{{ t('countries.stateCode') }}</th>
            <th scope="col" class="text-end">{{ t('baseData.position') }}</th>
            <th scope="col">{{ t('countries.state') }}</th>
            <th scope="col" class="position-relative"><span class="d-sr-only">{{ t('baseData.actions') }}</span></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="state in states" :key="state.id">
            <td>{{ state.name }}</td>
            <td>{{ state.shortCode }}</td>
            <td class="text-end">{{ state.position }}</td>
            <td>{{ t(state.active ? 'baseData.active' : 'baseData.inactive') }}</td>
            <td class="text-end text-no-wrap">
              <TranslationButton type="country-state" :record-id="state.id" field="name" :label="state.name" />
              <template v-if="session.can('config', 'update')">
                <v-btn :icon="mdiPencil" size="small" variant="text" :aria-label="t('countries.editState', { name: state.name })" @click="edit(state)" />
                <v-btn :icon="mdiDelete" size="small" variant="text" :aria-label="t('countries.deleteState', { name: state.name })" :disabled="remover.busy.value" @click="remover.remove(state.id, state.name)" />
              </template>
            </td>
          </tr>
        </tbody>
      </v-table>
      <v-btn v-if="session.can('config', 'update')" id="country-add-state" variant="tonal" size="small" class="mt-3" @click="edit(null)">{{ t('countries.addState') }}</v-btn>
    </v-card-text>
    <CountryStateDialog v-model="dialog" :country-id="countryId" :state="editing" @saved="saved" />
  </v-card>
</template>
