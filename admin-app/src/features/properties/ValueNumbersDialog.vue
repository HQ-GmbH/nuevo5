<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Values without a number for the slider: why, and a field to enter the number of each.
import { computed, ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PropertyValueNumbers } from '../../api/types/properties';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useSave } from '../../composables/useSave';
import { leaveGuard } from '../../composables/useUnsavedChanges';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { decimalNumber, numberInput, reasonKey } from './properties';

const props = defineProps<{ groupId: number; groupName: string; readonly: boolean }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const id = useId();
returnFocus(open);

const stored = shallowRef<PropertyValueNumbers | null>(null);
const inputs = ref<Record<number, string>>({});
const loadError = ref(false);

function take(next: PropertyValueNumbers): void {
  stored.value = next;
  inputs.value = {};
}
const { save, saving, message, conflict, fieldErrors, clear } = useSave<object, PropertyValueNumbers>({
  path: () => `/property-groups/${props.groupId}/values/numbers`,
  changed: () => stored.value?.changed ?? null,
  done: take,
});

async function load(): Promise<void> {
  stored.value = null;
  loadError.value = false;
  clear();
  try {
    take(await session.api().get<PropertyValueNumbers>(`/property-groups/${props.groupId}/values/numbers`));
  } catch {
    loadError.value = true;
  }
}
watch(open, (value) => {
  if (value) {
    void load();
  }
}, { immediate: true });

const filled = computed(() => (stored.value?.data ?? []).filter((value) => (inputs.value[value.id] ?? '').trim() !== ''));
const invalid = (valueId: number): boolean => decimalNumber(inputs.value[valueId] ?? '') === undefined;
const hasInvalid = computed(() => filled.value.some((value) => invalid(value.id)));
const suggestions = computed(() => (stored.value?.data ?? []).filter((value) => value.suggestion !== null && (inputs.value[value.id] ?? '') === ''));

function useSuggestions(): void {
  for (const value of suggestions.value) {
    if (value.suggestion !== null) {
      inputs.value[value.id] = numberInput(value.suggestion, locale.value);
    }
  }
}

/** Errors of the server for a row; the request only has the filled ones */
function errors(valueId: number): string[] {
  if (invalid(valueId)) {
    return [t('properties.slider.numberInvalid')];
  }
  const index = filled.value.findIndex((value) => value.id === valueId);

  return index < 0 ? [] : [...fieldErrors(`numbers.${index}.number`), ...fieldErrors(`numbers.${index}.valueId`)];
}

async function submit(force = false): Promise<void> {
  if (filled.value.length === 0 || hasInvalid.value) {
    return;
  }
  if (await save({ numbers: filled.value.map((value) => ({ valueId: value.id, number: decimalNumber(inputs.value[value.id] ?? '') })) }, force)) {
    emit('saved');
    if (stored.value?.withoutNumber === 0) {
      open.value = false;
    }
  }
}

const confirmLeave = leaveGuard(() => filled.value.length > 0, () => ask({ title: t('unsaved.title'), text: t('unsaved.text'), confirmLabel: t('unsaved.discard'), danger: true }));
async function close(): Promise<void> {
  if (!saving.value && await confirmLeave()) {
    open.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="760" scrollable persistent :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => { if (!value) close(); }" @keydown.esc="close">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('properties.slider.dialogTitle', { name: groupName }) }}</v-card-title>
      <v-card-text>
        <v-alert v-if="loadError" type="warning" variant="tonal" role="alert">{{ t('properties.loadFailed') }} <v-btn size="small" variant="text" @click="load">{{ t('properties.retry') }}</v-btn></v-alert>
        <v-progress-linear v-else-if="stored === null" indeterminate :aria-label="t('properties.loading')" />
        <template v-else>
          <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
          <p class="text-body-2">{{ t('properties.slider.dialogText') }}</p>
          <p v-if="stored.withoutNumber > stored.data.length" class="text-body-2">{{ t('properties.slider.dialogPart', { shown: stored.data.length, total: stored.withoutNumber }) }}</p>
          <v-btn v-if="!readonly && suggestions.length > 0" size="small" variant="tonal" class="mb-3" @click="useSuggestions">{{ t('properties.slider.useSuggestions', suggestions.length) }}</v-btn>
          <p v-if="stored.data.length === 0" class="text-body-2">{{ t('properties.slider.complete') }}</p>
          <form v-else :id="`${id}-form`" @submit.prevent="submit()">
            <ul class="values">
              <li v-for="value in stored.data" :key="value.id" class="values__row">
                <div class="values__text">
                  <strong>{{ value.value }}</strong>
                  <div class="text-body-2 text-medium-emphasis">{{ t(`properties.slider.reason.${reasonKey(value.reason)}`) }} · {{ t('properties.slider.articles', value.articleCount) }}</div>
                </div>
                <v-text-field
                  v-if="!readonly"
                  :model-value="inputs[value.id] ?? ''"
                  :label="t('properties.slider.number')"
                  :aria-label="t('properties.slider.numberOf', { name: value.value })"
                  :placeholder="value.suggestion !== null ? numberInput(value.suggestion, locale) : undefined"
                  :persistent-placeholder="value.suggestion !== null"
                  inputmode="decimal"
                  density="compact"
                  hide-details="auto"
                  :error-messages="errors(value.id)"
                  class="values__field"
                  @update:model-value="inputs[value.id] = $event"
                />
              </li>
            </ul>
          </form>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="saving" @click="close">{{ t(filled.length > 0 ? 'properties.cancel' : 'properties.close') }}</v-btn>
        <v-btn v-if="!readonly" color="primary" type="submit" :form="`${id}-form`" :loading="saving" :disabled="filled.length === 0 || hasInvalid">{{ t('properties.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.values {
  margin: 0;
  padding: 0;
  list-style: none;
}
.values__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
  padding: 8px 0;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.values__text {
  flex: 1 1 260px;
  min-width: 0;
  overflow-wrap: anywhere;
}
.values__field {
  flex: 0 1 180px;
}
</style>
