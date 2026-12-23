<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Manufacturers: list with logo, number of articles and missing details for product safety; deleting several at once
// (docs/backend/manufacturers.md).
import { mdiDeleteOutline, mdiOpenInNew, mdiPlus } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { UsagePreview } from '../../api/types/common';
import type { ManufacturerDeleteResult, ManufacturerListItem } from '../../api/types/manufacturers';
import MediaPreview from '../../components/MediaPreview.vue';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { findMenuItemByController } from '../../legacy';
import { isExternalAddress } from '../../media';
import { useSessionStore } from '../../stores/session';
import { pluginChecks } from '../../usages';
import { chunks, deletePlan, sendParts } from './manufacturers';

const { t } = useI18n();
const session = useSessionStore();
const router = useRouter();
const ask = useConfirm();

const classicModule = computed(() => findMenuItemByController(session.menu, 'Supplier'));
const columns = computed(() => [
  { key: 'logo', title: t('manufacturers.column.logo'), exportColumns: [] },
  { key: 'name', title: t('manufacturers.column.name') },
  { key: 'articles', title: t('manufacturers.column.articles'), format: 'number' as const },
  { key: 'link', title: t('manufacturers.column.link') },
  { key: 'description', title: t('manufacturers.column.description') },
  { key: 'gpsrMissing', title: t('manufacturers.column.gpsr') },
  { key: 'changed', title: t('manufacturers.column.changed'), format: 'date' as const },
]);
const filters = computed(() => (['hasArticles', 'hasLogo', 'gpsrIncomplete'] as const).map((key) => ({ key, title: t(`manufacturers.filter.${key}`), type: 'boolean' as const })));

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const deleting = ref(false);
const messages = ref<Array<{ type: 'success' | 'warning' | 'error'; text: string }>>([]);

function row(item: Record<string, unknown>): ManufacturerListItem {
  return item as unknown as ManufacturerListItem;
}

async function deleteSelected(): Promise<void> {
  const ids = selected.value.map(Number);
  messages.value = [];
  deleting.value = true;
  try {
    const usages: UsagePreview['data'] = [];
    for (const part of chunks(ids)) {
      usages.push(...(await session.api().get<UsagePreview>(`/usages/manufacturer?${new URLSearchParams(part.map((id) => ['ids[]', String(id)]))}`)).data);
    }
    const plan = deletePlan(ids, usages);
    const count = plan.free.length + plan.assigned.length;
    const confirmed = await ask(count === 0
      ? { title: t('manufacturers.confirm.noneTitle'), text: t('manufacturers.confirm.noneText'), confirmLabel: '', blocked: true, usages: pluginChecks(usages) }
      : {
          title: t('manufacturers.confirm.title', count),
          text: [
            t('manufacturers.confirm.text'),
            ...(plan.assigned.length > 0 ? [t('manufacturers.confirm.assigned', plan.assigned.length)] : []),
            ...(plan.blocked.length > 0 ? [t('manufacturers.confirm.blocked', plan.blocked.length)] : []),
          ].join(' '),
          confirmLabel: t('manufacturers.delete'),
          danger: true,
        });
    if (!confirmed || count === 0) {
      return;
    }
    const answers: ManufacturerDeleteResult[] = [];
    try {
      // Separately: only for the assigned ones the user has confirmed that the assignments go as well
      await sendParts(
        [...chunks(plan.free).map((part) => ({ ids: part, force: false })), ...chunks(plan.assigned).map((part) => ({ ids: part, force: true }))],
        (part) => session.api().post<ManufacturerDeleteResult>('/manufacturers/delete', part),
        answers,
      );
    } finally {
      const deleted = answers.flatMap((answer) => answer.deleted).length;
      const kept = answers.flatMap((answer) => answer.inUse).map((item) => item.name);
      if (deleted > 0) {
        messages.value.push({ type: 'success', text: t('manufacturers.deleted', deleted) });
      }
      if (kept.length > 0) {
        messages.value.push({ type: 'warning', text: t('manufacturers.kept', { names: kept.join(', ') }) });
      }
      selected.value = [];
      await list.value?.reload();
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    messages.value.push({ type: 'error', text: t(problemKey(error.problem)) });
  } finally {
    deleting.value = false;
  }
}
</script>

<template>
  <PageHeader
    :title="t('manufacturers.title')"
    :subtitle="t('manufacturers.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn v-if="session.can('supplier', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'manufacturer-new' }">{{ t('manufacturers.create') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-for="message in messages" :key="message.text" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>

  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/manufacturers"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('manufacturers.search')"
    :empty-text="t('manufacturers.empty')"
    url-state=""
    column-chooser
    exportable
    :selectable="session.can('supplier', 'delete')"
    clickable
    @select="(item) => router.push({ name: 'manufacturer', params: { id: String(row(item).id) } })"
  >
    <template #bulk>
      <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="deleting" @click="deleteSelected">{{ t('manufacturers.deleteSelected') }}</v-btn>
    </template>
    <template #item.logo="{ item }">
      <MediaPreview v-if="row(item).logo" :medium="row(item).logo!" :size="40" />
      <span v-else aria-hidden="true">–</span>
    </template>
    <template #item.name="{ item }">
      <router-link :to="{ name: 'manufacturer', params: { id: String(row(item).id) } }" class="row-link" @click.stop>{{ row(item).name }}</router-link>
    </template>
    <template #item.articles="{ item }">
      <router-link
        v-if="row(item).articles > 0 && session.can('article', 'read')"
        :to="{ name: 'articles', query: { manufacturer: String(row(item).id) } }"
        class="row-link"
        :aria-label="`${row(item).articles}: ${t('manufacturers.showArticles', { name: row(item).name })}`"
        @click.stop
      >{{ row(item).articles }}</router-link>
      <template v-else>{{ row(item).articles }}</template>
    </template>
    <template #item.link="{ item }">
      <a v-if="row(item).link && isExternalAddress(row(item).link!)" :href="row(item).link!" target="_blank" rel="noopener noreferrer" class="row-link font-weight-regular" @click.stop>
        {{ row(item).link }}<v-icon :icon="mdiOpenInNew" size="14" class="ms-1" aria-hidden="true" /><span class="d-sr-only">{{ t('manufacturers.newWindow') }}</span>
      </a>
      <template v-else>{{ row(item).link }}</template>
    </template>
    <template #item.gpsrMissing="{ item }">
      <span v-if="row(item).gpsrMissing.length === 0">{{ t('manufacturers.complete') }}</span>
      <v-chip v-for="key in row(item).gpsrMissing" :key="key" size="small" color="warning" variant="tonal" class="me-1 my-1">{{ t(`manufacturers.missing.${key}`) }}</v-chip>
    </template>
  </ResourceList>
</template>
