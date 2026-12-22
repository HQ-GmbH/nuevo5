<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Editor for conditions that select articles, for product streams and every other module that stores such conditions
// (docs/backend/product-streams.md). The server delivers "options" (ProductConditionCatalog::describe()) and checks.
// Texts: i18n/productConditions.ts and i18n/shared.ts.
import { mdiDelete, mdiPlus } from '@mdi/js';
import { computed, nextTick, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { FieldError } from '../api/client';
import type { ProductCondition, ProductConditionOptions } from '../api/types/product-streams';
import { focusAfterRemoval } from '../focus';
import { addableTypes, conditionErrors, newCondition, unsupportedName } from '../productConditions';
import ProductConditionField from './ProductConditionField.vue';

const props = defineProps<{
  options: ProductConditionOptions;
  /** Errors of the API, e.g. { field: "conditions.0.minPrice", code: "required" } */
  errors?: FieldError[];
  /** Name of the conditions in these errors, "conditions" if missing */
  field?: string;
  readonly?: boolean;
}>();
const conditions = defineModel<ProductCondition[]>({ required: true });
/** Stored conditions the editor does not know; the user can only remove them */
const unsupported = defineModel<string[]>('unsupported', { default: () => [] });
const { t, te } = useI18n();
const root = ref<HTMLElement | null>(null);
const id = useId();

const fieldName = computed(() => props.field ?? 'conditions');
const descriptions = computed(() => new Map(props.options.types.map((item) => [item.type, item])));
const groups = computed(() => addableTypes(props.options.types, conditions.value));

/** Keys for the list: the conditions have no id, and their type can occur several times */
let next = 0;
const keys = ref<number[]>([]);
watch(() => conditions.value.length, (length) => {
  if (length !== keys.value.length) {
    keys.value = Array.from({ length }, () => next++);
  }
}, { immediate: true, flush: 'sync' });

// After adding or removing, the positions in the errors no longer fit
const outdated = ref(false);
watch(() => props.errors, () => {
  outdated.value = false;
});
const shownErrors = computed(() => (outdated.value ? [] : props.errors ?? []));
const ownError = computed(() => {
  const code = shownErrors.value.find((error) => error.field === fieldName.value)?.code;
  if (code === undefined) {
    return null;
  }
  return code === 'required' ? t('productConditions.empty') : te(`form.error.${code}`) ? t(`form.error.${code}`) : t('form.error.invalid');
});

function title(type: string): string {
  return te(`productConditions.type.${type}`) ? t(`productConditions.type.${type}`) : type;
}

async function add(type: string): Promise<void> {
  const description = descriptions.value.get(type);
  if (description === undefined) {
    return;
  }
  outdated.value = true;
  keys.value = [...keys.value, next++];
  conditions.value = [...conditions.value, newCondition(description)];
  // after the menu has closed and given the focus back to its button
  await nextTick();
  setTimeout(() => root.value?.querySelector<HTMLElement>('[data-condition]:last-of-type')?.focus(), 250);
}

function remove(index: number): void {
  outdated.value = true;
  keys.value = keys.value.filter((_, position) => position !== index);
  conditions.value = conditions.value.filter((_, position) => position !== index);
  void focusAfterRemoval(() => root.value, index);
}

function change(index: number, condition: ProductCondition): void {
  conditions.value = conditions.value.map((item, position) => (position === index ? condition : item));
}
</script>

<template>
  <div ref="root">
    <p class="text-body-medium mt-0 mb-3">{{ t('productConditions.match') }}</p>
    <v-alert v-if="ownError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ ownError }}</v-alert>
    <p v-else-if="conditions.length === 0 && unsupported.length === 0" class="text-body-medium mt-0 text-medium-emphasis mb-3">{{ t('productConditions.empty') }}</p>

    <section
      v-for="(condition, index) in conditions"
      :key="keys[index]"
      data-condition
      tabindex="-1"
      class="condition"
      :aria-labelledby="`${id}-${keys[index]}`"
    >
      <div class="d-flex align-center mb-1">
        <h3 :id="`${id}-${keys[index]}`" class="text-title-medium ma-0">{{ title(condition.type) }}</h3>
        <v-spacer />
        <v-btn
          v-if="!readonly"
          data-action="remove"
          :icon="mdiDelete"
          variant="text"
          size="small"
          :aria-label="t('productConditions.remove', { name: title(condition.type) })"
          :title="t('productConditions.remove', { name: title(condition.type) })"
          @click="remove(index)"
        />
      </div>
      <v-alert v-if="conditionErrors(shownErrors, index, fieldName).type" type="error" variant="tonal" density="compact" class="mb-2">
        {{ t(`productConditions.error.${conditionErrors(shownErrors, index, fieldName).type === 'duplicate' ? 'duplicate' : 'type'}`) }}
      </v-alert>
      <ProductConditionField
        v-if="descriptions.get(condition.type)"
        :model-value="condition"
        :description="descriptions.get(condition.type)!"
        :attribute-fields="options.attributeFields"
        :errors="conditionErrors(shownErrors, index, fieldName)"
        :readonly="readonly"
        @update:model-value="change(index, $event)"
      />
    </section>

    <v-menu v-if="!readonly" max-height="440">
      <template #activator="{ props: activator }">
        <v-btn v-bind="activator" variant="tonal" :prepend-icon="mdiPlus" :disabled="groups.length === 0">{{ t('productConditions.add') }}</v-btn>
      </template>
      <v-list density="compact" max-width="480">
        <template v-for="group in groups" :key="group.key ?? ''">
          <v-list-subheader>{{ group.key === null ? t('productConditions.other') : t(`productConditions.group.${group.key}`) }}</v-list-subheader>
          <v-list-item v-for="type in group.types" :key="type" lines="two" :title="title(type)" :subtitle="te(`productConditions.help.${type}`) ? t(`productConditions.help.${type}`) : undefined" @click="add(type)" />
        </template>
      </v-list>
    </v-menu>

    <div v-if="unsupported.length > 0" class="mt-4">
      <h3 class="text-title-medium ma-0">{{ t('productConditions.unsupportedTitle') }}</h3>
      <p class="text-body-medium mt-0 mb-2">{{ t('productConditions.unsupported') }}</p>
      <div class="d-flex flex-wrap ga-2">
        <v-chip
          v-for="name in unsupported"
          :key="name"
          :title="name"
          :closable="!readonly"
          :close-label="t('productConditions.remove', { name: unsupportedName(name) })"
          @click:close="unsupported = unsupported.filter((item) => item !== name)"
        >
          {{ unsupportedName(name) }}
        </v-chip>
      </div>
    </div>
  </div>
</template>

<style scoped>
.condition {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  margin-bottom: 12px;
  padding: 8px 16px 12px;
}
</style>
