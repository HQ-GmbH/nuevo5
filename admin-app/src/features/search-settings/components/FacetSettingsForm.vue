<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Settings of a filter, depending on its type.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { VNumberInput, VExpansionPanel, VExpansionPanels, VExpansionPanelText } from 'vuetify/components';
import type { FieldError } from '../../../api/client';
import type { FacetFormOptions, FacetSettings } from '../../../api/types/search-settings';
import ProductConditionEditor from '../../../components/ProductConditionEditor.vue';
import { hasRange, parameterFor, suggestedMode } from '../searchSettings';

const props = defineProps<{
  type: string;
  creating: boolean;
  /** Delivered label, which the shop translates as long as it is unchanged */
  defaultLabel: string | null;
  storedLabel: string;
  options: FacetFormOptions;
  errors: FieldError[];
  fieldErrors: (field: string) => string[];
  readonly: boolean;
}>();
const settings = defineModel<FacetSettings>({ required: true });
const { t } = useI18n();

const range = computed(() => hasRange(props.type, settings.value));
const labelHint = computed(() => (props.defaultLabel !== null && props.storedLabel === props.defaultLabel ? t('searchSettings.defaultLabelHint') : t('searchSettings.labelHint')));

// Address: follows the label of a new filter until somebody types an own one. The form stays when the filter is saved.
const ownParameter = ref(!props.creating || (settings.value.parameter ?? '') !== parameterFor(settings.value.label ?? ''));
watch(() => settings.value.label, (label) => {
  if (props.creating && !ownParameter.value) {
    settings.value.parameter = parameterFor(label ?? '');
  }
});

const attribute = computed(() => props.options.attributeFields.find((field) => field.name === settings.value.field));
const attributeItems = computed(() => {
  const items = props.options.attributeFields.map((field) => ({ value: field.name, title: field.label !== field.name ? `${field.label} (${field.name})` : field.name }));
  const current = settings.value.field;

  return current && !attribute.value ? [...items, { value: current, title: t('searchSettings.goneField', { field: current }) }] : items;
});
const modes = computed(() => [...new Set([...(attribute.value?.modes ?? []), ...(settings.value.mode ? [settings.value.mode] : [])])]);
function chooseField(name: string): void {
  settings.value.field = name;
  settings.value.mode = suggestedMode(attribute.value);
}

const groups = computed(() => props.options.variantGroups);
const chosenGroups = computed(() => {
  const ids = settings.value.groupIds ?? [];

  return ids.map((id) => groups.value.find((group) => group.id === id) ?? { id, name: t('searchSettings.goneGroup', { id }) });
});
function chooseGroups(ids: number[]): void {
  settings.value.groupIds = ids;
  settings.value.expandGroupIds = (settings.value.expandGroupIds ?? []).filter((id) => ids.includes(id));
}

const source = ref<'conditions' | 'stream'>(settings.value.streamId != null ? 'stream' : 'conditions');
watch(() => settings.value.streamId, (id) => {
  if (id != null) {
    source.value = 'stream';
  }
});
function chooseSource(next: 'conditions' | 'stream' | null): void {
  source.value = next ?? 'conditions';
  if (source.value === 'conditions') {
    settings.value.streamId = null;
  }
}
</script>

<template>
  <p v-if="type === 'property'" class="mt-0">{{ t('searchSettings.propertyText') }}</p>
  <p v-else-if="type === 'category'" class="mt-0">{{ t('searchSettings.categoryText') }}</p>
  <p v-else-if="type === 'voteAverage' || type === 'immediateDelivery' || type === 'shippingFree'" class="mt-0">{{ t(`searchSettings.${type}Text`) }}</p>

  <v-text-field v-if="settings.label !== undefined" v-model="settings.label" :label="t('searchSettings.label')" :hint="labelHint" persistent-hint maxlength="255" :readonly="readonly" :error-messages="fieldErrors('label')" class="mb-3" />
  <v-number-input v-if="settings.depth !== undefined" v-model="settings.depth" :label="t('searchSettings.depth')" :hint="t('searchSettings.depthHint')" persistent-hint :min="1" :max="20" :readonly="readonly" :error-messages="fieldErrors('depth')" class="mb-3" />

  <template v-if="type === 'attribute'">
    <v-autocomplete :model-value="settings.field || null" :items="attributeItems" :label="t('searchSettings.attributeField')" :hint="attribute?.help || t('searchSettings.attributeFieldHint')" persistent-hint :readonly="readonly" :error-messages="fieldErrors('field')" class="mb-3" @update:model-value="chooseField" />
    <v-alert v-if="attribute?.input === 'entity'" type="info" variant="tonal" density="compact" class="mb-3">{{ t('searchSettings.entityField') }}</v-alert>
    <v-radio-group v-if="modes.length > 0" v-model="settings.mode" :label="t('searchSettings.mode')" :readonly="readonly" :error-messages="fieldErrors('mode')" class="mb-1">
      <v-radio v-for="mode in modes" :key="mode" :value="mode" class="mb-1">
        <template #label>
          <span><strong>{{ t(`searchSettings.modes.${mode}`) }}</strong><br><span class="text-body-medium">{{ t(`searchSettings.modes.${mode}Text`) }}</span></span>
        </template>
      </v-radio>
    </v-radio-group>
  </template>

  <template v-if="range">
    <v-text-field v-model="settings.suffix" :label="t('searchSettings.suffix')" :hint="t('searchSettings.suffixHint')" persistent-hint maxlength="255" :readonly="readonly" :error-messages="fieldErrors('suffix')" class="mb-3" />
    <v-number-input v-model="settings.digits" :label="t('searchSettings.digits')" :hint="t('searchSettings.digitsHint')" persistent-hint :min="0" :max="3" :readonly="readonly" :error-messages="fieldErrors('digits')" class="mb-3" />
  </template>

  <template v-if="type === 'variant'">
    <p class="mt-0">{{ t('searchSettings.variantText') }}</p>
    <v-autocomplete :model-value="settings.groupIds ?? []" :items="[...groups, ...chosenGroups.filter((chosen) => !groups.some((group) => group.id === chosen.id))]" item-title="name" item-value="id" multiple chips closable-chips :label="t('searchSettings.groups')" :hint="t('searchSettings.groupsHint')" persistent-hint :readonly="readonly" :error-messages="fieldErrors('groupIds')" class="mb-3" @update:model-value="chooseGroups" />
    <v-select v-model="settings.expandGroupIds" :items="chosenGroups" item-title="name" item-value="id" multiple chips :label="t('searchSettings.expandGroups')" :hint="t('searchSettings.expandGroupsHint')" persistent-hint :readonly="readonly" :error-messages="fieldErrors('expandGroupIds')" class="mb-3" />
    <v-alert v-if="(settings.expandGroupIds ?? []).length > 0" type="info" variant="tonal" density="compact" class="mb-3">{{ t('searchSettings.expandNote') }}</v-alert>
  </template>

  <template v-if="type === 'combined'">
    <v-radio-group :model-value="source" :label="t('searchSettings.sourceTitle')" :readonly="readonly" @update:model-value="chooseSource">
      <v-radio value="conditions" :label="t('searchSettings.sourceConditions')" />
      <v-radio value="stream" :label="t('searchSettings.sourceStream')" />
    </v-radio-group>
    <template v-if="source === 'stream'">
      <v-autocomplete v-model="settings.streamId" :items="options.streams" item-title="name" item-value="id" :label="t('searchSettings.stream')" :hint="t('searchSettings.streamHint')" persistent-hint :readonly="readonly" :error-messages="[...fieldErrors('streamId'), ...(settings.streamId == null ? fieldErrors('conditions') : [])]" class="mb-3" />
      <v-alert v-if="(settings.conditions?.length ?? 0) + (settings.unsupportedConditions?.length ?? 0) > 0 && settings.streamId != null" type="warning" variant="tonal" density="compact" class="mb-3" role="status">{{ t('searchSettings.streamReplaces') }}</v-alert>
    </template>
    <div v-else class="mb-3">
      <ProductConditionEditor
        :model-value="settings.conditions ?? []"
        :unsupported="settings.unsupportedConditions ?? []"
        :options="options.conditions"
        :errors="errors"
        field="settings.conditions"
        :readonly="readonly"
        @update:model-value="settings.conditions = $event"
        @update:unsupported="settings.unsupportedConditions = $event"
      />
    </div>
  </template>

  <template v-if="settings.parameter !== undefined">
    <v-text-field v-model="settings.parameter" :label="t('searchSettings.parameter')" :hint="t('searchSettings.parameterHint', { example: `?${settings.parameter || 'material'}=1` })" persistent-hint maxlength="100" :readonly="readonly" :error-messages="fieldErrors('parameter')" class="mb-3" @update:model-value="ownParameter = true" />
  </template>
  <v-expansion-panels v-if="settings.template !== undefined">
    <v-expansion-panel :title="t('searchSettings.expert')">
      <v-expansion-panel-text>
        <v-text-field v-model="settings.template" :label="t('searchSettings.template')" :hint="t('searchSettings.templateHint')" persistent-hint maxlength="255" :readonly="readonly" :error-messages="fieldErrors('template')" />
      </v-expansion-panel-text>
    </v-expansion-panel>
  </v-expansion-panels>
</template>
