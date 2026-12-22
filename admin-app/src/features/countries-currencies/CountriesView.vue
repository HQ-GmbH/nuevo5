<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Countries: list with delivery and tax at a glance, changing several at once.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { CountryListItem } from '../../api/types/countries-currencies';
import EntityField from '../../components/EntityField.vue';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import ConsequencesDialog from './ConsequencesDialog.vue';
import { errorKey, moduleProblemKey, zoneName } from './helpers';
import { useConsequences } from './record';

const { t, te } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));
const canUpdate = computed(() => session.can('config', 'update'));

const columns = computed(() => [
  { key: 'name', title: t('countries.name'), link: (item: CountryListItem) => ({ name: 'country', params: { id: item.id } }) },
  { key: 'iso', title: t('countries.iso') },
  { key: 'areaId', title: t('countries.area'), exportColumns: [{ key: 'areaName', title: t('countries.area') }] },
  { key: 'active', title: t('baseData.active') },
  { key: 'allowShipping', title: t('countries.shipping') },
  { key: 'taxFree', title: t('countries.taxColumn'), exportColumns: [{ key: 'taxFree', title: t('countries.taxFree') }, { key: 'taxFreeUstId', title: t('countries.taxFreeUstId') }] },
  { key: 'stateCount', title: t('countries.states'), format: 'number' as const },
  { key: 'position', title: t('baseData.position'), format: 'number' as const },
]);
const filters = computed(() => [
  { key: 'active', title: t('baseData.active'), type: 'boolean' as const },
  { key: 'allowShipping', title: t('countries.allowShipping'), type: 'boolean' as const },
  { key: 'areaId', title: t('countries.area'), type: 'entity' as const, entity: 'country-area' },
]);

function tax(item: CountryListItem): string {
  return t(`countries.tax.${item.taxFree ? 'free' : item.taxFreeUstId ? 'vatId' : 'with'}`);
}

// Several at once

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const busy = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const { question, take, confirmed } = useConsequences();
const ACTIONS = { activate: { active: true }, deactivate: { active: false }, allow: { allowShipping: true }, forbid: { allowShipping: false } };
type Action = keyof typeof ACTIONS;
const actions = Object.keys(ACTIONS) as Action[];

async function send(set: Partial<Pick<CountryListItem, 'active' | 'allowShipping' | 'areaId'>>): Promise<boolean> {
  busy.value = true;
  message.value = null;
  const ids = selected.value.map(Number);
  try {
    return await confirmed(async (agreed) => {
      try {
        const { updated } = await session.api().post<{ updated: number }>('/countries/batch', { ids, set, ...(agreed ? { confirmed: true } : {}) });
        message.value = { type: 'success', text: t('countries.batch.done', updated) };
        selected.value = [];
        await list.value?.reload();

        return true;
      } catch (error) {
        if (!(error instanceof ApiError)) {
          throw error;
        }
        take(error.problem);
        const code = error.problem.errors?.[0]?.code;
        message.value = { type: 'error', text: t(code !== undefined ? errorKey(code, te) : moduleProblemKey(error.problem) ?? problemKey(error.problem)) };

        return false;
      }
    });
  } finally {
    busy.value = false;
  }
}

async function run(action: Action): Promise<void> {
  if (await ask({ title: t('countries.batch.question', selected.value.length), text: t(`countries.batch.text.${action}`), confirmLabel: t(`countries.batch.${action}`) })) {
    await send(ACTIONS[action]);
  }
}

const choosingArea = ref(false);
returnFocus(choosingArea);
const areaId = ref<number | null>(null);
const areaMissing = ref(false);

function chooseArea(): void {
  areaId.value = null;
  areaMissing.value = false;
  choosingArea.value = true;
}

async function applyArea(): Promise<void> {
  areaMissing.value = areaId.value === null;
  if (areaId.value !== null) {
    choosingArea.value = false;
    await send({ areaId: areaId.value });
  }
}
</script>

<template>
  <PageHeader
    :title="t('countries.title')"
    :subtitle="t('countries.intro')"
    preview
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template v-if="session.can('config', 'create')" #actions>
      <v-btn color="primary" variant="flat" :to="{ name: 'country-new' }">{{ t('countries.create') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>

  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/countries"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('countries.search')"
    url-state=""
    exportable
    :selectable="canUpdate"
    :empty-text="t('countries.empty')"
  >
    <template #bulk>
      <v-menu>
        <template #activator="{ props: activator }">
          <v-btn v-bind="activator" variant="tonal" size="small" :loading="busy">{{ t('countries.batch.actions') }}</v-btn>
        </template>
        <v-list density="compact">
          <v-list-item v-for="action in actions" :key="action" :title="t(`countries.batch.${action}`)" @click="run(action)" />
          <v-list-item :title="t('countries.batch.area')" @click="chooseArea" />
        </v-list>
      </v-menu>
    </template>
    <template #item.areaId="{ item }">{{ item.areaName ? zoneName(item.areaName) : '–' }}</template>
    <template #item.active="{ item }">{{ t(item.active ? 'baseData.yes' : 'baseData.no') }}</template>
    <template #item.allowShipping="{ item }">
      {{ t(item.allowShipping ? 'baseData.yes' : 'baseData.no') }}
      <v-chip v-if="item.active && item.allowShipping && item.shippingMethodCount === 0" size="small" color="warning" variant="tonal" class="ms-1">{{ t('countries.noShippingMethodShort') }}</v-chip>
    </template>
    <template #item.taxFree="{ item }">{{ tax(item) }}</template>
  </ResourceList>

  <v-dialog v-model="choosingArea" max-width="480" aria-labelledby="countries-area-title">
    <v-card>
      <v-card-title id="countries-area-title" tag="h2">{{ t('countries.batch.areaTitle', selected.length) }}</v-card-title>
      <v-card-text>
        <form id="countries-area-form" @submit.prevent="applyArea">
          <EntityField v-model="areaId" type="country-area" :label="`${t('countries.area')} *`" :error-messages="areaMissing ? [t('form.error.required')] : []" />
        </form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="choosingArea = false">{{ t('confirm.cancel') }}</v-btn>
        <v-btn type="submit" form="countries-area-form" color="primary" variant="flat">{{ t('countries.batch.apply') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
  <ConsequencesDialog :question="question" />
</template>
