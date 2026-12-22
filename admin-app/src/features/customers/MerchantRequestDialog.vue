<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Accepts or rejects the request of a customer for a merchant group. The mail is prepared from the template and can be
// changed; the request is answered only if the mail could be sent.
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, type FieldError } from '../../api/client';
import type { MerchantRequest, MerchantRequestMail } from '../../api/types/customers';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { merchantRequestError } from './merchantRequest';

const props = defineProps<{ request: { id: number; accept: boolean } | null }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ answered: [text: string] }>();
const { t } = useI18n();
const session = useSessionStore();
const id = useId();
returnFocus(open);

const FIELDS = ['fromMail', 'fromName', 'subject'] as const;
const customer = ref<MerchantRequest | null>(null);
const mail = ref<MerchantRequestMail>({ fromMail: '', fromName: '', subject: '', content: '' });
const loading = ref(false);
const sending = ref(false);
const error = ref<string | null>(null);
const errors = ref<FieldError[]>([]);
const accept = computed(() => props.request?.accept === true);
const title = computed(() => t(accept.value ? 'merchantRequest.acceptTitle' : 'merchantRequest.rejectTitle'));
const group = computed(() => customer.value?.customerGroup.name ?? customer.value?.customerGroup.key ?? '');
let loads = 0;

async function load(): Promise<void> {
  const { request } = props;
  if (request === null) {
    return;
  }
  const own = ++loads;
  customer.value = null;
  error.value = null;
  errors.value = [];
  loading.value = true;
  try {
    const answer = await session.api().get<MerchantRequest>(`/customers/${request.id}/merchant-request?decision=${request.accept ? 'accept' : 'reject'}`);
    if (own === loads) {
      customer.value = answer;
      mail.value = { ...answer.mail };
    }
  } catch (reason) {
    if (own === loads) {
      error.value = merchantRequestError(reason);
    }
  } finally {
    if (own === loads) {
      loading.value = false;
    }
  }
}
watch(open, (value) => {
  if (value) {
    void load();
  }
});

function fieldErrors(field: string): string[] {
  return errors.value.filter((entry) => entry.field === field).map(({ code }) => t(['required', 'email', 'too_long'].includes(code) ? `merchantRequest.fieldError.${code}` : 'merchantRequest.fieldError.invalid'));
}

function close(): void {
  if (!sending.value) {
    open.value = false;
  }
}

async function send(): Promise<void> {
  const { request } = props;
  if (request === null || customer.value === null || sending.value) {
    return;
  }
  sending.value = true;
  error.value = null;
  errors.value = [];
  try {
    await session.api().post(`/customers/${request.id}/merchant-request/${request.accept ? 'accept' : 'reject'}`, { customerGroup: customer.value.customerGroup.key, ...mail.value });
    open.value = false;
    emit('answered', t(request.accept ? 'merchantRequest.accepted' : 'merchantRequest.rejected', { name: customer.value.company ?? customer.value.name }));
  } catch (reason) {
    error.value = merchantRequestError(reason);
    errors.value = reason instanceof ApiError && reason.status === 422 ? reason.problem.errors ?? [] : [];
  } finally {
    sending.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="open" persistent max-width="720" scrollable :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => { if (!value) close(); }">
    <v-card @keydown.esc.stop="close">
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ title }}</v-card-title>
      <v-card-text>
        <v-progress-linear v-if="loading" indeterminate :aria-label="t('merchantRequest.loading')" />
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ t(error) }}</v-alert>
        <template v-if="customer">
          <p class="mb-3 mt-0">
            {{ t(accept ? 'merchantRequest.acceptText' : 'merchantRequest.rejectText', { name: customer.company ? `${customer.company}, ${customer.name}` : customer.name, group }) }}
          </p>
          <p class="mb-3 text-body-2 mt-0">{{ t('merchantRequest.recipient', { email: customer.email }) }}</p>
          <v-alert v-if="customer.mail.subject === '' && customer.mail.content === ''" type="info" variant="tonal" density="compact" class="mb-3">{{ t('merchantRequest.noTemplate') }}</v-alert>
          <v-text-field v-for="field in FIELDS" :key="field" v-model="mail[field]" :label="t(`merchantRequest.${field}`)" :error-messages="fieldErrors(field)" :type="field === 'fromMail' ? 'email' : 'text'" maxlength="255" />
          <v-textarea v-model="mail.content" :label="t('merchantRequest.content')" :error-messages="fieldErrors('content')" rows="10" auto-grow />
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn :disabled="sending" autofocus @click="close">{{ t('merchantRequest.cancel') }}</v-btn>
        <v-btn v-if="customer" color="primary" variant="flat" :loading="sending" @click="send">{{ t(accept ? 'merchantRequest.sendAccept' : 'merchantRequest.sendReject') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
