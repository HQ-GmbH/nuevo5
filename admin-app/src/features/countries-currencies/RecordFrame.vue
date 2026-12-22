<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Frame of the pages of a single record: title, deleting, loading, messages, the form with its button, the question about
// consequences. The cards of the form are the default slot; "after" is outside the form.
import { useI18n } from 'vue-i18n';
import type { RouteLocationRaw } from 'vue-router';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ConsequencesDialog from './ConsequencesDialog.vue';
import type { RecordPage } from './record';

defineProps<{
  title: string;
  /** The record exists already (or is being loaded) */
  existing: boolean;
  /** State and steps of useRecord() */
  page: RecordPage<{ id: number; changed: string }>;
  back: RouteLocationRaw;
  backLabel: string;
  /** Name in the question before deleting; null: cannot be deleted */
  deleteLabel: string | null;
}>();
const { t } = useI18n();
</script>

<template>
  <PageHeader :title="title" preview>
    <template #actions>
      <v-btn variant="text" :to="back">{{ backLabel }}</v-btn>
      <slot name="actions" />
      <v-btn v-if="deleteLabel !== null && page.canDelete.value" variant="text" color="error" :loading="page.deleting.value" @click="page.remove(deleteLabel)">{{ t('confirm.delete') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="page.loadError.value" type="error" variant="tonal" role="alert">{{ page.loadError.value }}</v-alert>
  <v-alert v-if="page.deleteError.value" type="error" variant="tonal" role="alert" class="mb-3">{{ page.deleteError.value }}</v-alert>
  <v-progress-linear v-if="existing && !page.record.value && !page.loadError.value" indeterminate :aria-label="t('baseData.loading')" />

  <template v-if="!existing || page.record.value">
    <form @submit.prevent="page.save()">
      <slot />
      <SaveMessages :message="page.message.value" :conflict="page.conflict.value" @reload="page.reload()" @force="page.save(true)" />
      <div v-if="page.canSave.value" class="save-row">
        <v-btn type="submit" color="primary" variant="flat" :loading="page.saving.value" :disabled="!page.dirty.value">{{ t('baseData.save') }}</v-btn>
      </div>
    </form>
    <slot name="after" />
  </template>
  <ConsequencesDialog :question="page.question.value" />
</template>
