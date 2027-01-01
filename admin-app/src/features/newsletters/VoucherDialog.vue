<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Voucher of a newsletter: every recipient gets an own code in place of the placeholder. Preview and test mail have an
// example code.
import { computed, defineAsyncComponent, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { NewsletterVoucher } from '../../api/types/newsletters';
import EntityField from '../../components/EntityField.vue';
import { LIMITS, VOUCHER_CODE } from './newsletters';

const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

const props = defineProps<{ element: NewsletterVoucher; locked: boolean }>();
const emit = defineEmits<{ apply: [element: NewsletterVoucher]; close: [] }>();
const { t } = useI18n();

const voucherId = ref<number | null>(props.element.voucherId);
const headline = ref<string | null>(props.element.headline);
const content = ref(props.element.content);
const editor = ref<{ insert: (text: string) => void } | null>(null);
/** The code may also stand in the text of the newsletter */
const hasCode = computed(() => `${headline.value ?? ''}${content.value}`.includes('$sVoucher.code'));

function apply(): void {
  emit('apply', { ...props.element, voucherId: voucherId.value, headline: (headline.value ?? '').trim(), content: content.value });
}
</script>

<template>
  <v-dialog :model-value="true" max-width="900" :persistent="!locked" scrollable aria-labelledby="newsletter-voucher-title" @keydown.esc="emit('close')" @update:model-value="emit('close')">
    <v-card>
      <v-card-title id="newsletter-voucher-title" tag="h2">{{ t('newsletters.elements.voucher') }}</v-card-title>
      <v-card-text>
        <EntityField v-model="voucherId" type="voucher" :filter="{ individual: true }" :readonly="locked" :label="t('newsletters.voucher.voucher')" :hint="t('newsletters.voucher.voucherHint')" class="mb-4" />
        <v-text-field v-model="headline" :readonly="locked" :maxlength="LIMITS.headline" :label="t('newsletters.field.headline')" class="mb-2" />
        <HtmlEditor ref="editor" v-model="content" :label="t('newsletters.voucher.content')" :maxlength="LIMITS.content" :disabled="locked" />
        <div v-if="!locked" class="d-flex flex-wrap align-center ga-2 mt-3">
          <v-btn size="small" variant="tonal" :title="VOUCHER_CODE" @click="editor?.insert(VOUCHER_CODE)">{{ t('newsletters.voucher.insertCode') }}</v-btn>
          <span v-if="!hasCode" class="text-body-2" role="status">{{ t('newsletters.voucher.noCode') }}</span>
        </div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('close')">{{ t(locked ? 'newsletters.close' : 'newsletters.elements.cancel') }}</v-btn>
        <v-btn v-if="!locked" color="primary" variant="flat" :disabled="voucherId === null" @click="apply">{{ t('newsletters.elements.apply') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
