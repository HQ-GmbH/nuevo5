<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Creating or changing one state of a country.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { FieldValue } from '../../api/types/common';
import type { Country, CountryState } from '../../api/types/countries-currencies';
import AttributeForm from '../../components/AttributeForm.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useSave } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { errorKey, moduleProblemKey, toNumber } from './helpers';

const props = defineProps<{
  countryId: number;
  /** null: a new state */
  state: CountryState | null;
}>();
const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ saved: [] }>();
returnFocus(open);
const { t, te } = useI18n();
const session = useSessionStore();

const name = ref('');
const shortCode = ref('');
const position = ref<number | string | null>(0);
const active = ref(true);
const attributes = ref<Record<string, FieldValue>>({});
const changed = ref<string | null>(null);

function fill(state: CountryState | null): void {
  name.value = state?.name ?? '';
  shortCode.value = state?.shortCode ?? '';
  position.value = state?.position ?? 0;
  active.value = state?.active ?? true;
  attributes.value = { ...state?.attributes };
  changed.value = state?.changed ?? null;
}

const body = computed(() => ({ name: name.value, shortCode: shortCode.value, position: toNumber(position.value) ?? 0, active: active.value, attributes: attributes.value }));
const saver = useSave<object, CountryState>({
  get method() { return props.state ? 'put' : 'post'; },
  path: () => `/countries/${props.countryId}/states${props.state ? `/${props.state.id}` : ''}`,
  changed: () => changed.value,
  problemKey: moduleProblemKey,
  done: () => emit('saved'),
});
const errors = (field: string): string[] => saver.errors.value.filter((error) => error.field === field).map(({ code }) => t(errorKey(code, te)));
const attributeErrors = computed(() => Object.fromEntries(saver.errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

watch(open, (value) => {
  if (value) {
    saver.clear();
    fill(props.state);
  }
});

async function reload(): Promise<void> {
  const country = await session.api().get<Country>(`/countries/${props.countryId}`);
  const current = country.states.find((state) => state.id === props.state?.id);
  if (current) {
    saver.clear();
    fill(current);
  } else {
    emit('saved');
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="600" scrollable aria-labelledby="country-state-title">
    <v-card>
      <v-card-title id="country-state-title" tag="h2">{{ t(state ? 'countries.changeState' : 'countries.addState') }}</v-card-title>
      <v-card-text>
        <SaveMessages :message="saver.message.value" :conflict="saver.conflict.value" @reload="reload" @force="saver.save(body, true)" />
        <form id="country-state-form" @submit.prevent="saver.save(body)">
          <v-text-field v-model="name" :label="`${t('countries.stateName')} *`" maxlength="255" :error-messages="errors('name')" class="mb-3" />
          <v-text-field v-model="shortCode" :label="`${t('countries.stateCode')} *`" :hint="t('countries.stateCodeHint')" persistent-hint maxlength="255" :error-messages="errors('shortCode')" class="mb-3" />
          <v-text-field v-model="position" type="number" step="1" :label="t('baseData.position')" :hint="t('baseData.positionHint')" persistent-hint :error-messages="errors('position')" class="mb-3" />
          <v-switch v-model="active" color="primary" :label="t('countries.stateActive')" :error-messages="errors('active')" />
          <AttributeForm v-if="open" v-model="attributes" table="s_core_countries_states_attributes" :errors="attributeErrors" />
        </form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('confirm.cancel') }}</v-btn>
        <v-btn type="submit" form="country-state-form" color="primary" variant="flat" :loading="saver.saving.value">{{ t('baseData.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
