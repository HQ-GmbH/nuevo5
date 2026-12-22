<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Sends a test mail to exactly one address that is entered here; no address is suggested.
import { mdiSend } from '@mdi/js';
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, type Problem } from '../../api/client';
import ShopSelect from '../../components/ShopSelect.vue';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { invalidValues } from './mailTemplates';

const props = defineProps<{
  templateId: number;
  /** Shop of the preview */
  shopId: number | null;
  /** Texts that are not saved yet */
  values: Record<string, string | boolean>;
}>();
const open = defineModel<boolean>('open', { required: true });
const { t } = useI18n();
const session = useSessionStore();

const recipient = ref('');
const shop = ref<number | null>(null);
const sending = ref(false);
const invalid = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);

watch(open, (value) => {
  if (value) {
    shop.value = props.shopId;
    message.value = null;
    invalid.value = false;
  }
}, { immediate: true });

function problemText(problem: Problem): string {
  const fields = invalidValues(problem).map((field) => t(`mailTemplates.field.${field}`));
  if (fields.length > 0) {
    return t('mailTemplates.error.invalidFields', { fields: fields.join(', ') });
  }
  switch (problem.code) {
    case 'rate_limit':
      return t('mailTemplates.testMail.limit', Math.max(1, Math.ceil((problem.retryAfter ?? 60) / 60)));
    case 'send_failed':
      return t('mailTemplates.testMail.refused');
    case 'template_error':
      return t('mailTemplates.testMail.broken');
    default:
      return t(problemKey(problem));
  }
}

async function send(): Promise<void> {
  message.value = null;
  invalid.value = false;
  sending.value = true;
  try {
    const answer = await session.api().post<{ recipient: string; remaining: number }>(`/mail-templates/${props.templateId}/test-mail`, {
      recipient: recipient.value.trim(), shopId: shop.value, values: props.values,
    });
    message.value = { type: 'success', text: t('mailTemplates.testMail.sent', answer) };
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    invalid.value = error.problem.errors?.some((item) => item.field === 'recipient') ?? false;
    message.value = invalid.value ? null : { type: 'error', text: problemText(error.problem) };
  } finally {
    sending.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="560">
    <v-card>
      <v-card-title tag="h2">{{ t('mailTemplates.testMail.title') }}</v-card-title>
      <v-form @submit.prevent="send">
        <v-card-text>
          <p class="mb-2">{{ t('mailTemplates.testMail.text') }}</p>
          <p v-if="Object.keys(values).length > 0" class="mb-2">{{ t('mailTemplates.testMail.unsaved') }}</p>
          <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="my-3" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>
          <v-text-field v-model="recipient" type="email" autofocus required aria-required="true" autocomplete="email" :label="t('mailTemplates.testMail.recipient')" :hint="t('mailTemplates.testMail.recipientHint')" persistent-hint maxlength="255" class="my-3" :error-messages="invalid ? [t('mailTemplates.field.address')] : []" />
          <ShopSelect v-model="shop" :label="t('mailTemplates.testMail.shop')" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="open = false">{{ t('mailTemplates.testMail.close') }}</v-btn>
          <v-btn type="submit" color="primary" variant="flat" :prepend-icon="mdiSend" :loading="sending" :disabled="recipient.trim() === ''">{{ t('mailTemplates.testMail.send') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
