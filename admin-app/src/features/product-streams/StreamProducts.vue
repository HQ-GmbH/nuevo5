<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Articles of a stream chosen by hand; adding and removing takes effect at once, as in the classic module.
import { mdiClose, mdiPlus } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import EntityField from '../../components/EntityField.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{ streamId: number; readonly: boolean }>();
const { t } = useI18n();
const session = useSessionStore();

const list = ref<{ reload: () => Promise<void> } | null>(null);
const chosen = ref<number[]>([]);
const busy = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const columns = computed(() => [
  { key: 'number', title: t('productStreams.number') },
  { key: 'name', title: t('productStreams.articleName'), link: (item: Record<string, unknown>) => ({ name: 'article', params: { id: String(item.id) } }) },
  { key: 'manufacturer', title: t('productStreams.manufacturer') },
  { key: 'stock', title: t('productStreams.stock'), format: 'number' as const },
  { key: 'active', title: t('productStreams.active'), format: 'boolean' as const },
  ...(props.readonly ? [] : [{ key: 'id', title: t('productStreams.actions'), align: 'end' as const, exportColumns: [] }]),
]);

async function change(work: () => Promise<string>): Promise<void> {
  if (busy.value) {
    return;
  }
  busy.value = true;
  message.value = null;
  try {
    message.value = { type: 'success', text: await work() };
  } catch {
    message.value = { type: 'error', text: t('productStreams.productsFailed') };
  } finally {
    busy.value = false;
    await list.value?.reload();
  }
}

function add(): Promise<void> {
  return change(async () => {
    const { added } = await session.api().post<{ added: number }>(`/product-streams/${props.streamId}/products`, { articleIds: chosen.value });
    chosen.value = [];

    return t('productStreams.added', { count: added }, added);
  });
}

function remove(item: Record<string, unknown>): Promise<void> {
  return change(async () => {
    await session.api().delete(`/product-streams/${props.streamId}/products/${item.id}`);

    return t('productStreams.removed', { name: item.name });
  });
}
</script>

<template>
  <p class="text-body-medium mt-0 mb-3">{{ t('productStreams.productsIntro') }}</p>
  <div v-if="!readonly" class="mb-4">
    <EntityField
      :model-value="chosen"
      type="article"
      multiple
      :label="t('productStreams.addLabel')"
      :hint="t('productStreams.addHint')"
      :disabled="busy"
      @update:model-value="chosen = $event as number[]"
    />
    <v-btn class="mt-2" color="primary" variant="tonal" :prepend-icon="mdiPlus" :loading="busy" :disabled="chosen.length === 0" @click="add">{{ t('productStreams.add') }}</v-btn>
  </div>
  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" :role="message.type === 'error' ? 'alert' : 'status'">{{ message.text }}</v-alert>
  <ResourceList ref="list" :resource="`/product-streams/${streamId}/products`" item-key="id" :columns="columns" :empty-text="t('productStreams.productsEmpty')" exportable>
    <template #item.id="{ item }">
      <v-btn :icon="mdiClose" variant="text" size="small" :disabled="busy" :aria-label="t('productStreams.removeProduct', { name: item.name })" :title="t('productStreams.removeProduct', { name: item.name })" @click="remove(item)" />
    </template>
  </ResourceList>
</template>
