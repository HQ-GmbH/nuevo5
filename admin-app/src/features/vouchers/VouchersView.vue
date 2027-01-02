<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Vouchers: list with status and how often they were redeemed; deleting several at once (docs/backend/vouchers.md).
import { mdiDeleteOutline, mdiPlus } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { UsagePreview } from '../../api/types/common';
import type { VoucherDeleteResult, VoucherListItem } from '../../api/types/vouchers';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { formatMoney, formatNumber, formatPercent } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { pluginChecks } from '../../usages';
import { chunks, deletePlan, sendParts } from '../manufacturers/manufacturers';
import { STATUS_COLORS } from './vouchers';

const { t, locale } = useI18n();
const session = useSessionStore();
const router = useRouter();
const ask = useConfirm();

const classicModule = computed(() => findMenuItemByController(session.menu, 'Voucher'));
const columns = computed(() => [
  { key: 'description', title: t('vouchers.column.description') },
  { key: 'status', title: t('vouchers.column.status') },
  { key: 'voucherCode', title: t('vouchers.column.code'), exportColumns: [{ key: 'type', title: t('vouchers.column.type') }, { key: 'mode', title: t('vouchers.column.mode') }, { key: 'voucherCode', title: t('vouchers.column.code') }] },
  { key: 'orderCode', title: t('vouchers.column.orderCode') },
  { key: 'value', title: t('vouchers.column.value'), align: 'end' as const, exportColumns: [{ key: 'value', title: t('vouchers.column.value') }, { key: 'percental', title: t('vouchers.column.percental') }] },
  { key: 'redeemed', title: t('vouchers.column.redeemed'), align: 'end' as const, exportColumns: [{ key: 'redeemed', title: t('vouchers.column.redeemed') }, { key: 'numberOfUnits', title: t('vouchers.column.numberOfUnits') }] },
  { key: 'validFrom', title: t('vouchers.column.validFrom'), format: 'date' as const },
  { key: 'validTo', title: t('vouchers.column.validTo'), format: 'date' as const },
  { key: 'shop', title: t('vouchers.column.shop') },
]);
const filters = computed(() => [
  { key: 'status', title: t('vouchers.column.status'), type: 'select' as const, options: (['active', 'planned', 'expired', 'exhausted', 'no_codes'] as const).map((value) => ({ value, label: t(`vouchers.status.${value}`) })) },
  { key: 'type', title: t('vouchers.column.type'), type: 'select' as const, options: (['discount', 'none'] as const).map((value) => ({ value, label: t(`vouchers.type.${value}`) })) },
  { key: 'mode', title: t('vouchers.column.mode'), type: 'select' as const, options: (['general', 'individual'] as const).map((value) => ({ value, label: t(`vouchers.mode.${value}`) })) },
  { key: 'shopId', title: t('vouchers.column.shop'), entity: 'shop' },
]);

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const deleting = ref(false);
const messages = ref<Array<{ type: 'success' | 'warning' | 'error'; text: string }>>([]);

function row(item: Record<string, unknown>): VoucherListItem {
  return item as unknown as VoucherListItem;
}

async function deleteSelected(): Promise<void> {
  const ids = selected.value.map(Number);
  messages.value = [];
  deleting.value = true;
  try {
    const usages: UsagePreview['data'] = [];
    for (const part of chunks(ids)) {
      usages.push(...(await session.api().get<UsagePreview>(`/usages/voucher?${new URLSearchParams(part.map((id) => ['ids[]', String(id)]))}`)).data);
    }
    const plan = deletePlan(ids, usages);
    const count = plan.free.length + plan.assigned.length;
    const confirmed = await ask(count === 0
      ? { title: t('vouchers.confirm.noneTitle'), text: t('vouchers.confirm.noneText'), confirmLabel: '', blocked: true, usages: pluginChecks(usages) }
      : {
          title: t('vouchers.confirm.title', count),
          text: [
            t('vouchers.confirm.text'),
            ...(plan.assigned.length > 0 ? [t('vouchers.confirm.withCodes', plan.assigned.length)] : []),
            ...(plan.blocked.length > 0 ? [t('vouchers.confirm.blocked', plan.blocked.length)] : []),
          ].join(' '),
          confirmLabel: t('vouchers.delete'),
          danger: true,
        });
    if (!confirmed || count === 0) {
      return;
    }
    const answers: VoucherDeleteResult[] = [];
    try {
      // Separately: only for those with free codes the user has confirmed that the codes go as well
      await sendParts(
        [...chunks(plan.free).map((part) => ({ ids: part, force: false })), ...chunks(plan.assigned).map((part) => ({ ids: part, force: true }))],
        (part) => session.api().post<VoucherDeleteResult>('/vouchers/delete', part),
        answers,
      );
    } finally {
      const deleted = answers.flatMap((answer) => answer.deleted).length;
      const kept = answers.flatMap((answer) => answer.inUse).map((item) => item.description);
      if (deleted > 0) {
        messages.value.push({ type: 'success', text: t('vouchers.deleted', deleted) });
      }
      if (kept.length > 0) {
        messages.value.push({ type: 'warning', text: t('vouchers.kept', { names: kept.join(', ') }) });
      }
      selected.value = [];
      await list.value?.reload();
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    messages.value.push({ type: 'error', text: t(error.problem.code === 'busy' ? 'vouchers.problem.busy' : problemKey(error.problem)) });
  } finally {
    deleting.value = false;
  }
}
</script>

<template>
  <PageHeader
    :title="t('vouchers.title')"
    :subtitle="t('vouchers.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn v-if="session.can('voucher', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'voucher-new' }">{{ t('vouchers.create') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-for="message in messages" :key="message.text" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>

  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/vouchers"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('vouchers.search')"
    :empty-text="t('vouchers.empty')"
    url-state=""
    column-chooser
    :exportable="session.can('voucher', 'export')"
    :selectable="session.can('voucher', 'delete')"
    clickable
    @select="(item) => router.push({ name: 'voucher', params: { id: String(row(item).id) } })"
  >
    <template #bulk>
      <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="deleting" @click="deleteSelected">{{ t('vouchers.deleteSelected') }}</v-btn>
    </template>
    <template #item.description="{ item }">
      <router-link :to="{ name: 'voucher', params: { id: String(row(item).id) } }" class="row-link" @click.stop>{{ row(item).description || row(item).orderCode }}</router-link>
    </template>
    <template #item.status="{ item }">
      <v-chip size="small" variant="tonal" :color="STATUS_COLORS[row(item).status]">{{ t(`vouchers.status.${row(item).status}`) }}</v-chip>
    </template>
    <template #item.voucherCode="{ item }">
      {{ row(item).mode === 'individual' ? t('vouchers.mode.individual') : row(item).voucherCode }}
    </template>
    <template #item.value="{ item }">
      {{ row(item).percental ? formatPercent(row(item).value, locale) : formatMoney(row(item).value, row(item).currency, locale) }}
    </template>
    <template #item.redeemed="{ item }">
      {{ t('vouchers.redeemedOf', { redeemed: formatNumber(row(item).redeemed, 0, locale), total: formatNumber(row(item).numberOfUnits, 0, locale) }) }}
    </template>
    <template #item.shop="{ item }">
      {{ row(item).shop ?? t('vouchers.allShops') }}
    </template>
  </ResourceList>
</template>
