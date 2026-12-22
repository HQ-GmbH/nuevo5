<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Suggested OSS tax rules (docs/handbuch/datev-export.md, "OSS"): switch "OSS anwenden" (with a question), the rules of
// the shop per EU country compared with the shipped VAT rates, taking over a rate per click. Own rules are never
// changed; reduced tax groups only get suggestions ("je Ware prüfen").
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import { type DatevOssRuleGroup, type DatevOssRules, ossRuleRows } from './datev';
import { useSessionStore } from '../../stores/session';
import InfoHint from '../../components/InfoHint.vue';

/** The rules of the shop were changed, for pages that show them as well */
const emit = defineEmits<{ changed: [] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const rules = ref<DatevOssRules | null>(null);
const onlyDifferences = ref(true);
const busy = ref(false);
const confirm = ref<boolean | null>(null);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const chosen = ref<Record<string, number>>({});

const numberLocale = computed(() => (locale.value === 'en' ? 'en-GB' : 'de-DE'));
const rows = computed(() => (rules.value ? ossRuleRows(rules.value, onlyDifferences.value) : []));

function rate(value: number): string {
  return `${value.toLocaleString(numberLocale.value, { maximumFractionDigits: 2 })} %`;
}

function shopRates(group: DatevOssRuleGroup): string {
  const parts = group.rules
    .filter((entry) => entry.rule !== null)
    .map((entry) => `${entry.customerGroup}: ${rate(entry.rule!.rate)}${entry.rule!.prefilled ? '' : ` (${t('datev.ossRules.own')})`}${entry.rule!.active ? '' : ` (${t('datev.ossRules.off')})`}`);
  return parts.length ? parts.join(', ') : t('datev.ossRules.none');
}

function key(country: string, group: DatevOssRuleGroup): string {
  return `${country}-${group.taxGroupId}`;
}

async function call(action: () => Promise<DatevOssRules>, success: string): Promise<void> {
  busy.value = true;
  message.value = null;
  try {
    rules.value = await action();
    message.value = { type: 'success', text: success };
    emit('changed');
  } catch (error) {
    message.value = { type: 'error', text: error instanceof ApiError && error.problem.status === 403 ? t('datev.export.error.forbidden') : t('datev.ossRules.failed') };
  } finally {
    busy.value = false;
  }
}

async function apply(country: string, group: DatevOssRuleGroup): Promise<void> {
  const value = group.kind === 'standard' ? group.expected : chosen.value[key(country, group)];
  if (value === null || value === undefined) {
    return;
  }
  await call(() => session.api().post<DatevOssRules>('/datev/oss/rules/apply', { country, taxGroupId: group.taxGroupId, rate: value }), t('datev.ossRules.applied', { country }));
}

async function switchApplied(applied: boolean): Promise<void> {
  confirm.value = null;
  await call(() => session.api().put<DatevOssRules>('/datev/oss/rules/applied', { applied }), applied ? t('datev.ossRules.switchedOn') : t('datev.ossRules.switchedOff'));
}

onMounted(async () => {
  try {
    rules.value = await session.api().get<DatevOssRules>('/datev/oss/rules');
  } catch {
    rules.value = null;
  }
});
</script>

<template>
  <section v-if="rules" :aria-label="t('datev.ossRules.title')" class="mt-6">
    <h3 class="text-subtitle-1 d-flex align-center ga-1">
      {{ t('datev.ossRules.title') }}
      <InfoHint id="datev-oss-rules-hint" :label="t('datev.ossRules.title')" :text="t('datev.ossRules.help', { source: rules.source })" />
    </h3>
    <div class="d-flex align-center ga-2 flex-wrap">
      <v-switch
        :model-value="rules.applied"
        color="primary"
        :label="t('datev.ossRules.switch')"
        :disabled="busy || (rules.prefilled === 0 && rules.countries.length === 0)"
        aria-describedby="datev-oss-switch-hint"
        hide-details
        @update:model-value="(value: boolean | null) => { confirm = !!value; }"
      />
      <InfoHint id="datev-oss-switch-hint" :label="t('datev.ossRules.switch')" :text="t('datev.ossRules.switchHelp')" />
      <span class="text-body-2">{{ t('datev.ossRules.state', { active: rules.prefilledActive, total: rules.prefilled }) }}</span>
    </div>
    <p class="text-body-2 my-2">{{ t('datev.ossRules.source', { source: rules.source }) }}</p>
    <v-alert type="info" variant="tonal" density="compact" class="mb-2">{{ t('datev.ossRules.reducedHint') }}</v-alert>
    <v-checkbox v-model="onlyDifferences" :label="t('datev.ossRules.onlyDifferences')" density="compact" hide-details />
    <v-table density="compact">
      <thead>
        <tr>
          <th scope="col">{{ t('datev.ossRules.country') }}</th>
          <th scope="col">{{ t('datev.ossRules.taxGroup') }}</th>
          <th scope="col">{{ t('datev.ossRules.shipped') }}</th>
          <th scope="col">{{ t('datev.ossRules.shop') }}</th>
          <th scope="col">{{ t('datev.ossRules.status') }}</th>
          <th scope="col" class="position-relative"><span class="d-sr-only">{{ t('datev.ossRules.apply') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="key(row.country, row.group)">
          <td>{{ row.country }} <span class="text-medium-emphasis">{{ row.name }}</span></td>
          <td>{{ row.group.taxGroupName }} ({{ rate(row.group.taxGroupRate) }})</td>
          <td>
            <template v-if="row.group.kind === 'standard'">{{ rate(row.group.expected ?? 0) }}</template>
            <template v-else>
              <v-select
                v-model="chosen[key(row.country, row.group)]"
                :items="row.group.suggestions.map((value) => ({ title: rate(value), value }))"
                :label="t('datev.ossRules.checkPerProduct')"
                density="compact"
                hide-details
                style="min-width: 11rem"
              />
            </template>
          </td>
          <td>{{ shopRates(row.group) }}</td>
          <td>{{ t(`datev.ossRules.statusText.${row.group.status}`) }}</td>
          <td>
            <v-btn
              v-if="row.group.kind === 'standard' ? row.group.canApply : chosen[key(row.country, row.group)] !== undefined"
              size="small"
              variant="tonal"
              :loading="busy"
              :aria-label="t('datev.ossRules.applyFor', { country: row.country, group: row.group.taxGroupName })"
              @click="apply(row.country, row.group)"
            >{{ t('datev.ossRules.apply') }}</v-btn>
          </td>
        </tr>
        <tr v-if="rows.length === 0">
          <td colspan="6">{{ t('datev.ossRules.allOk') }}</td>
        </tr>
      </tbody>
    </v-table>
    <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mt-2" :role="message.type === 'error' ? 'alert' : 'status'">{{ message.text }}</v-alert>

    <v-dialog :model-value="confirm !== null" max-width="560" @update:model-value="(open: boolean) => { if (!open) confirm = null; }">
      <v-card v-if="confirm !== null">
        <v-card-title>{{ confirm ? t('datev.ossRules.confirmOnTitle') : t('datev.ossRules.confirmOffTitle') }}</v-card-title>
        <v-card-text>{{ confirm ? t('datev.ossRules.confirmOn') : t('datev.ossRules.confirmOff') }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="confirm = null">{{ t('datev.chartSwitch.cancel') }}</v-btn>
          <v-btn variant="tonal" color="primary" @click="switchApplied(confirm!)">{{ confirm ? t('datev.ossRules.confirmOnButton') : t('datev.ossRules.confirmOffButton') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </section>
</template>
