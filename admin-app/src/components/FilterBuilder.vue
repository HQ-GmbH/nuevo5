<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Filter builder (C3c12): one group of conditions ("all" or "any"), with subgroups up to maxDepth. Generic: fields,
// labels and choices come from the parent; texts below "filterBuilder" (i18n/articleMassEdit.ts).
import { mdiDelete, mdiPlus, mdiPlusBoxMultipleOutline } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { changeField, emptyGroup, newCondition, VALUE_LESS, type BuilderCondition, type BuilderGroup, type FilterFieldDescription } from '../filterBuilder';

export interface FilterOptionItem {
  value: string | number;
  title: string;
}

const props = withDefaults(defineProps<{
  group: BuilderGroup;
  fields: FilterFieldDescription[];
  fieldLabel: (field: FilterFieldDescription) => string;
  groupLabel?: (group: string) => string;
  /** Choices of an option field that come from the parent (e.g. manufacturers) */
  optionItems?: (field: FilterFieldDescription) => FilterOptionItem[];
  /** Searching choices on the server (e.g. categories); the parent keeps found items for optionItems */
  searchOptions?: (field: FilterFieldDescription, text: string) => Promise<void>;
  isSearchable?: (field: FilterFieldDescription) => boolean;
  depth?: number;
  maxDepth?: number;
  /** Whether another condition may be added (limit of the whole tree) */
  canAdd?: boolean;
  disabled?: boolean;
}>(), {
  groupLabel: (group: string) => group,
  optionItems: () => [],
  searchOptions: undefined,
  isSearchable: () => false,
  depth: 1,
  maxDepth: 2,
  canAdd: true,
  disabled: false,
});
const emit = defineEmits<{ 'update:group': [group: BuilderGroup]; remove: [] }>();
const { t, te } = useI18n();

const fieldItems = computed(() => {
  const items: Array<{ type?: 'subheader'; title: string; value?: string }> = [];
  let current: string | null = null;
  for (const field of props.fields) {
    if (field.group !== current) {
      current = field.group;
      items.push({ type: 'subheader', title: props.groupLabel(field.group) });
    }
    items.push({ title: props.fieldLabel(field), value: field.name });
  }
  return items;
});
const matchItems = computed(() => [
  { title: t('filterBuilder.matchAll'), value: 'all' },
  { title: t('filterBuilder.matchAny'), value: 'any' },
]);
const booleanItems = computed(() => [
  { title: t('filterBuilder.yes'), value: true },
  { title: t('filterBuilder.no'), value: false },
]);

function field(name: string): FilterFieldDescription | undefined {
  return props.fields.find((item) => item.name === name);
}

function operatorItems(item: BuilderCondition): Array<{ title: string; value: string }> {
  const type = field(item.field)?.type ?? 'text';
  return (field(item.field)?.operators ?? []).map((operator) => ({
    title: te(`filterBuilder.operators.${type}.${operator}`) ? t(`filterBuilder.operators.${type}.${operator}`) : t(`filterBuilder.operators.${operator}`),
    value: operator,
  }));
}

function update(conditions: BuilderGroup['conditions'], match = props.group.match): void {
  emit('update:group', { ...props.group, match, conditions });
}
function replace(index: number, item: BuilderCondition | BuilderGroup): void {
  update(props.group.conditions.map((current, position) => (position === index ? item : current)));
}
function remove(index: number): void {
  update(props.group.conditions.filter((_, position) => position !== index));
}
function addCondition(): void {
  const first = props.fields[0];
  if (first !== undefined) {
    update([...props.group.conditions, newCondition(first)]);
  }
}
function addGroup(): void {
  const first = props.fields[0];
  const group = emptyGroup(props.group.match === 'all' ? 'any' : 'all');
  if (first !== undefined) {
    group.conditions.push(newCondition(first));
  }
  update([...props.group.conditions, group]);
}
function setField(index: number, item: BuilderCondition, name: string): void {
  const next = field(name);
  if (next !== undefined) {
    replace(index, changeField(item, next, field(item.field)));
  }
}
function set(index: number, item: BuilderCondition, key: 'operator' | 'value' | 'parameter', value: unknown): void {
  replace(index, { ...item, [key]: value } as BuilderCondition);
}

// Search of option fields with many choices (categories); one search at a time per builder
const searching = ref<number | null>(null);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
function search(item: BuilderCondition, text: string | null): void {
  const description = field(item.field);
  const value = (text ?? '').trim();
  if (description === undefined || props.searchOptions === undefined || value.length < 2) {
    return;
  }
  clearTimeout(searchTimer);
  searchTimer = setTimeout(async () => {
    searching.value = item.id;
    try {
      await props.searchOptions?.(description, value);
    } finally {
      searching.value = null;
    }
  }, 300);
}

function choices(item: BuilderCondition): FilterOptionItem[] {
  const description = field(item.field);
  if (description === undefined) {
    return [];
  }
  return description.options !== undefined
    ? description.options.map((option) => ({ value: option.value, title: option.label }))
    : props.optionItems(description);
}
</script>

<template>
  <fieldset class="filter-group" :class="{ nested: depth > 1 }" :disabled="disabled">
    <legend class="d-flex align-center ga-2 flex-wrap">
      <v-select
        :model-value="group.match"
        :items="matchItems"
        :label="depth > 1 ? t('filterBuilder.subgroupMatch') : t('filterBuilder.match')"
        density="compact"
        hide-details
        class="match"
        @update:model-value="update(group.conditions, $event)"
      />
      <v-btn v-if="depth > 1" :icon="mdiDelete" variant="text" size="small" :aria-label="t('filterBuilder.removeGroup')" :title="t('filterBuilder.removeGroup')" @click="emit('remove')" />
    </legend>

    <p v-if="group.conditions.length === 0" class="text-medium-emphasis mb-2">{{ t('filterBuilder.empty') }}</p>

    <template v-for="(item, index) in group.conditions" :key="item.id">
      <FilterBuilder
        v-if="item.kind === 'group'"
        :group="item"
        :fields="fields"
        :field-label="fieldLabel"
        :group-label="groupLabel"
        :option-items="optionItems"
        :search-options="searchOptions"
        :is-searchable="isSearchable"
        :depth="depth + 1"
        :max-depth="maxDepth"
        :can-add="canAdd"
        :disabled="disabled"
        @update:group="replace(index, $event)"
        @remove="remove(index)"
      />
      <div v-else class="condition" role="group" :aria-label="t('filterBuilder.condition', { number: index + 1 })">
        <v-autocomplete
          :model-value="item.field"
          :items="fieldItems"
          :label="t('filterBuilder.field')"
          density="compact"
          hide-details
          auto-select-first
          @update:model-value="setField(index, item, $event)"
        />
        <v-select
          v-if="field(item.field)?.parameter"
          :model-value="item.parameter"
          :items="field(item.field)?.parameter?.options ?? []"
          item-title="label"
          item-value="value"
          :label="t('filterBuilder.parameter')"
          density="compact"
          hide-details
          @update:model-value="set(index, item, 'parameter', $event)"
        />
        <v-select
          :model-value="item.operator"
          :items="operatorItems(item)"
          :label="t('filterBuilder.operator')"
          density="compact"
          hide-details
          @update:model-value="set(index, item, 'operator', $event)"
        />
        <template v-if="!VALUE_LESS.includes(item.operator)">
          <v-select
            v-if="field(item.field)?.type === 'boolean'"
            :model-value="item.value"
            :items="booleanItems"
            :label="t('filterBuilder.value')"
            density="compact"
            hide-details
            @update:model-value="set(index, item, 'value', $event)"
          />
          <v-autocomplete
            v-else-if="field(item.field)?.type === 'option'"
            :model-value="Array.isArray(item.value) ? item.value : []"
            :items="choices(item)"
            :label="t('filterBuilder.values')"
            :loading="searching === item.id"
            :no-data-text="field(item.field) && isSearchable(field(item.field)!) ? t('filterBuilder.searchHint') : t('filterBuilder.noChoices')"
            :no-filter="field(item.field) ? isSearchable(field(item.field)!) : false"
            multiple
            chips
            closable-chips
            density="compact"
            hide-details
            @update:search="search(item, $event)"
            @update:model-value="set(index, item, 'value', $event)"
          />
          <v-text-field
            v-else
            :model-value="item.value"
            :type="field(item.field)?.type === 'date' ? 'date' : 'text'"
            :inputmode="field(item.field)?.type === 'integer' ? 'numeric' : field(item.field)?.type === 'number' ? 'decimal' : undefined"
            :label="t('filterBuilder.value')"
            maxlength="255"
            density="compact"
            hide-details
            @update:model-value="set(index, item, 'value', $event)"
          />
        </template>
        <span v-else />
        <v-btn :icon="mdiDelete" variant="text" size="small" :aria-label="t('filterBuilder.removeCondition', { number: index + 1 })" :title="t('filterBuilder.removeCondition', { number: index + 1 })" @click="remove(index)" />
      </div>
    </template>

    <div class="d-flex flex-wrap ga-2 mt-2">
      <v-btn :prepend-icon="mdiPlus" variant="text" size="small" :disabled="!canAdd || fields.length === 0" @click="addCondition">{{ t('filterBuilder.addCondition') }}</v-btn>
      <v-btn v-if="depth < maxDepth" :prepend-icon="mdiPlusBoxMultipleOutline" variant="text" size="small" :disabled="!canAdd || fields.length === 0" @click="addGroup">{{ t('filterBuilder.addGroup') }}</v-btn>
    </div>
  </fieldset>
</template>

<style scoped>
.filter-group {
  border: 0;
  margin: 0;
  padding: 0;
}
.filter-group.nested {
  border-left: 3px solid rgba(var(--v-theme-primary), 0.4);
  margin: 8px 0;
  padding-left: 12px;
}
.match {
  min-width: 260px;
  max-width: 360px;
}
.condition {
  align-items: center;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 8px;
}
.condition > :not(.v-btn) {
  flex: 1 1 160px;
}
</style>
