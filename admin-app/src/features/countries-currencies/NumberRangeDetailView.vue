<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A number range: description, last and next number. The number itself is changed in a dialog of its own, because that
// needs the password and is checked against the numbers already given.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { NumberRange } from '../../api/types/countries-currencies';
import { useSessionStore } from '../../stores/session';
import { rangePurpose } from './helpers';
import NumberDialog from './NumberDialog.vue';
import { useRecord } from './record';
import RecordFrame from './RecordFrame.vue';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const session = useSessionStore();

const edit = ref({ description: '' });
const savedText = ref('');
const page = useRecord<NumberRange>({
  id: () => props.id,
  path: '/number-ranges',
  route: 'number-range',
  list: 'number-ranges',
  type: 'number-range',
  fill: (next) => {
    edit.value = { description: next?.description ?? '' };
    savedText.value = '';
  },
  body: () => ({ ...edit.value }),
  deleteText: () => t('numberRanges.deleteText'),
});
const { record, errors, canSave } = page;
const label = computed(() => record.value?.description || record.value?.name || t('numberRanges.one'));

const setting = ref(false);

/** Only what the number changes: unsaved input stays */
function numberSaved(next: NumberRange): void {
  setting.value = false;
  record.value = next;
  savedText.value = t('numberRanges.savedNumber', { next: next.check.nextLabel });
}
</script>

<template>
  <RecordFrame
    :title="label"
    existing
    :page="page"
    :back="{ name: 'number-ranges' }"
    :back-label="t('numberRanges.back')"
    :delete-label="record?.deletable ? label : null"
  >
    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2">{{ t('numberRanges.baseTitle') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="edit.description" class="range-field" :label="`${t('numberRanges.description')} *`" :hint="t('numberRanges.descriptionHint')" persistent-hint maxlength="255" :readonly="!canSave" :error-messages="errors('description')" />
      </v-card-text>
    </v-card>

    <template v-if="record" #after>
      <v-card variant="outlined" class="mt-6">
        <v-card-title tag="h2">{{ t('numberRanges.numberTitle') }}</v-card-title>
        <v-card-text>
          <v-alert v-if="savedText" type="success" variant="tonal" density="compact" role="status" class="mb-3">{{ savedText }}</v-alert>
          <dl class="range-facts">
            <dt>{{ t('numberRanges.purpose') }}</dt>
            <dd>{{ rangePurpose(record, t) }}</dd>
            <dt>{{ t('numberRanges.name') }}</dt>
            <dd>{{ record.name }}</dd>
            <dt>{{ t('numberRanges.last') }}</dt>
            <dd>{{ record.number }}</dd>
            <dt>{{ t('numberRanges.next') }}</dt>
            <dd><strong>{{ record.check.nextLabel }}</strong></dd>
            <template v-if="record.kind !== 'unknown' && record.kind !== 'unused'">
              <dt>{{ t('numberRanges.highest') }}</dt>
              <dd>{{ record.check.highest ?? t(record.check.complete ? 'numberRanges.noneIssued' : 'numberRanges.unknownIssued') }}</dd>
            </template>
          </dl>
          <p v-if="!record.check.complete" class="mt-3 mb-0">{{ t('numberRanges.incomplete') }}</p>
          <v-alert v-if="record.check.issuedAbove > 0 && record.kind !== 'articles'" type="warning" variant="tonal" density="compact" class="mt-3">{{ t('numberRanges.result.confirm', { highest: record.check.highest }, record.check.issuedAbove) }}</v-alert>
          <v-btn v-if="session.can('config', 'update')" variant="tonal" class="mt-4" @click="setting = true">{{ t('numberRanges.set') }}</v-btn>
          <p class="mt-3 mb-0">{{ t('numberRanges.logged') }}</p>
        </v-card-text>
      </v-card>
      <NumberDialog v-model="setting" :range="record" @saved="numberSaved" />
    </template>
  </RecordFrame>
</template>

<style scoped>
.range-field {
  max-width: 480px;
}
.range-facts {
  display: grid;
  grid-template-columns: minmax(0, max-content) minmax(0, 1fr);
  overflow-wrap: anywhere;
  gap: 4px 24px;
}
</style>
