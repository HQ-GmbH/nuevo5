<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Individual codes of a voucher: how many are free, reserved and redeemed, the list with export, creating codes with
// progress, and changing the state of one code (docs/backend/vouchers.md).
import { mdiAutorenew } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { Voucher, VoucherCode, VoucherCodeRun } from '../../api/types/vouchers';
import ResourceList from '../../components/ResourceList.vue';
import RunProgress from '../../components/RunProgress.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import VoucherCodesDialog from './VoucherCodesDialog.vue';

const props = defineProps<{ voucher: Voucher }>();
/** Numbers of the voucher have changed; the page loads them again */
const emit = defineEmits<{ changed: [] }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const canGenerate = computed(() => session.can('voucher', 'generate'));
const codes = computed(() => props.voucher.codes ?? { total: 0, free: 0, reserved: 0, redeemed: 0, inCart: 0 });
const number = (value: number): string => formatNumber(value, 0, locale.value);
const columns = computed(() => [
  { key: 'code', title: t('vouchers.codes.column.code') },
  { key: 'state', title: t('vouchers.codes.column.state') },
  { key: 'customerNumber', title: t('vouchers.codes.column.customerNumber') },
  { key: 'firstName', title: t('vouchers.codes.column.firstName') },
  { key: 'lastName', title: t('vouchers.codes.column.lastName') },
  ...(canGenerate.value ? [{ key: 'action', title: t('vouchers.codes.column.actions'), exportColumns: [] }] : []),
]);
const filters = computed(() => [
  { key: 'state', title: t('vouchers.codes.column.state'), type: 'select' as const, options: (['free', 'reserved', 'redeemed'] as const).map((value) => ({ value, label: t(`vouchers.codes.state.${value}`) })) },
]);

const list = ref<{ reload: () => Promise<void> } | null>(null);
const progress = ref<{ reload: () => Promise<void> } | null>(null);
const dialog = ref(false);
const busy = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);

function row(item: Record<string, unknown>): VoucherCode {
  return item as unknown as VoucherCode;
}

function refresh(): void {
  void list.value?.reload();
  emit('changed');
}

function report(created: number, removed: number): void {
  message.value = { type: 'success', text: [t('vouchers.codes.done', created), ...(removed > 0 ? [t('vouchers.codes.removed', removed)] : [])].join(' ') };
}

function started(run: VoucherCodeRun): void {
  message.value = null;
  if (run.finished) {
    report(run.created, run.removed);
  }
  refresh();
}

function finished(run: { status: string; result: Record<string, unknown> | null }): void {
  if (run.status === 'cancelled') {
    message.value = { type: 'success', text: t('vouchers.codes.cancelled') };
  } else {
    report(Number(run.result?.created ?? 0), Number(run.result?.removed ?? 0));
  }
  refresh();
}

/** Sends a change and shows a problem; false if it failed. */
async function send(action: () => Promise<unknown>): Promise<boolean> {
  busy.value = true;
  message.value = null;
  try {
    await action();
    return true;
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    const own = `vouchers.problem.${error.problem.code}`;
    message.value = { type: 'error', text: t(te(own) ? own : problemKey(error.problem)) };
    return false;
  } finally {
    busy.value = false;
  }
}

async function toggle(code: VoucherCode): Promise<void> {
  const redeemed = code.state !== 'redeemed';
  const texts = redeemed ? 'redeem' : 'release';
  if (busy.value || !(await ask({ title: t(`vouchers.codes.${texts}Title`, { code: code.code }), text: t(`vouchers.codes.${texts}Text`), confirmLabel: t('vouchers.codes.yes') }))) {
    return;
  }
  if (await send(() => session.api().put(`/vouchers/${props.voucher.id}/codes/${code.id}`, { redeemed }))) {
    refresh();
  }
}

async function cancelRun(): Promise<void> {
  const { run } = props.voucher;
  if (run === null) {
    return;
  }
  if (await ask({ title: t('vouchers.codes.cancelTitle'), text: t('vouchers.codes.cancelText'), confirmLabel: t('vouchers.codes.yes'), danger: true })) {
    await send(() => session.api().post(`/vouchers/${props.voucher.id}/codes/runs/${run.id}/cancel`, {}));
  }
  await progress.value?.reload();
}

async function resumeRun(): Promise<void> {
  const { run } = props.voucher;
  if (run !== null) {
    await send(() => session.api().post(`/vouchers/${props.voucher.id}/codes/runs/${run.id}/resume`, {}));
    emit('changed');
    await progress.value?.reload();
  }
}
</script>

<template>
  <p v-if="codes.total === 0 && voucher.run === null" class="mb-2">{{ t('vouchers.codes.none') }}</p>
  <template v-else>
    <p>{{ t('vouchers.codes.counts', { total: number(codes.total), free: number(codes.free), reserved: number(codes.reserved), redeemed: number(codes.redeemed) }) }}</p>
    <p v-if="codes.inCart > 0">{{ t('vouchers.codes.inCart', codes.inCart) }}</p>
    <p class="text-body-2 text-medium-emphasis mb-2">{{ t('vouchers.codes.explain') }}</p>
  </template>

  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="my-3" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>

  <template v-if="voucher.run">
    <RunProgress
      ref="progress"
      run-type="voucher_codes"
      :run-id="voucher.run.id"
      :title="t(voucher.run.mode === 'replace' ? 'vouchers.codes.progressReplace' : 'vouchers.codes.progress')"
      :stoppable="canGenerate"
      :stopped-hint="canGenerate ? t('vouchers.codes.stopped') : undefined"
      class="my-3"
      @stop="cancelRun"
      @finished="finished"
    />
    <div v-if="canGenerate && !voucher.run.background" class="d-flex flex-wrap ga-2 mb-3">
      <v-btn variant="tonal" :loading="busy" @click="resumeRun">{{ t('vouchers.codes.resume') }}</v-btn>
      <v-btn variant="text" :disabled="busy" @click="cancelRun">{{ t('vouchers.codes.cancel') }}</v-btn>
    </div>
  </template>
  <v-btn v-else-if="canGenerate" color="primary" variant="tonal" :prepend-icon="mdiAutorenew" class="my-2" @click="dialog = true">{{ t('vouchers.codes.generate') }}</v-btn>
  <VoucherCodesDialog v-if="canGenerate" v-model:open="dialog" :voucher-id="voucher.id" :codes="codes" @started="started" />

  <template v-if="codes.total > 0">
    <h3 class="text-subtitle-1 mt-4 mb-2">{{ t('vouchers.codes.list') }}</h3>
    <!-- not in the address: the search also finds names of customers -->
    <ResourceList
      ref="list"
      :resource="`/vouchers/${voucher.id}/codes`"
      item-key="id"
      :columns="columns"
      :filters="filters"
      :search-label="t('vouchers.codes.search')"
      :empty-text="t('vouchers.codes.empty')"
      :exportable="session.can('voucher', 'export')"
    >
      <template #item.code="{ item }"><code>{{ row(item).code }}</code></template>
      <template #item.state="{ item }">
        <v-chip size="small" variant="tonal" :color="row(item).state === 'free' ? 'success' : row(item).state === 'reserved' ? 'info' : 'grey'">{{ t(`vouchers.codes.state.${row(item).state}`) }}</v-chip>
        <v-chip v-if="row(item).inCart && row(item).state !== 'redeemed'" size="small" variant="tonal" class="ms-1">{{ t('vouchers.codes.cart') }}</v-chip>
      </template>
      <template #item.customerNumber="{ item }">
        <router-link v-if="row(item).customerId !== null && session.can('customer', 'detail')" :to="{ name: 'customer', params: { id: String(row(item).customerId) } }" class="row-link">{{ row(item).customerNumber || row(item).customerId }}</router-link>
        <template v-else>{{ row(item).customerNumber }}</template>
      </template>
      <template #item.action="{ item }">
        <v-btn
          size="small"
          variant="text"
          :disabled="busy"
          :aria-label="t(row(item).state === 'redeemed' ? 'vouchers.codes.releaseFor' : 'vouchers.codes.redeemFor', { code: row(item).code })"
          @click="toggle(row(item))"
        >{{ t(row(item).state === 'redeemed' ? 'vouchers.codes.release' : 'vouchers.codes.redeem') }}</v-btn>
      </template>
    </ResourceList>
  </template>
</template>
