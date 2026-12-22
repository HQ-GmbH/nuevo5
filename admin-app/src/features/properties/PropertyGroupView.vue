<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Property: name, filter, sets that have it, its values and free text fields.
import { mdiDeleteOutline } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import type { PropertyGroupDetail } from '../../api/types/properties';
import AttributeForm from '../../components/AttributeForm.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useDelete } from '../../composables/useDelete';
import { useSessionStore } from '../../stores/session';
import { decimalNumber, numberInput, type SliderInput, sortModeKey, stepProblem } from './properties';
import PropertySliderCard from './PropertySliderCard.vue';
import PropertyValues from './PropertyValues.vue';
import { useRecordForm } from './useRecordForm';

const props = defineProps<{ id?: string }>();
const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();

const name = ref('');
const filterable = ref(true);
const slider = ref<SliderInput>({ on: false, unit: '', digits: 0, step: '' });
const stepInvalid = computed(() => stepProblem(slider.value.step, slider.value.digits) !== null);
const {
  record, loadError, ready, creating, dirty, attributes, attributesLoaded, attributeErrors, load, save, saving, message, conflict, fieldErrors, discard,
} = useRecordForm<PropertyGroupDetail>({
  id: () => props.id,
  path: '/property-groups',
  route: 'property-group',
  apply: (group) => {
    name.value = group?.name ?? '';
    filterable.value = group?.filterable ?? true;
    slider.value = { on: group?.slider ?? false, unit: group?.sliderUnit ?? '', digits: group?.sliderDigits ?? 0, step: numberInput(group?.sliderStep ?? null, locale.value) };
  },
  body: () => ({
    name: name.value.trim(),
    filterable: filterable.value,
    slider: slider.value.on,
    sliderUnit: slider.value.unit.trim(),
    sliderDigits: slider.value.digits ?? 0,
    sliderStep: decimalNumber(slider.value.step) ?? null,
  }),
});

/** Saved numbers and values change what the other card shows */
const valueChanges = ref(0);
const values = ref<{ reload: () => void } | null>(null);
function submit(): void {
  if (!stepInvalid.value) {
    void save();
  }
}

const canSave = computed(() => session.can('property', creating.value ? 'create' : 'update'));
const { remove, busy: deleting, error: deleteError } = useDelete({
  type: 'property-group',
  path: (id) => `/property-groups/${id}`,
  done: () => {
    discard();
    void router.push({ name: 'property-groups' });
  },
});
</script>

<template>
  <p class="mb-2"><router-link :to="{ name: 'property-groups' }">{{ t('properties.groups.back') }}</router-link></p>
  <PageHeader :title="creating ? t('properties.groups.new') : t('properties.groups.heading', { name: record?.name ?? '' })" :subtitle="t('properties.terms.groupText')" preview>
    <template #actions>
      <v-btn v-if="record && session.can('property', 'delete')" variant="text" :prepend-icon="mdiDeleteOutline" :loading="deleting" @click="remove(record.id, record.name)">{{ t('confirm.delete') }}</v-btn>
      <v-btn v-if="ready && canSave" color="primary" :loading="saving" :disabled="!dirty || stepInvalid" type="submit" form="property-group">{{ t('properties.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" role="alert">{{ loadError }} <v-btn size="small" variant="text" @click="load">{{ t('properties.retry') }}</v-btn></v-alert>
  <v-progress-linear v-else-if="!ready" indeterminate :aria-label="t('properties.loading')" />
  <template v-else>
    <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
    <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="save(true)" />
    <v-alert v-if="!canSave" type="info" variant="tonal" density="compact" class="mb-3">{{ t('properties.readOnly') }}</v-alert>

    <form id="property-group" @submit.prevent="submit">
      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('properties.general') }}</v-card-title>
        <v-card-text>
          <div class="field">
            <v-text-field v-model="name" :label="`${t('properties.name')} *`" maxlength="255" :hint="t('properties.groups.nameHint')" persistent-hint :readonly="!canSave" :error-messages="fieldErrors('name')" />
            <TranslationButton type="property-group" :record-id="record?.id ?? null" field="name" :label="t('properties.name')" />
          </div>
          <v-switch v-model="filterable" color="primary" :label="t('properties.filterable.label')" :hint="t('properties.filterable.hint')" persistent-hint :readonly="!canSave" :error-messages="fieldErrors('filterable')" class="mt-2" />
        </v-card-text>
      </v-card>
      <PropertySliderCard
        v-model="slider"
        :group-id="record?.id ?? null"
        :group-name="record?.name ?? ''"
        :filterable="filterable"
        :version="`${record?.changed ?? ''}:${valueChanges}`"
        :readonly="!canSave"
        :field-errors="fieldErrors"
        @saved="values?.reload()"
      />
    </form>

    <v-card v-if="record" class="mb-4">
      <v-card-title tag="h2">{{ t('properties.groups.sets') }}</v-card-title>
      <v-card-text>
        <p v-if="record.sets.length === 0" class="text-body-2 mb-0">{{ t('properties.groups.noSets') }} <router-link :to="{ name: 'property-sets' }">{{ t('properties.groups.toSets') }}</router-link></p>
        <ul v-else class="ps-4">
          <li v-for="set in record.sets" :key="set.id">
            <router-link :to="{ name: 'property-set', params: { id: String(set.id) } }">{{ set.name }}</router-link>
            <span class="text-medium-emphasis"> · {{ t('properties.sortMode.label') }}: {{ t(`properties.sortMode.${sortModeKey(set.sortMode)}`) }}</span>
          </li>
        </ul>
      </v-card-text>
    </v-card>

    <PropertyValues v-if="record" ref="values" :slider="record.slider" :group-id="record.id" :group-name="record.name" :sets="record.sets" @changed="valueChanges += 1" />
    <v-alert v-else type="info" variant="tonal" density="compact" class="mb-4">{{ t('properties.values.saveFirst') }}</v-alert>

    <v-card class="mb-4">
      <v-card-title tag="h2">{{ t('properties.attributes') }}</v-card-title>
      <v-card-text>
        <AttributeForm v-model="attributes" table="s_filter_options_attributes" :errors="attributeErrors" :readonly="!canSave" :translation="record ? { type: 'property-group', recordId: record.id } : undefined" @loaded="attributesLoaded" />
      </v-card-text>
    </v-card>
  </template>
</template>

<style scoped>
.field {
  display: flex;
  align-items: flex-start;
  gap: 8px;
}
</style>
