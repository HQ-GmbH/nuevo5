<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Rules that block a payment method, as sentences; each can be opened for changes. Saved together, in one request
// (docs/backend/payment-methods.md).
import { mdiDeleteOutline, mdiPencilOutline, mdiPlus } from '@mdi/js';
import { computed, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { RiskRuleCatalog, RiskRuleSet } from '../../api/types/payment-methods';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatMoney } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import RiskConditionFields from './RiskConditionFields.vue';
import { type ConditionEdit, newCondition, type RuleEdit, rulesBody, ruleState, ruleText, type SentenceTexts } from './riskRules';

const props = defineProps<{ paymentId: number }>();
const emit = defineEmits<{ saved: [count: number]; loaded: [set: RiskRuleSet] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();

const set = shallowRef<RiskRuleSet | null>(null);
const catalog = shallowRef<RiskRuleCatalog | null>(null);
const rules = ref<RuleEdit[]>([]);
/** Keys of the rules open for changes */
const open = ref<string[]>([]);
const loadError = ref(false);
let created = 0;

const readonly = computed(() => !session.can('riskmanagement', 'save'));
const canDelete = computed(() => session.can('riskmanagement', 'delete'));
const dirty = computed(() => set.value !== null && JSON.stringify(rules.value) !== JSON.stringify(ruleState(set.value)));
const texts = computed<SentenceTexts>(() => ({
  t: (key, values) => t(key, values ?? {}),
  language: locale.value.startsWith('de') ? 'de' : 'en',
  money: (amount, currency) => formatMoney(amount, currency, locale.value),
}));

function apply(answer: RiskRuleSet): void {
  set.value = answer;
  rules.value = ruleState(answer);
  open.value = [];
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<{ rules: unknown[] }, RiskRuleSet>({
  path: () => `/risk-rules/${props.paymentId}`,
  changed: () => set.value?.changed ?? null,
  done: (answer) => {
    apply(answer);
    emit('saved', answer.rules.filter((rule) => rule.first !== null).length);
  },
});
useUnsavedChanges(() => dirty.value);

async function load(): Promise<void> {
  loadError.value = false;
  clear();
  try {
    const [answer, all] = await Promise.all([
      session.api().get<RiskRuleSet>(`/risk-rules/${props.paymentId}`),
      catalog.value ?? session.api().get<RiskRuleCatalog>('/risk-rules/catalog'),
    ]);
    catalog.value = all;
    apply(answer);
    emit('loaded', answer);
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = true;
  }
}
void load();

async function submit(force = false): Promise<void> {
  if (catalog.value === null) {
    return;
  }
  if (!(await save(rulesBody(rules.value, catalog.value), force))) {
    // rules with an error show their fields
    const wrong = rules.value.filter((_, index) => errors.value.some((error) => error.field.startsWith(`rules.${index}.`))).map((rule) => rule.key);
    open.value = [...new Set([...open.value, ...wrong])];
  }
}

function sentence(rule: RuleEdit): string | null {
  return catalog.value === null ? null : ruleText(rule, catalog.value, texts.value);
}

function add(): void {
  const key = `n${++created}`;
  rules.value.push({ key, id: null, first: newCondition(), second: null });
  open.value.push(key);
}

async function remove(index: number): Promise<void> {
  const rule = rules.value[index]!;
  if (rule.id !== null) {
    const text = sentence(rule);
    if (!(await ask({ title: t('risk.removeTitle'), text: text === null ? t('risk.removeIgnored') : t('risk.removeText', { text }), confirmLabel: t('risk.remove'), danger: true }))) {
      return;
    }
  }
  rules.value = rules.value.filter((entry) => entry.key !== rule.key);
}

function toggle(key: string): void {
  open.value = open.value.includes(key) ? open.value.filter((entry) => entry !== key) : [...open.value, key];
}

function parts(rule: RuleEdit): Array<{ part: 'first' | 'second'; edit: ConditionEdit }> {
  return (['first', 'second'] as const).flatMap((part) => {
    const edit = rule[part];

    return edit === null ? [] : [{ part, edit }];
  });
}

function errorsOf(index: number, part: 'first' | 'second'): { rule: string[]; value: string[] } {
  const field = `rules.${index}.${part}`;

  return { rule: [...fieldErrors(field), ...fieldErrors(`${field}.rule`)], value: fieldErrors(`${field}.value`) };
}
</script>

<template>
  <v-alert v-if="loadError" type="error" variant="tonal" role="alert">
    {{ t('risk.loadFailed') }}
    <template #append><v-btn variant="text" size="small" @click="load">{{ t('risk.retry') }}</v-btn></template>
  </v-alert>
  <v-progress-linear v-else-if="set === null" indeterminate :aria-label="t('risk.title')" />

  <template v-if="set && catalog">
    <p>{{ t('risk.explain') }}</p>
    <p class="text-body-2 mb-4">{{ t('risk.preset') }}</p>
    <v-alert v-if="set.payment.fallbackShops.length > 0" type="info" variant="tonal" density="compact" class="mb-4">{{ t('risk.fallback', { shops: set.payment.fallbackShops.join(', ') }) }}</v-alert>
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('risk.readOnly') }}</v-alert>
    <p v-if="rules.length === 0" class="mb-4">{{ t('risk.none') }}</p>

    <ol class="rules">
      <li v-for="(rule, index) in rules" :key="rule.key">
        <p v-if="index > 0" class="rules__or">{{ t('risk.betweenRules') }}</p>
        <v-card variant="outlined">
          <v-card-text>
            <div class="rules__head">
              <div class="rules__text">
                <h3>{{ t('risk.number', { n: index + 1 }) }}</h3>
                <p aria-live="polite">{{ sentence(rule) === null ? t('risk.ignored') : t('risk.sentence', { text: sentence(rule) ?? '' }) }}</p>
              </div>
              <div v-if="!readonly">
                <v-btn v-if="rule.first !== null" variant="text" size="small" :prepend-icon="mdiPencilOutline" :aria-expanded="open.includes(rule.key)" :aria-label="open.includes(rule.key) ? undefined : t('risk.editNumber', { n: index + 1 })" @click="toggle(rule.key)">{{ t(open.includes(rule.key) ? 'risk.done' : 'risk.edit') }}</v-btn>
                <v-btn v-if="rule.id === null || canDelete" variant="text" size="small" color="error" :prepend-icon="mdiDeleteOutline" :aria-label="t('risk.removeNumber', { n: index + 1 })" @click="remove(index)">{{ t('risk.remove') }}</v-btn>
              </div>
            </div>
            <template v-for="{ part, edit } in parts(rule)" :key="part">
              <v-alert v-if="edit.issue" type="warning" variant="tonal" density="compact" class="mt-2">{{ t(`risk.issue.${edit.issue}`, { name: edit.rule, value: edit.value }) }}</v-alert>
              <p v-if="!edit.known && !edit.issue" class="text-body-2 mt-2">{{ t('risk.unknownHint') }}</p>
            </template>
            <div v-if="open.includes(rule.key) && rule.first !== null" class="mt-4">
              <RiskConditionFields v-model="rule.first" :catalog="catalog" :texts="texts" :label="t('risk.condition')" :errors="errorsOf(index, 'first')" />
              <template v-if="rule.second !== null">
                <p class="mb-2">{{ t('risk.and') }}</p>
                <RiskConditionFields v-model="rule.second" :catalog="catalog" :texts="texts" :label="t('risk.second')" :errors="errorsOf(index, 'second')" />
                <v-btn variant="text" size="small" @click="rule.second = null">{{ t('risk.removeSecond') }}</v-btn>
              </template>
              <v-btn v-else variant="text" size="small" :prepend-icon="mdiPlus" @click="rule.second = newCondition()">{{ t('risk.addSecond') }}</v-btn>
            </div>
          </v-card-text>
        </v-card>
      </li>
    </ol>
    <p v-if="!readonly && !canDelete && rules.some((rule) => rule.id !== null)" class="text-body-2 mb-2">{{ t('risk.noDelete') }}</p>

    <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
    <div v-if="!readonly" class="save-row d-flex flex-wrap ga-2">
      <v-btn variant="tonal" :prepend-icon="mdiPlus" @click="add">{{ t('risk.add') }}</v-btn>
      <v-btn color="primary" variant="flat" :loading="saving" :disabled="!dirty" @click="submit()">{{ t('risk.save') }}</v-btn>
    </div>
  </template>
</template>

<style scoped>
.rules {
  padding: 0;
  margin: 0 0 16px;
  list-style: none;
}
.rules__or {
  margin: 8px 0;
  text-align: center;
}
.rules__head {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 8px;
}
.rules__text {
  flex: 1 1 260px;
}
</style>
