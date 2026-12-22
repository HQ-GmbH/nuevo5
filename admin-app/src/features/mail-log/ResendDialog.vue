<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Sends a logged mail again. Names the recipients and attachments before anything is sent; mails with personal links only
// go to those who got them before.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, type Problem } from '../../api/client';
import type { MailLogMail } from '../../api/types/mail-log';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { looksLikeAddress, MAX_RECIPIENTS, parseRecipients } from './mailLog';

const props = defineProps<{ mail: MailLogMail }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ sent: [recipients: string[]] }>();
const { t } = useI18n();
const session = useSessionStore();

const chosen = ref<string[]>([]);
const others = ref('');
const sending = ref(false);
const error = ref<string | null>(null);

watch(open, (value) => {
  if (value) {
    // Nobody is chosen if there are several: each one is a decision
    chosen.value = props.mail.recipients.length === 1 ? [...props.mail.recipients] : [];
    others.value = '';
    error.value = null;
  }
});

const recipients = computed(() => parseRecipients([...chosen.value, props.mail.secretLinks ? '' : others.value ?? ''].join('\n')));
const invalid = computed(() => recipients.value.filter((address) => !looksLikeAddress(address)));
const attachments = computed(() => props.mail.attachments.filter((file) => file.available));

function problemText(problem: Problem): string {
  switch (problem.code) {
    case 'secret_links':
    case 'sender_missing':
    case 'send_failed':
      return t(`mailLog.resend.error.${problem.code}`);
    default:
      return problem.status === 422 ? t('mailLog.resend.error.address') : t(problemKey(problem));
  }
}

async function send(): Promise<void> {
  error.value = null;
  if (recipients.value.length === 0) {
    error.value = t('mailLog.resend.error.none');
    return;
  }
  if (invalid.value.length > 0) {
    error.value = t('mailLog.resend.error.invalid', { addresses: invalid.value.join(', ') });
    return;
  }
  if (recipients.value.length > MAX_RECIPIENTS) {
    error.value = t('mailLog.resend.error.tooMany', { max: MAX_RECIPIENTS });
    return;
  }
  sending.value = true;
  try {
    const answer = await session.api().post<{ recipients: string[] }>(`/mail-log/${props.mail.id}/resend`, { recipients: recipients.value });
    open.value = false;
    emit('sent', answer.recipients);
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    error.value = problemText(e.problem);
  } finally {
    sending.value = false;
  }
}
</script>

<template>
  <ConfirmDialog v-model:open="open" :title="t('mailLog.resend.title')" :text="t('mailLog.resend.text')" :confirm-label="t('mailLog.resend.confirm', recipients.length)" :busy="sending" @confirm="send">
    <v-alert v-if="error" type="error" variant="tonal" density="compact" class="my-3" role="alert">{{ error }}</v-alert>
    <fieldset class="recipients mt-3">
      <legend class="font-weight-medium">{{ t('mailLog.resend.original') }}</legend>
      <v-checkbox v-for="address in mail.recipients" :key="address" v-model="chosen" :value="address" :label="address" density="compact" hide-details />
      <p v-if="mail.recipients.length === 0">{{ t('mailLog.resend.noOriginal') }}</p>
    </fieldset>
    <v-alert v-if="mail.secretLinks" type="info" variant="tonal" density="compact" class="my-3">{{ t('mailLog.resend.secret') }}</v-alert>
    <v-textarea v-else v-model="others" rows="1" auto-grow autocomplete="off" :label="t('mailLog.resend.others')" :hint="t('mailLog.resend.othersHint')" persistent-hint class="my-3" />
    <p v-if="recipients.length > 0" class="mt-3" aria-live="polite">{{ t('mailLog.resend.to', { recipients: recipients.join(', ') }) }}</p>
    <p v-if="attachments.length > 0" class="mt-2">{{ t('mailLog.resend.attachments', { files: attachments.map((file) => file.name).join(', ') }) }}</p>
    <p v-if="attachments.some((file) => file.source === 'template')" class="mt-2">{{ t('mailLog.resend.today') }}</p>
  </ConfirmDialog>
</template>

<style scoped>
.recipients {
  border: 0;
  min-width: 0;
}
</style>
