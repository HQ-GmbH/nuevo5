<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Values of a property: list with image, adding several at once, editing in a dialog, order.
import { mdiDeleteOutline, mdiPencilOutline, mdiPlus, mdiSort } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PropertyGroupDetail, PropertyValueRow } from '../../api/types/properties';
import MediaPreview from '../../components/MediaPreview.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useDelete } from '../../composables/useDelete';
import { useSessionStore } from '../../stores/session';
import { numberInput, reasonKey, valuesFromText } from './properties';
import { useAddValues } from './useAddValues';
import ValueDialog from './ValueDialog.vue';
import ValueOrderDialog from './ValueOrderDialog.vue';

const props = defineProps<{ groupId: number; groupName: string; sets: PropertyGroupDetail['sets']; slider: boolean }>();
const emit = defineEmits<{ changed: [] }>();
const { t, locale } = useI18n();
const session = useSessionStore();

const list = ref<{ reload: () => Promise<void> } | null>(null);
const reload = (): void => void list.value?.reload();
defineExpose({ reload });
/** After a change here; the numbers of the slider depend on all values */
function changed(): void {
  reload();
  emit('changed');
}
const { remove, busy, error } = useDelete({ type: 'property-value', path: (id) => `/property-values/${id}`, done: changed });
const canUpdate = computed(() => session.can('property', 'update'));
const canDelete = computed(() => session.can('property', 'delete'));

const query = computed(() => ({ 'filter[groupId]': String(props.groupId) }));
const columns = computed(() => [
  { key: 'position', title: t('properties.values.position'), format: 'number' as const, exportColumns: [{ key: 'place', title: t('properties.values.position') }] },
  { key: 'media', title: t('properties.values.image'), exportColumns: [{ key: 'mediaName', title: t('properties.values.image') }] },
  { key: 'value', title: t('properties.values.value') },
  ...(props.slider ? [{ key: 'number', title: t('properties.slider.number') }] : []),
  { key: 'articleCount', title: t('properties.articles'), format: 'number' as const },
  { key: 'actions', title: t('properties.actions'), align: 'end' as const, exportColumns: [] },
]);
const row = (item: unknown): PropertyValueRow => item as PropertyValueRow;

const editing = ref<number | null>(null);
const editOpen = ref(false);
const orderOpen = ref(false);

function edit(id: number): void {
  editing.value = id;
  editOpen.value = true;
}

// Adding

const text = ref('');
const { add, adding, failed } = useAddValues();
const added = ref(0);
async function submit(): Promise<void> {
  const values = valuesFromText(text.value);
  if (values.length === 0) {
    return;
  }
  added.value = 0;
  await add(props.groupId, values);
  added.value = values.length - failed.value.length;
  text.value = failed.value.map((item) => item.value).join('\n');
  changed();
}
</script>

<template>
  <v-card class="mb-4">
    <v-card-title tag="h2">{{ t('properties.values.title') }}</v-card-title>
    <v-card-text>
      <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
      <form v-if="session.can('property', 'create')" class="add mb-4" @submit.prevent="submit">
        <v-textarea v-model="text" :label="t('properties.values.add')" :hint="t('properties.values.linesHint')" persistent-hint rows="2" auto-grow max-rows="10" class="add__field" />
        <v-btn type="submit" variant="tonal" :prepend-icon="mdiPlus" :loading="adding" :disabled="text.trim() === ''">{{ t('properties.values.addButton') }}</v-btn>
      </form>
      <div aria-live="polite">
        <v-alert v-if="added > 0" type="success" variant="tonal" density="compact" class="mb-3">{{ t('properties.values.added', added) }}</v-alert>
        <v-alert v-if="failed.length > 0" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('properties.values.failed') }}
          <ul class="ps-4"><li v-for="item in failed" :key="item.value">{{ item.value }}: {{ item.text }}</li></ul>
        </v-alert>
      </div>
      <ResourceList
        ref="list"
        resource="/property-values"
        item-key="id"
        :columns="columns"
        :extra-query="query"
        :search-label="t('properties.values.value')"
        :empty-text="t('properties.values.empty')"
        exportable
      >
        <template #toolbar-end>
          <v-btn v-if="canUpdate" variant="text" size="small" :prepend-icon="mdiSort" @click="orderOpen = true">{{ t('properties.order.open') }}</v-btn>
        </template>
        <template #[`item.position`]="{ item }">{{ row(item).place }}</template>
        <template #[`item.media`]="{ item }">
          <MediaPreview v-if="row(item).mediaId !== null" :medium="{ type: 'IMAGE', path: row(item).mediaPath, previewPath: row(item).previewPath }" :size="36" />
        </template>
        <template #[`item.number`]="{ item }">
          <template v-if="row(item).number !== null">{{ numberInput(row(item).number, locale) }}</template>
          <span v-else class="text-medium-emphasis">{{ t('properties.slider.numberMissing') }} – {{ t(`properties.slider.reason.${reasonKey(row(item).numberReason)}`) }}</span>
        </template>
        <template #[`item.actions`]="{ item }">
          <v-btn v-if="canUpdate" :icon="mdiPencilOutline" size="small" variant="text" :aria-label="t('properties.values.edit', { name: row(item).value })" @click="edit(row(item).id)" />
          <v-btn v-if="canDelete" :icon="mdiDeleteOutline" size="small" variant="text" :disabled="busy" :aria-label="t('properties.delete', { name: row(item).value })" @click="remove(row(item).id, row(item).value)" />
        </template>
      </ResourceList>
    </v-card-text>
  </v-card>
  <ValueDialog v-if="editing !== null" v-model:open="editOpen" :value-id="editing" @saved="changed" />
  <ValueOrderDialog v-model:open="orderOpen" :group-id="groupId" :group-name="groupName" :sets="sets" @saved="reload" />
</template>

<style scoped>
.add {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 12px;
}
.add__field {
  flex: 1 1 280px;
}
</style>
