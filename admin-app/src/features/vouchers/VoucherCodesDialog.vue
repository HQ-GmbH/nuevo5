<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Creating individual codes: number, what happens to the existing ones, and their structure with examples.
import { mdiRefresh } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { VoucherCodeCounts, VoucherCodeRun } from '../../api/types/vouchers';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { exampleCode, LIMITS, patternProblem, replacePlan } from './vouchers';

const props = defineProps<{ voucherId: number; codes: VoucherCodeCounts }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ started: [run: VoucherCodeRun] }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
returnFocus(open);

const EXAMPLES = 3;
const count = ref('100');
const mode = ref<'append' | 'replace'>('append');
const ownPattern = ref(false);
const pattern = ref('');
const sending = ref(false);
const error = ref<string | null>(null);

const plan = computed(() => replacePlan(props.codes));
const number = (value: number): string => formatNumber(value, 0, locale.value);
const wanted = computed(() => {
  const text = (count.value ?? '').replace(/[.,\s]/gu, '');
  const value = /^\d{1,7}$/.test(text) ? Number(text) : 0;
  return value >= 1 && value <= LIMITS.codesPerRun ? value : null;
});
const usedPattern = computed(() => (ownPattern.value ? (pattern.value ?? '').trim() : ''));
const problem = computed(() => {
  if (!ownPattern.value) {
    return null;
  }
  return usedPattern.value === '' ? 'invalid' : patternProblem(usedPattern.value, props.codes.total + (wanted.value ?? 1));
});

const turn = ref(0);
const examples = computed(() => (turn.value >= 0 && problem.value !== 'invalid' ? Array.from({ length: EXAMPLES }, () => exampleCode(usedPattern.value)) : []));

watch(open, (value) => {
  if (value) {
    error.value = null;
    mode.value = 'append';
  }
});

async function submit(): Promise<void> {
  if (wanted.value === null || problem.value !== null || sending.value) {
    return;
  }
  if (mode.value === 'replace' && plan.value.removed > 0 && !(await ask({
    title: t('vouchers.dialog.replaceTitle'),
    text: t('vouchers.dialog.replaceText', { removed: number(plan.value.removed) }),
    confirmLabel: t('vouchers.dialog.replaceConfirm'),
    danger: true,
  }))) {
    return;
  }
  sending.value = true;
  error.value = null;
  try {
    const run = await session.api().post<VoucherCodeRun>(`/vouchers/${props.voucherId}/codes/runs`, { mode: mode.value, count: wanted.value, pattern: usedPattern.value || null });
    open.value = false;
    emit('started', run);
  } catch (failure) {
    if (!(failure instanceof ApiError)) {
      throw failure;
    }
    const field = failure.problem.errors?.[0]?.code;
    const own = `vouchers.problem.${failure.problem.code}`;
    error.value = field === 'too_simple' || field === 'invalid' ? t(`vouchers.dialog.${field}`) : t(te(own) ? own : problemKey(failure.problem));
  } finally {
    sending.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable :persistent="sending" aria-labelledby="voucher-codes-title">
    <v-card>
      <v-card-title id="voucher-codes-title" tag="h2" class="text-wrap">{{ t('vouchers.dialog.title') }}</v-card-title>
      <v-card-text>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-4" role="alert">{{ error }}</v-alert>
        <v-form @submit.prevent="submit">
          <v-text-field
            v-model="count"
            inputmode="numeric"
            maxlength="9"
            :label="t('vouchers.dialog.count')"
            :hint="t('vouchers.dialog.countHint')"
            persistent-hint
            :error-messages="wanted === null ? [t('vouchers.dialog.countInvalid')] : []"
            class="mb-4"
          />
          <v-radio-group v-if="codes.total > 0" v-model="mode" :label="t('vouchers.dialog.mode')" class="mb-2">
            <v-radio value="append" :label="t('vouchers.dialog.append')" />
            <v-radio value="replace" :label="t('vouchers.dialog.replace')" />
            <template v-if="mode === 'replace'" #details>
              {{ t('vouchers.dialog.replaceHint', { removed: number(plan.removed), kept: number(plan.kept) }) }}
            </template>
          </v-radio-group>
          <v-switch v-model="ownPattern" color="primary" :label="t('vouchers.dialog.ownPattern')" hide-details class="mb-2" />
          <v-text-field
            v-if="ownPattern"
            v-model="pattern"
            :maxlength="LIMITS.pattern"
            autocomplete="off"
            spellcheck="false"
            :label="t('vouchers.dialog.pattern')"
            :hint="t('vouchers.dialog.patternHint')"
            persistent-hint
            :error-messages="problem !== null && usedPattern !== '' ? [t(`vouchers.dialog.${problem}`)] : []"
            class="mb-4"
          />
          <div v-if="examples.length > 0" class="mt-2">
            <p id="voucher-examples" class="text-body-2 mb-1">{{ t('vouchers.dialog.examples') }}</p>
            <ul aria-labelledby="voucher-examples" class="examples">
              <li v-for="(example, index) in examples" :key="index"><code>{{ example }}</code></li>
            </ul>
            <v-btn size="small" variant="text" :prepend-icon="mdiRefresh" @click="turn += 1">{{ t('vouchers.dialog.otherExamples') }}</v-btn>
          </div>
        </v-form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="sending" @click="open = false">{{ t('vouchers.dialog.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" :loading="sending" :disabled="wanted === null || problem !== null" @click="submit">{{ t('vouchers.dialog.submit') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.examples {
  list-style: none;
  padding: 0;
  overflow-wrap: anywhere;
}
</style>
