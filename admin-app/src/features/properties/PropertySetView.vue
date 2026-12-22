<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Property set: name, order of the values in the shop, assigned properties with their order, preview, free text fields.
import { mdiClose, mdiDeleteOutline, mdiPlus } from '@mdi/js';
import { computed, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import type { EntityItem, ListPage } from '../../api/types/common';
import type { PropertyGroupDetail, PropertySetDetail, PropertySetGroup, PropertyValueRow } from '../../api/types/properties';
import AttributeForm from '../../components/AttributeForm.vue';
import EntityField from '../../components/EntityField.vue';
import InfoHint from '../../components/InfoHint.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import SortableList from '../../components/SortableList.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { focusAfterRemoval } from '../../focus';
import { useSessionStore } from '../../stores/session';
import NewPropertyDialog from './NewPropertyDialog.vue';
import { SORT_ALPHANUMERIC, SORT_MODES, sortModeKey, wholeNumber } from './properties';
import ShopPreview from './ShopPreview.vue';
import { useRecordForm } from './useRecordForm';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const ask = useConfirm();

const name = ref('');
const position = ref('');
const comparable = ref(true);
const sortMode = ref<number>(SORT_ALPHANUMERIC);
const groups = ref<PropertySetGroup[]>([]);
let storedPosition: number | null = null;

const {
  record, loadError, ready, creating, dirty, attributes, attributesLoaded, attributeErrors, load, save, saving, message, conflict, fieldErrors, discard,
} = useRecordForm<PropertySetDetail>({
  id: () => props.id,
  path: '/property-sets',
  route: 'property-set',
  apply: (set) => {
    name.value = set?.name ?? '';
    storedPosition = set?.position ?? null;
    position.value = set !== null ? String(set.position) : '';
    comparable.value = set?.comparable ?? true;
    sortMode.value = set?.sortMode ?? SORT_ALPHANUMERIC;
    groups.value = [...(set?.groups ?? [])];
    positionError.value = null;
    groupError.value = null;
  },
  body: () => ({
    name: name.value.trim(),
    // empty: a new set goes to the end, an existing one stays where it is
    position: position.value.trim() === '' ? storedPosition : wholeNumber(position.value, 0, 2147483647),
    comparable: comparable.value,
    sortMode: sortMode.value,
    groupIds: groups.value.map((group) => group.id),
  }),
});

const canSave = computed(() => session.can('property', creating.value ? 'create' : 'update'));
const { remove: removeSet, busy: deleting, error: deleteError } = useDelete({
  type: 'property-set',
  path: (id) => `/property-sets/${id}`,
  done: () => {
    discard();
    void router.push({ name: 'property-sets' });
  },
});

const positionError = ref<string | null>(null);
async function submit(force = false): Promise<void> {
  positionError.value = position.value.trim() !== '' && wholeNumber(position.value, 0, 2147483647) === null ? t('properties.position.invalid') : null;
  if (positionError.value !== null) {
    return;
  }
  const sent = groups.value;
  groupError.value = null;
  if (!(await save(force))) {
    // errors of single properties, e.g. "groupIds.1", have no field of their own
    const missing = sent.filter((_group, index) => fieldErrors(`groupIds.${index}`).length > 0).map((group) => group.name);
    groupError.value = missing.length > 0 ? t('properties.sets.missing', { names: missing.join(', ') }) : null;
  }
}

const sortModes = computed(() => [...new Set([...SORT_MODES, sortMode.value])].map((mode) => ({ value: mode, title: t(`properties.sortMode.${sortModeKey(mode)}`) })));

// Properties of the set

const picker = ref(0);
const adding = ref(false);
const groupError = ref<string | null>(null);
const dialog = ref(false);
const list = ref<HTMLElement | null>(null);

/** Adds a property at the end, with its first values for the preview. */
async function add(id: number): Promise<void> {
  if (groups.value.some((group) => group.id === id)) {
    groupError.value = t('properties.sets.alreadyAdded');
    return;
  }
  adding.value = true;
  groupError.value = null;
  try {
    const api = session.api();
    const [group, values] = await Promise.all([
      api.get<PropertyGroupDetail>(`/property-groups/${id}`),
      api.get<ListPage<PropertyValueRow>>(`/property-values?${new URLSearchParams({ 'filter[groupId]': String(id), sort: 'position', limit: '8' })}`),
    ]);
    // a removed property that comes back has the number of its articles
    const known = record.value?.groups.find((item) => item.id === id);
    groups.value = [...groups.value, {
      id: group.id,
      name: group.name,
      filterable: group.filterable,
      slider: group.slider,
      sliderUnit: group.sliderUnit,
      valueCount: group.valueCount,
      articleCount: known?.articleCount ?? 0,
      examples: values.data.map((value) => ({ value: value.value, position: value.position })),
    }];
  } catch {
    groupError.value = t('properties.loadFailed');
  } finally {
    adding.value = false;
  }
}

async function picked(items: EntityItem[]): Promise<void> {
  const item = items[0];
  if (item !== undefined) {
    await add(item.id);
    // starts the search field again, empty; the focus was in the old one
    picker.value += 1;
    await nextTick();
    list.value?.querySelector<HTMLElement>('.add__field input')?.focus();
  }
}

async function removeGroup(group: PropertySetGroup): Promise<void> {
  if (group.articleCount > 0 && !(await ask({
    title: t('properties.sets.removeTitle', { name: group.name }),
    text: t('properties.sets.removeText', group.articleCount),
    confirmLabel: t('properties.sets.removeConfirm'),
  }))) {
    return;
  }
  const index = groups.value.indexOf(group);
  groups.value = groups.value.filter((item) => item.id !== group.id);
  void focusAfterRemoval(() => list.value, index);
}
</script>

<template>
  <p class="mb-2"><router-link :to="{ name: 'property-sets' }">{{ t('properties.sets.back') }}</router-link></p>
  <PageHeader :title="creating ? t('properties.sets.new') : t('properties.sets.heading', { name: record?.name ?? '' })" :subtitle="t('properties.terms.setText')" preview>
    <template #actions>
      <v-btn v-if="record && session.can('property', 'delete')" variant="text" :prepend-icon="mdiDeleteOutline" :loading="deleting" @click="removeSet(record.id, record.name)">{{ t('confirm.delete') }}</v-btn>
      <v-btn v-if="ready && canSave" color="primary" :loading="saving" :disabled="!dirty" type="submit" form="property-set">{{ t('properties.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" role="alert">{{ loadError }} <v-btn size="small" variant="text" @click="load">{{ t('properties.retry') }}</v-btn></v-alert>
  <v-progress-linear v-else-if="!ready" indeterminate :aria-label="t('properties.loading')" />
  <form v-else id="property-set" @submit.prevent="submit()">
    <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
    <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
    <v-alert v-if="!canSave" type="info" variant="tonal" density="compact" class="mb-3">{{ t('properties.readOnly') }}</v-alert>

    <v-card class="mb-4">
      <v-card-title tag="h2">{{ t('properties.general') }}</v-card-title>
      <v-card-text>
        <div class="field">
          <v-text-field v-model="name" :label="`${t('properties.name')} *`" maxlength="255" :hint="t('properties.sets.nameHint')" persistent-hint :readonly="!canSave" :error-messages="fieldErrors('name')" />
          <TranslationButton type="property-set" :record-id="record?.id ?? null" field="name" :label="t('properties.name')" />
        </div>
        <v-select v-model="sortMode" :items="sortModes" :label="t('properties.sortMode.label')" :hint="t(`properties.sortMode.${sortModeKey(sortMode)}Hint`)" persistent-hint :readonly="!canSave" :error-messages="fieldErrors('sortMode')" class="mt-3" />
        <v-text-field
          v-model="position"
          :label="t('properties.position.label')"
          :placeholder="creating ? t('properties.position.end') : undefined"
          :persistent-placeholder="creating"
          :hint="t('properties.position.hint')"
          persistent-hint
          inputmode="numeric"
          :readonly="!canSave"
          :error-messages="positionError ? [positionError] : fieldErrors('position')"
          class="mt-3 field--short"
        />
        <div class="d-flex align-center mt-2">
          <v-switch v-model="comparable" color="primary" :label="t('properties.comparable.label')" :readonly="!canSave" hide-details class="flex-grow-0" aria-describedby="set-comparable" />
          <InfoHint id="set-comparable" :label="t('properties.comparable.label')" :text="t('properties.comparable.hint')" />
        </div>
      </v-card-text>
    </v-card>

    <v-card class="mb-4">
      <v-card-title tag="h2">{{ t('properties.sets.groups') }}</v-card-title>
      <v-card-text>
        <p class="text-body-2 mb-3">{{ t('properties.sets.groupsText') }}</p>
        <div ref="list">
          <SortableList v-if="groups.length > 0" v-model:items="groups" item-key="id" :item-label="(group: PropertySetGroup) => group.name" :label="t('properties.sets.groups')" :disabled="!canSave">
            <template #item="{ item }">
              <router-link :to="{ name: 'property-group', params: { id: String(item.id) } }">{{ item.name }}</router-link>
              <span class="d-block text-caption text-medium-emphasis">
                {{ t('properties.sets.valueCount', item.valueCount) }} · {{ t('properties.sets.articleCount', item.articleCount) }}<template v-if="!item.filterable"> · {{ t('properties.filterable.off') }}</template>
              </span>
            </template>
            <template #actions="{ item }">
              <v-btn v-if="canSave" data-action="remove" :icon="mdiClose" size="x-small" variant="text" :aria-label="t('properties.sets.remove', { name: item.name })" @click="removeGroup(item)" />
            </template>
          </SortableList>
          <p v-else class="text-body-2">{{ t('properties.sets.noGroups') }}</p>
          <div v-if="canSave" class="add mt-3">
            <EntityField :key="picker" :model-value="null" type="property-group" :label="t('properties.sets.addGroup')" :hint="t('properties.sets.addGroupHint')" :disabled="adding" :error-messages="[...(groupError ? [groupError] : []), ...fieldErrors('groupIds')]" class="add__field" @picked="picked" />
            <v-btn v-if="session.can('property', 'create')" variant="tonal" :prepend-icon="mdiPlus" @click="dialog = true">{{ t('properties.groups.create') }}</v-btn>
          </div>
        </div>
      </v-card-text>
    </v-card>

    <ShopPreview :groups="groups" :sort-mode="sortMode" />

    <v-card class="mb-4">
      <v-card-title tag="h2">{{ t('properties.attributes') }}</v-card-title>
      <v-card-text>
        <AttributeForm v-model="attributes" table="s_filter_attributes" :errors="attributeErrors" :readonly="!canSave" :translation="record ? { type: 'property-set', recordId: record.id } : undefined" @loaded="attributesLoaded" />
      </v-card-text>
    </v-card>
  </form>
  <NewPropertyDialog v-model:open="dialog" @created="add" />
</template>

<style scoped>
.field {
  display: flex;
  align-items: flex-start;
  gap: 8px;
}
.field--short {
  max-width: 320px;
}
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
