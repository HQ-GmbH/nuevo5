<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Creates a property with its first values without leaving the page of the set.
import { ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PropertyGroupDetail } from '../../api/types/properties';
import SaveMessages from '../../components/SaveMessages.vue';
import { useSave } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { valuesFromText } from './properties';
import { useAddValues } from './useAddValues';

const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ created: [id: number] }>();
const { t } = useI18n();
const id = useId();
returnFocus(open);

const name = ref('');
const filterable = ref(true);
const values = ref('');
/** The property exists already, only values are missing */
const created = ref<number | null>(null);

const { save, saving, message, conflict, fieldErrors, clear } = useSave<object, PropertyGroupDetail>({
  method: 'post',
  path: () => '/property-groups',
  changed: () => null,
  done: (group) => {
    created.value = group.id;
  },
});
const { add, adding, failed } = useAddValues();

watch(open, (value) => {
  if (value) {
    name.value = '';
    filterable.value = true;
    values.value = '';
    created.value = null;
    failed.value = [];
    clear();
  }
});

async function submit(): Promise<void> {
  if (created.value === null && !(await save({ name: name.value.trim(), filterable: filterable.value }))) {
    return;
  }
  if (created.value !== null && await add(created.value, valuesFromText(values.value))) {
    close();
  } else {
    values.value = failed.value.map((item) => item.value).join('\n');
  }
}

/** Also after a failure with single values: the property itself exists. */
function close(): void {
  open.value = false;
  if (created.value !== null) {
    emit('created', created.value);
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="560" :persistent="saving || adding" :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => { if (!value) close(); }">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('properties.groups.new') }}</v-card-title>
      <form @submit.prevent="submit">
        <v-card-text>
          <SaveMessages :message="message?.type === 'success' ? null : message" :conflict="conflict" />
          <v-alert v-if="failed.length > 0" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">{{ t('properties.values.failed') }}
            <ul class="ps-4"><li v-for="item in failed" :key="item.value">{{ item.value }}: {{ item.text }}</li></ul>
          </v-alert>
          <v-text-field v-model="name" :label="`${t('properties.name')} *`" maxlength="255" autofocus :hint="t('properties.groups.nameHint')" persistent-hint :readonly="created !== null" :error-messages="fieldErrors('name')" />
          <v-checkbox v-model="filterable" :label="t('properties.filterable.label')" :hint="t('properties.filterable.hint')" persistent-hint :readonly="created !== null" />
          <v-textarea v-model="values" :label="t('properties.values.first')" :hint="t('properties.values.linesHint')" persistent-hint rows="4" auto-grow class="mt-3" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" :disabled="saving || adding" @click="close">{{ t(created === null ? 'properties.cancel' : 'properties.groups.withoutValues') }}</v-btn>
          <v-btn color="primary" type="submit" :loading="saving || adding">{{ t(created === null ? 'properties.groups.createAndAdd' : 'properties.values.retry') }}</v-btn>
        </v-card-actions>
      </form>
    </v-card>
  </v-dialog>
</template>
