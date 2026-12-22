<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Creating or changing one tax rule. Asks for the place in one step (everywhere, zone, country, state); the server adds
// country and zone of a more specific place.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { TaxRule } from '../../api/types/taxes-customer-groups';
import EntityField from '../../components/EntityField.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useSave } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { losesOss, placeOf, ruleScope, type Scope, toNumber, useFieldErrors } from './groups';

const props = defineProps<{
  taxId: number;
  /** null: a new rule */
  rule: TaxRule | null;
}>();
const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ saved: [] }>();
const { t } = useI18n();
const session = useSessionStore();

const name = ref('');
const rate = ref<number | string | null>(null);
const active = ref(true);
const customerGroupId = ref<number | null>(null);
const scope = ref<Scope>('country');
const areaId = ref<number | null>(null);
const countryId = ref<number | null>(null);
const stateId = ref<number | null>(null);
const changed = ref<string | null>(null);

function fill(rule: TaxRule | null): void {
  name.value = rule?.name ?? '';
  rate.value = rule?.rate ?? null;
  active.value = rule?.active ?? true;
  customerGroupId.value = rule?.customerGroupId ?? null;
  scope.value = rule ? ruleScope(rule) : 'country';
  areaId.value = rule?.areaId ?? null;
  countryId.value = rule?.countryId ?? null;
  stateId.value = rule?.stateId ?? null;
  changed.value = rule?.changed ?? null;
}

interface Body {
  name: string;
  rate: number | null;
  active: boolean;
  customerGroupId: number | null;
  areaId: number | null;
  countryId: number | null;
  stateId: number | null;
}
const options = { changed: () => changed.value, done: () => emit('saved') };
const creating = useSave<Body, TaxRule>({ ...options, method: 'post', path: () => `/taxes/${props.taxId}/rules` });
const updating = useSave<Body, TaxRule>({ ...options, path: () => `/taxes/${props.taxId}/rules/${props.rule?.id ?? 0}` });
const saver = computed(() => (props.rule ? updating : creating));
const errors = useFieldErrors(computed(() => saver.value.errors.value));

watch(open, (value) => {
  if (value) {
    creating.clear();
    updating.clear();
    placeError.value = '';
    fill(props.rule);
  }
});

const body = computed<Body>(() => ({
  name: name.value,
  rate: toNumber(rate.value),
  active: active.value,
  customerGroupId: customerGroupId.value,
  ...placeOf(scope.value, { areaId: areaId.value, countryId: countryId.value, stateId: stateId.value }),
}));
const placeError = ref('');
const ossWarning = computed(() => losesOss(props.rule, body.value));

async function save(force = false): Promise<void> {
  // Without this check a rule for a country without a country would be one for everywhere
  const chosen = { everywhere: 0, area: body.value.areaId, country: body.value.countryId, state: body.value.stateId }[scope.value];
  placeError.value = chosen === null ? t('form.error.required') : '';
  if (placeError.value === '') {
    await saver.value.save(body.value, force);
  }
}

async function reload(): Promise<void> {
  const tax = await session.api().get<{ rules: TaxRule[] }>(`/taxes/${props.taxId}`);
  const current = tax.rules.find((rule) => rule.id === props.rule?.id);
  if (current) {
    updating.clear();
    fill(current);
  } else {
    emit('saved');
  }
}

const scopes = computed(() => (['everywhere', 'area', 'country', 'state'] as const).map((value) => ({ value, title: t(`taxes.scope.${value}`) })));
/** Errors at the last field of the chosen place */
const placeErrors = computed(() => [...(placeError.value ? [placeError.value] : []), ...errors('areaId'), ...errors('countryId'), ...errors('stateId')]);
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable aria-labelledby="tax-rule-title">
    <v-card>
      <v-card-title id="tax-rule-title" tag="h2">{{ t(rule ? 'taxes.changeRule' : 'taxes.addRule') }}</v-card-title>
      <v-card-text>
        <SaveMessages :message="saver.message.value" :conflict="saver.conflict.value" @reload="reload" @force="save(true)" />
        <form id="tax-rule-form" @submit.prevent="save()">
          <EntityField v-model="customerGroupId" type="customer-group" :label="`${t('taxes.customerGroup')} *`" :hint="t('taxes.ruleGroupHint')" :error-messages="errors('customerGroupId')" class="mb-3" />
          <v-select v-model="scope" :items="scopes" :label="t('taxes.scopeLabel')" :error-messages="scope === 'everywhere' ? placeErrors : []" class="mb-1" />
          <EntityField v-if="scope === 'area'" v-model="areaId" type="country-area" :label="`${t('taxes.scope.area')} *`" :error-messages="placeErrors" class="mb-3" />
          <EntityField
            v-if="scope === 'country' || scope === 'state'"
            v-model="countryId"
            type="country"
            :label="`${t('taxes.scope.country')} *`"
            :error-messages="scope === 'country' ? placeErrors : []"
            class="mb-3"
            @update:model-value="stateId = null"
          />
          <EntityField v-if="scope === 'state'" :key="countryId ?? 0" v-model="stateId" type="country-state" :filter="countryId === null ? undefined : { countryId }" :disabled="countryId === null" :label="`${t('taxes.scope.state')} *`" :error-messages="placeErrors" class="mb-3" />
          <v-text-field v-model="rate" type="number" min="0" max="100" step="0.01" suffix="%" :label="`${t('taxes.rate')} *`" :hint="t('taxes.ruleRateHint')" persistent-hint :error-messages="errors('rate')" class="mb-3" />
          <v-text-field v-model="name" maxlength="255" :label="`${t('taxes.ruleName')} *`" :hint="t('taxes.ruleNameHint')" persistent-hint :error-messages="errors('name')" class="mb-3" />
          <v-switch v-model="active" color="primary" :label="t('taxes.active')" :hint="t('taxes.activeHint')" persistent-hint />
          <v-alert v-if="ossWarning" type="warning" variant="tonal" density="compact" class="mt-3" role="status">{{ t('taxes.ossWarning') }}</v-alert>
        </form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('confirm.cancel') }}</v-btn>
        <v-btn type="submit" form="tax-rule-form" color="primary" variant="flat" :loading="saver.saving.value">{{ t('groupForm.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
