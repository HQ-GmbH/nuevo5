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
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import type { NewsletterBody } from './newsletters';

const props = defineProps<{ newsletterId: number | null; values: NewsletterBody }>();
const open = defineModel<boolean>('open', { required: true });
const { t } = useI18n();
const session = useSessionStore();

const recipient = ref('');
const sending = ref(false);
const invalid = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);

watch(open, () => {
  message.value = null;
  invalid.value = false;
});

function problemText(problem: Problem): string {
  switch (problem.code) {
    case 'rate_limit':
      return t('newsletters.testMail.limit', Math.max(1, Math.ceil((problem.retryAfter ?? 60) / 60)));
    case 'send_failed':
      return t('newsletters.testMail.refused');
    case 'template_error':
      return t('newsletters.testMail.broken');
    default:
      return t(problemKey(problem));
  }
}

async function send(): Promise<void> {
  message.value = null;
  invalid.value = false;
  sending.value = true;
  try {
    const answer = await session.api().post<{ recipient: string; remaining: number }>('/newsletters/test-mail', { recipient: recipient.value.trim(), id: props.newsletterId, values: props.values });
    message.value = { type: 'success', text: t('newsletters.testMail.sent', { recipient: answer.recipient }) };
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
      <v-card-title tag="h2">{{ t('newsletters.testMail.title') }}</v-card-title>
      <v-form @submit.prevent="send">
        <v-card-text>
          <p class="mb-3">{{ t('newsletters.testMail.text') }}</p>
          <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>
          <v-text-field v-model="recipient" type="email" autofocus required aria-required="true" autocomplete="email" maxlength="255" :label="t('newsletters.testMail.recipient')" :hint="t('newsletters.testMail.recipientHint')" persistent-hint :error-messages="invalid ? [t('newsletters.invalidMail')] : []" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="open = false">{{ t('newsletters.close') }}</v-btn>
          <v-btn type="submit" color="primary" variant="flat" :prepend-icon="mdiSend" :loading="sending" :disabled="(recipient ?? '').trim() === ''">{{ t('newsletters.testMail.send') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
