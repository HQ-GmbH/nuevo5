<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Forms of the shop: list with copying and deleting one or several (docs/backend/forms.md).
import { mdiContentCopy, mdiDeleteOutline, mdiPlus } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { UsagePreview } from '../../api/types/common';
import type { ShopForm, ShopFormDeleteResult, ShopFormListItem } from '../../api/types/forms';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey } from '../../composables/useSave';
import { shopTitle, useShops } from '../../composables/useShops';
import { findMenuItemByController } from '../../legacy';
import type { ListFilter } from '../../lists';
import { useSessionStore } from '../../stores/session';
import { pluginChecks } from '../../usages';
import { chunks, deletePlan, sendParts } from '../manufacturers/manufacturers';
import { copyName } from './forms';

const { t } = useI18n();
const session = useSessionStore();
const router = useRouter();
const ask = useConfirm();
const { shops } = useShops();

const classicModule = computed(() => findMenuItemByController(session.menu, 'Form'));
const mayWrite = computed(() => session.can('form', 'createupdate'));
const mayDelete = computed(() => session.can('form', 'delete'));

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const working = ref(false);
const messages = ref<Array<{ type: 'success' | 'warning' | 'error'; text: string }>>([]);
const row = (item: unknown): ShopFormListItem => item as ShopFormListItem;

const columns = computed(() => [
  { key: 'name', title: t('forms.field.name'), link: (item: Record<string, unknown>) => ({ name: 'form', params: { id: String(item.id) } }) },
  { key: 'email', title: t('forms.field.email') },
  { key: 'fieldCount', title: t('forms.fieldCount'), align: 'end' as const },
  { key: 'shops', title: t('forms.field.shops') },
  { key: 'active', title: t('forms.field.active'), format: 'boolean' as const },
  { key: 'id', title: t('forms.id') },
  ...(mayWrite.value || mayDelete.value ? [{ key: 'actions', title: t('forms.actions'), align: 'end' as const, exportColumns: [] }] : []),
]);
const filters = computed<ListFilter[]>(() => [
  { key: 'active', title: t('forms.field.active') },
  { key: 'shopId', title: t('forms.shop'), type: 'select', options: shops.value.map((shop) => ({ value: shop.id, label: shopTitle(shop) })) },
]);

const { remove, busy, error } = useDelete({
  type: 'form',
  path: (id) => `/forms/${id}`,
  text: () => t('forms.delete.text'),
  done: () => {
    selected.value = [];
    void list.value?.reload();
  },
});

/** Runs a step; what the API refuses becomes a message. */
async function run(step: () => Promise<void>): Promise<void> {
  if (working.value) {
    return;
  }
  messages.value = [];
  working.value = true;
  try {
    await step();
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    messages.value.push({ type: 'error', text: t(problemKey(e.problem)) });
  } finally {
    working.value = false;
  }
}

function copy(form: ShopFormListItem): Promise<void> {
  return run(async () => {
    const created = await session.api().post<ShopForm>(`/forms/${form.id}/duplicate`, { name: copyName(t('forms.copyOf', { name: form.name })) });
    await router.push({ name: 'form', params: { id: String(created.id) } });
  });
}

function deleteSelected(): Promise<void> {
  return run(async () => {
    const ids = selected.value.map(Number);
    const usages: UsagePreview['data'] = [];
    for (const part of chunks(ids)) {
      usages.push(...(await session.api().get<UsagePreview>(`/usages/form?${new URLSearchParams(part.map((id) => ['ids[]', String(id)]))}`)).data);
    }
    const plan = deletePlan(ids, usages);
    const count = plan.free.length + plan.assigned.length;
    const confirmed = await ask({
      title: count === 0 ? t('forms.confirm.noneTitle') : t('forms.confirm.title', count),
      text: [
        t(count === 0 ? 'forms.confirm.noneText' : 'forms.delete.text'),
        ...(plan.assigned.length > 0 ? [t('forms.confirm.linked', plan.assigned.length)] : []),
      ].join(' '),
      confirmLabel: t('forms.delete.action'),
      danger: true,
      blocked: count === 0,
      usages: count === 0 ? pluginChecks(usages) : usages.filter((item) => plan.assigned.includes(item.id)).flatMap((item) => item.usages),
    });
    if (!confirmed || count === 0) {
      return;
    }
    const answers: ShopFormDeleteResult[] = [];
    try {
      // Separately: only for those with links the user has confirmed that the links lead nowhere afterwards
      await sendParts(
        [...chunks(plan.free).map((part) => ({ ids: part, force: false })), ...chunks(plan.assigned).map((part) => ({ ids: part, force: true }))],
        (part) => session.api().post<ShopFormDeleteResult>('/forms/delete', part),
        answers,
      );
    } finally {
      const deleted = answers.flatMap((answer) => answer.deleted).length;
      const kept = answers.flatMap((answer) => answer.inUse).map((item) => item.name);
      if (deleted > 0) {
        messages.value.push({ type: 'success', text: t('forms.deleted', deleted) });
      }
      if (kept.length > 0) {
        messages.value.push({ type: 'warning', text: t('forms.kept', { names: kept.join(', ') }) });
      }
      selected.value = [];
      await list.value?.reload();
    }
  });
}
</script>

<template>
  <PageHeader :title="t('forms.title')" :subtitle="t('forms.intro')" :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null">
    <template #actions>
      <v-btn v-if="mayWrite" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'form-new' }">{{ t('forms.create') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
  <v-alert v-for="message in messages" :key="message.text" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>

  <ResourceList ref="list" v-model:selected="selected" resource="/forms" item-key="id" :columns="columns" :filters="filters" :search-label="t('forms.search')" :empty-text="t('forms.empty')" url-state="" column-chooser exportable :selectable="mayDelete">
    <template #bulk>
      <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="working" @click="deleteSelected">{{ t('forms.deleteSelected') }}</v-btn>
    </template>
    <template #[`item.shops`]="{ item }">{{ row(item).shops.join(', ') || t('forms.allShops') }}</template>
    <template #[`item.actions`]="{ item }">
      <v-btn v-if="mayWrite" :icon="mdiContentCopy" size="small" variant="text" :disabled="working" :aria-label="t('forms.copyNamed', { name: row(item).name })" :title="t('forms.copy')" @click="copy(row(item))" />
      <v-btn v-if="mayDelete" :icon="mdiDeleteOutline" size="small" variant="text" :disabled="busy || working" :aria-label="t('forms.removeNamed', { name: row(item).name })" :title="t('forms.delete.action')" @click="remove(row(item).id, row(item).name)" />
    </template>
  </ResourceList>
</template>
