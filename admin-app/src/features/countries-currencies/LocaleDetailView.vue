<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A locale: code with the names of language and country; the usual names are suggested from the code.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Locale } from '../../api/types/countries-currencies';
import { formatNumber } from '../../format';
import { localeParts, standardName } from './helpers';
import { useRecord } from './record';
import RecordFrame from './RecordFrame.vue';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();

const edit = ref({ code: '', language: '', territory: '' });
const page = useRecord<Locale>({
  id: () => props.id,
  path: '/locales',
  route: 'locale',
  list: 'locales',
  type: 'locale',
  fill: (next) => {
    edit.value = { code: next?.code ?? '', language: next?.language ?? '', territory: next?.territory ?? '' };
  },
  body: () => ({ ...edit.value }),
  deleteText: () => t('locales.deleteText'),
});
const { record, errors, canSave } = page;

const names = computed(() => {
  const parts = localeParts(edit.value.code);
  const language = parts && standardName('language', parts.language);
  const territory = parts && standardName('region', parts.territory);

  return language && territory ? { language, territory } : null;
});
const label = computed(() => (record.value ? `${record.value.language} (${record.value.territory})` : t('locales.one')));

function useNames(): void {
  if (names.value) {
    Object.assign(edit.value, names.value);
  }
}
</script>

<template>
  <RecordFrame
    :title="id ? label : t('locales.create')"
    :existing="!!id"
    :page="page"
    :back="{ name: 'locales' }"
    :back-label="t('locales.back')"
    :delete-label="record && !record.base ? label : null"
  >
    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('locales.baseTitle') }}</v-card-title>
      <v-card-text>
        <div class="d-flex flex-wrap ga-4">
          <v-text-field v-model="edit.code" class="locale-field" :label="`${t('locales.code')} *`" :hint="t(record?.codeLocked ? 'locales.codeLocked' : 'locales.codeHint')" persistent-hint maxlength="6" autocapitalize="none" :readonly="!canSave || record?.codeLocked" :error-messages="errors('code')" />
          <v-text-field v-model="edit.language" class="locale-field" :label="`${t('locales.language')} *`" :hint="t('locales.languageHint')" persistent-hint maxlength="255" :readonly="!canSave" :error-messages="errors('language')" />
          <v-text-field v-model="edit.territory" class="locale-field" :label="`${t('locales.territory')} *`" :hint="t('locales.territoryHint')" persistent-hint maxlength="255" :readonly="!canSave" :error-messages="errors('territory')" />
        </div>
        <v-btn v-if="canSave && names && (names.language !== edit.language || names.territory !== edit.territory)" variant="text" size="small" class="mt-2" @click="useNames">{{ t('locales.useNames', names) }}</v-btn>
        <p v-if="!id" class="mt-3 mb-0">{{ t('locales.newHint') }}</p>
      </v-card-text>
    </v-card>

    <template v-if="record" #after>
      <v-card variant="outlined" class="mt-6">
        <v-card-title tag="h2" class="text-subtitle-1">{{ t('locales.usageTitle') }}</v-card-title>
        <v-card-text>
          <p>{{ record.shops.length === 0 ? t('locales.noShops') : t('locales.shopList', { names: record.shops.map((shop) => shop.name).join(', ') }) }}</p>
          <p>{{ t('locales.userCount', record.userCount) }}</p>
          <p class="mb-0">{{ t('locales.snippetCount', { count: formatNumber(record.snippetCount, 0) }, record.snippetCount) }}</p>
        </v-card-text>
      </v-card>
    </template>
  </RecordFrame>
</template>

<style scoped>
.locale-field {
  flex: 1 1 240px;
  max-width: 360px;
}
</style>
