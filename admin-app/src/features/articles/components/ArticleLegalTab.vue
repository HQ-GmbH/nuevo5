<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Legal information of an article (C3c9): GPSR product identifier and warnings (R4), durability guarantee with label
// (R2). The manufacturer details belong to the manufacturer and are only shown here; missing mandatory details are a
// hint from the same check as the GPSR overview and never block saving. The notice on perishable goods (R7, § 11 Abs. 4
// Nr. 2 PAngV) replaces the lowest price of the last 30 days in the shop.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
  guaranteeYearsError, guaranteeYearsWarning, legalBody, legalHints, legalState, type ArticleLegal, type LegalField,
} from '../articleTabs';
import type { ArticleMedia } from '../articleImages';
import { missingKeys } from '../../gpsr/gpsr';
import { reportDirtyPart } from '../../../composables/useDirtyParts';
import { useSessionStore } from '../../../stores/session';
import MediaPickerDialog from './MediaPickerDialog.vue';
import { useTabSave } from './useTabSave';

const props = defineProps<{ articleId: number; changed: string | null }>();
const emit = defineEmits<{ saved: [changed: string | null]; reload: [] }>();
const { t } = useI18n();
const session = useSessionStore();

const data = ref<ArticleLegal | null>(null);
const edit = ref<Record<LegalField, string>>({ identifier: '', warnings: '', guaranteeYears: '', guaranteeLabel: '', perishableNotice: '' });
const labelUrl = ref<string | null>(null);
const loadError = ref<string | null>(null);
const picker = ref(false);

const canSave = computed(() => data.value?.canSave ?? false);
const body = computed(() => (data.value ? legalBody(edit.value, data.value.values) : {}));
const dirty = computed(() => Object.keys(body.value).length > 0);
reportDirtyPart(() => dirty.value);
const yearsError = computed(() => guaranteeYearsError(edit.value.guaranteeYears));
const yearsWarning = computed(() => guaranteeYearsWarning(edit.value.guaranteeYears));
const hints = computed(() => legalHints(edit.value));
const missing = computed(() => missingKeys(data.value?.missing ?? []).map((key) => t(key)));
const manufacturerLink = computed(() =>
  data.value?.manufacturer && session.can('supplier', 'read')
    ? { name: 'manufacturer', params: { id: String(data.value.manufacturer.id) } }
    : null,
);

const { saving, conflict, message, save, fieldError, problemText } = useTabSave<ArticleLegal>(
  () => `/articles/${props.articleId}/legal`,
  () => props.changed,
  apply,
  (changed) => emit('saved', changed),
);

function apply(result: ArticleLegal): void {
  data.value = result;
  edit.value = legalState(result);
  labelUrl.value = result.guaranteeLabelUrl;
}

async function load(): Promise<void> {
  loadError.value = null;
  try {
    apply(await session.api().get<ArticleLegal>(`/articles/${props.articleId}/legal`));
  } catch (error) {
    loadError.value = problemText(error);
  }
}

function chosen(file: ArticleMedia): void {
  if (file.file === null) {
    return;
  }
  edit.value.guaranteeLabel = file.file;
  labelUrl.value = file.url;
}

function removeLabel(): void {
  edit.value.guaranteeLabel = '';
  labelUrl.value = null;
}

function submit(force = false): void {
  if (yearsError.value) {
    message.value = { type: 'error', text: t('articleTabs.common.invalid') };
    return;
  }
  void save(body.value, force);
}

function reset(): void {
  if (data.value) {
    apply(data.value);
  }
  message.value = null;
}

function shown(value: string | null): string {
  return value && value.trim() !== '' ? value : t('articleTabs.legal.notSet');
}

onMounted(load);
</script>

<template>
  <v-card class="mb-4">
    <v-card-title tag="h2">{{ t('articleTabs.legal.title') }}</v-card-title>
    <v-card-text>
      <p class="text-body-2 mb-3">{{ t('articleTabs.legal.intro') }}</p>
      <v-alert v-if="loadError" type="warning" variant="tonal" density="compact">{{ t('articleTabs.common.loadFailed') }} {{ loadError }}</v-alert>
      <template v-else-if="data">
        <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" role="status">{{ message.text }}</v-alert>
        <v-alert v-if="conflict" type="warning" variant="tonal" density="compact" class="mb-3">
          {{ t('articleTabs.common.conflict') }}
          <div class="mt-2 d-flex ga-2">
            <v-btn size="small" variant="tonal" @click="emit('reload')">{{ t('articleTabs.common.reload') }}</v-btn>
            <v-btn size="small" variant="tonal" @click="submit(true)">{{ t('articleTabs.common.overwrite') }}</v-btn>
          </div>
        </v-alert>

        <section class="mb-5">
          <h3>{{ t('articleTabs.legal.gpsrTitle') }}</h3>
          <p class="text-body-2 mb-2">{{ t('articleTabs.legal.gpsrIntro') }}</p>
          <v-alert v-if="!data.settings.gpsrActive" type="info" variant="tonal" density="compact" class="mb-2">{{ t('articleTabs.legal.gpsrInactive') }}</v-alert>
          <v-alert v-if="missing.length > 0" type="warning" variant="tonal" density="compact" class="mb-2">{{ t('articleTabs.legal.missing', { fields: missing.join(', ') }) }}</v-alert>
          <v-alert v-else type="success" variant="tonal" density="compact" class="mb-2">{{ t('articleTabs.legal.complete') }}</v-alert>

          <h4 class="mt-3">{{ t('articleTabs.legal.manufacturer') }}</h4>
          <p v-if="!data.manufacturer" class="text-body-2">{{ t('articleTabs.legal.noManufacturer') }}</p>
          <template v-else>
            <dl class="facts text-body-2">
              <dt>{{ t('articleTabs.legal.manufacturer') }}</dt>
              <dd>{{ data.manufacturer.name }}</dd>
              <dt>{{ t('articleTabs.legal.tradeName') }}</dt>
              <dd>{{ data.manufacturer.tradeName || t('articleTabs.legal.tradeNameEmpty') }}</dd>
              <dt>{{ t('articleTabs.legal.address') }}</dt>
              <dd class="pre">{{ shown(data.manufacturer.address) }}</dd>
              <dt>{{ t('articleTabs.legal.email') }}</dt>
              <dd>{{ shown(data.manufacturer.email) }}</dd>
              <dt>{{ t('articleTabs.legal.outsideEu') }}</dt>
              <dd>{{ data.manufacturer.outsideEu ? t('articleTabs.legal.yes') : t('articleTabs.legal.no') }}</dd>
              <template v-if="data.manufacturer.outsideEu">
                <dt>{{ t('articleTabs.legal.responsible') }}</dt>
                <dd class="pre">{{ [data.manufacturer.responsibleName, data.manufacturer.responsibleAddress, data.manufacturer.responsibleEmail].filter((part) => part).join('\n') || t('articleTabs.legal.notSet') }}</dd>
              </template>
            </dl>
            <p class="text-caption mt-2">{{ t('articleTabs.legal.manufacturerHint') }}</p>
            <v-btn v-if="manufacturerLink" size="small" variant="tonal" class="mt-2" :to="manufacturerLink">{{ t('articleTabs.legal.editManufacturer') }}</v-btn>
          </template>
        </section>

        <v-form :readonly="!canSave" @submit.prevent>
          <v-text-field
            v-model="edit.identifier"
            :label="t('articleTabs.legal.identifier')"
            :hint="t('articleTabs.legal.identifierHint')"
            persistent-hint
            maxlength="255"
            class="mb-3"
            :error-messages="fieldError('identifier', 'legal')"
          />
          <v-textarea
            v-model="edit.warnings"
            :label="t('articleTabs.legal.warnings')"
            :hint="t('articleTabs.legal.warningsHint')"
            persistent-hint
            maxlength="10000"
            rows="4"
            auto-grow
            class="mb-5"
            :error-messages="fieldError('warnings', 'legal')"
          />

          <section>
            <h3>{{ t('articleTabs.legal.guaranteeTitle') }}</h3>
            <p class="text-body-2 mb-2">{{ t('articleTabs.legal.guaranteeIntro') }}</p>
            <v-alert v-if="!data.settings.guaranteeLabelActive" type="info" variant="tonal" density="compact" class="mb-2">{{ t('articleTabs.legal.guaranteeInactive') }}</v-alert>
            <v-text-field
              v-model="edit.guaranteeYears"
              inputmode="decimal"
              :label="t('articleTabs.legal.guaranteeYears')"
              :hint="t('articleTabs.legal.guaranteeYearsHint')"
              persistent-hint
              maxlength="5"
              class="years mb-3"
              :error-messages="yearsError ? [t(`articleTabs.legal.error.${yearsError}`)] : fieldError('guaranteeYears', 'legal')"
            />
            <v-alert v-if="yearsWarning" type="warning" variant="tonal" density="compact" class="mb-3" role="status">{{ t(`articleTabs.legal.warning.${yearsWarning}`) }}</v-alert>
            <div class="text-body-2 mb-1">{{ t('articleTabs.legal.guaranteeLabel') }}</div>
            <div class="d-flex flex-wrap ga-3 align-center">
              <img v-if="labelUrl" :src="labelUrl" :alt="t('articleTabs.legal.labelPreview')" class="label" />
              <span v-else-if="edit.guaranteeLabel">{{ edit.guaranteeLabel }}</span>
              <span v-else class="text-body-2">{{ t('articleTabs.legal.notSet') }}</span>
              <template v-if="canSave">
                <v-btn v-if="data.canSearchMedia" size="small" variant="tonal" @click="picker = true">{{ t('articleTabs.legal.chooseLabel') }}</v-btn>
                <v-btn v-if="edit.guaranteeLabel" size="small" variant="text" @click="removeLabel">{{ t('articleTabs.legal.removeLabel') }}</v-btn>
              </template>
            </div>
            <p class="text-caption mt-1">{{ t('articleTabs.legal.guaranteeLabelHint') }}</p>
            <div v-if="fieldError('guaranteeLabel', 'legal').length > 0" class="text-error text-caption" role="alert">{{ fieldError('guaranteeLabel', 'legal')[0] }}</div>
            <v-alert v-for="hint in hints" :key="hint" type="info" variant="tonal" density="compact" class="mt-2">{{ t(`articleTabs.legal.hint.${hint}`) }}</v-alert>
          </section>

          <section class="mt-5">
            <h3>{{ t('articleTabs.legal.perishableTitle') }}</h3>
            <p class="text-body-2 mb-2">{{ t('articleTabs.legal.perishableIntro') }}</p>
            <v-alert v-if="!data.settings.lowestPriceActive" type="info" variant="tonal" density="compact" class="mb-2">{{ t('articleTabs.legal.perishableInactive') }}</v-alert>
            <v-text-field
              v-model="edit.perishableNotice"
              :label="t('articleTabs.legal.perishableNotice')"
              :hint="t('articleTabs.legal.perishableNoticeHint')"
              persistent-hint
              maxlength="255"
              :error-messages="fieldError('perishableNotice', 'legal')"
            />
          </section>
        </v-form>

        <div v-if="canSave" class="d-flex ga-2 mt-4 align-center">
          <v-btn color="primary" :loading="saving" :disabled="!dirty" @click="submit()">{{ t('articleTabs.common.save') }}</v-btn>
          <v-btn variant="text" :disabled="!dirty || saving" @click="reset">{{ t('articleTabs.common.reset') }}</v-btn>
          <span v-if="dirty" class="text-caption">{{ t('articleTabs.common.unsaved') }}</span>
        </div>
        <p v-else class="text-caption mt-2">{{ t('articleTabs.common.readOnly') }}</p>
        <MediaPickerDialog v-model="picker" purpose="label" :can-upload="data.canUploadMedia" @chosen="chosen" />
      </template>
      <v-progress-linear v-else indeterminate :aria-label="t('articleTabs.legal.title')" />
    </v-card-text>
  </v-card>
</template>

<style scoped>
.facts {
  display: grid;
  grid-template-columns: minmax(160px, max-content) 1fr;
  gap: 4px 16px;
}
.facts dt {
  font-weight: 500;
}
.pre {
  white-space: pre-line;
}
.years {
  max-width: 260px;
}
.label {
  max-height: 120px;
  max-width: 240px;
  object-fit: contain;
}
</style>
