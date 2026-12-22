<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One condition of a risk rule: the rule and a field that fits its value, so nobody has to know codes or IDs.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EntityItem } from '../../api/types/common';
import type { RiskRuleCatalog, RiskValueKind } from '../../api/types/payment-methods';
import EntityField from '../../components/EntityField.vue';
import { attributeValue, type ConditionEdit, countryCodes, newCondition, optionsOf, patternToTerms, ruleLabel, type SentenceTexts, termsToPattern } from './riskRules';

const props = defineProps<{
  catalog: RiskRuleCatalog;
  texts: SentenceTexts;
  label: string;
  errors: { rule: string[]; value: string[] };
}>();
const edit = defineModel<ConditionEdit>({ required: true });
const { t } = useI18n();

const ruleItems = computed(() => props.catalog.rules.map((rule) => ({
  value: rule.name,
  title: ruleLabel(rule, props.texts),
  props: { subtitle: t(`risk.group.${rule.group}`) },
})));
const kind = computed<RiskValueKind | null>(() => props.catalog.rules.find((rule) => rule.name === edit.value.rule)?.kind ?? null);
const HINTS: Partial<Record<RiskValueKind, string>> = {
  amount: 'amountHint', zip: 'zipHint', country: 'countryHint', category: 'categoryHint', article_attribute: 'attributeHint',
};
const hint = computed(() => {
  const name = kind.value === null ? undefined : HINTS[kind.value];

  return name === undefined ? undefined : t(`risk.value.${name}`);
});
const valueLabel = computed(() => (edit.value.rule === 'LASTORDERLESS' ? t('risk.value.days') : t(`risk.value.${kind.value ?? 'text'}`)));

function choose(rule: string | null): void {
  if (rule !== null && rule !== edit.value.rule) {
    // a value like "100" or "DE" may fit the other rule as well
    const next = props.catalog.rules.find((entry) => entry.name === rule)?.kind;
    edit.value = { ...newCondition(rule), ...(next === kind.value ? { value: edit.value.value, label: edit.value.label } : {}) };
  }
}

function setValue(value: string | null, label: string | null = null): void {
  edit.value = { ...edit.value, value: value ?? '', label, issue: null, touched: true };
}

/** Entries to choose from, with the stored one if it is gone */
function choices(selected: string[]): Array<{ value: string; title: string }> {
  const options = (kind.value === null ? null : optionsOf(kind.value, props.catalog)) ?? [];
  const items = options.map((option) => ({ value: option.value, title: option.label }));

  return [...items, ...selected.filter((value) => value !== '' && !items.some((item) => item.value === value)).map((value) => ({ value, title: t('risk.value.missing', { value }) }))];
}

const countries = computed(() => countryCodes(edit.value.value));
const attribute = computed(() => attributeValue(kind.value ?? 'text', edit.value.value));
function setAttribute(field: string | null, value: string | null): void {
  setValue(`${field ?? ''}|${value ?? ''}`);
}

// Search terms: plain words, unless the stored pattern is more than that
const asPattern = ref(patternToTerms(edit.value.value) === null);
const terms = ref((patternToTerms(edit.value.value) ?? []).join(', '));
watch(() => edit.value.rule, () => {
  const known = patternToTerms(edit.value.value);
  asPattern.value = known === null;
  terms.value = (known ?? []).join(', ');
});
function setTerms(text: string | null): void {
  terms.value = text ?? '';
  setValue(termsToPattern(terms.value.split(',')));
}
function switchPattern(pattern: boolean | null): void {
  asPattern.value = pattern === true;
  if (!asPattern.value) {
    terms.value = (patternToTerms(edit.value.value) ?? []).join(', ');
    setValue(termsToPattern(terms.value.split(',')));
  }
}

function picked(items: EntityItem[]): void {
  setValue(items[0] ? String(items[0].id) : '', items[0]?.label ?? null);
}
</script>

<template>
  <div class="condition mb-2">
    <p v-if="!edit.known">{{ t('risk.unknownHint') }}</p>
    <template v-else>
      <v-autocomplete :model-value="edit.rule === '' ? null : edit.rule" :items="ruleItems" :label="label" :error-messages="errors.rule" @update:model-value="choose" />
      <v-text-field
        v-if="kind === 'amount' || kind === 'integer' || kind === 'zip' || kind === 'text'"
        :model-value="edit.value"
        :label="valueLabel"
        :inputmode="kind === 'amount' ? 'decimal' : kind === 'integer' ? 'numeric' : 'text'"
        :maxlength="kind === 'amount' || kind === 'integer' ? 15 : 255"
        :suffix="kind === 'amount' ? catalog.currency : undefined"
        :hint="hint"
        persistent-hint
        autocomplete="off"
        :error-messages="errors.value"
        @update:model-value="setValue($event)"
      />
      <div v-else-if="kind === 'pattern'">
        <v-text-field v-if="asPattern" :model-value="edit.value" maxlength="255" spellcheck="false" autocomplete="off" :label="t('risk.value.pattern')" :hint="t('risk.value.patternHint')" persistent-hint :error-messages="errors.value" @update:model-value="setValue($event)" />
        <v-text-field v-else :model-value="terms" maxlength="255" autocomplete="off" :label="t('risk.value.terms')" :hint="t('risk.value.termsHint')" persistent-hint :error-messages="errors.value" @update:model-value="setTerms" />
        <v-switch :model-value="asPattern" color="primary" density="compact" hide-details :label="t('risk.value.asPattern')" @update:model-value="switchPattern" />
      </div>
      <v-autocomplete
        v-else-if="kind === 'countries'"
        :model-value="countries ?? []"
        :items="choices(countries ?? [])"
        :label="valueLabel"
        multiple
        chips
        closable-chips
        :hint="countries === null ? t('risk.value.oldPattern', { value: edit.value }) : undefined"
        persistent-hint
        :error-messages="errors.value"
        @update:model-value="setValue($event.join('|'))"
      />
      <v-autocomplete
        v-else-if="kind === 'customer_group' || kind === 'country' || kind === 'zone' || kind === 'shop' || kind === 'currency'"
        :model-value="edit.value === '' ? null : edit.value"
        :items="choices([edit.value])"
        :label="valueLabel"
        :hint="hint"
        persistent-hint
        :error-messages="errors.value"
        @update:model-value="setValue($event)"
      />
      <EntityField v-else-if="kind === 'category'" :model-value="/^\d+$/.test(edit.value) ? Number(edit.value) : null" type="category" :label="valueLabel" :hint="hint" :error-messages="errors.value" @update:model-value="$event === null && setValue('')" @picked="picked" />
      <div v-else-if="kind === 'article_attribute' || kind === 'customer_attribute'" class="condition__pair">
        <v-autocomplete :model-value="attribute.field === '' ? null : attribute.field" :items="choices([attribute.field])" :label="t('risk.value.field')" :hint="hint" persistent-hint :error-messages="errors.value" @update:model-value="setAttribute($event, attribute.value)" />
        <v-text-field :model-value="attribute.value" maxlength="200" :label="t('risk.value.fieldValue')" @update:model-value="setAttribute(attribute.field, $event)" />
      </div>
    </template>
  </div>
</template>

<style scoped>
.condition {
  display: grid;
  gap: 8px;
}
.condition__pair {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 8px;
}
</style>
