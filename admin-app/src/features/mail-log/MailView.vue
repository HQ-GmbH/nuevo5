<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One logged mail. The HTML is shown in a frame without scripts and links; pictures of other hosts are only loaded after
// the user has agreed, from a document of its own (docs/backend/mail-log.md).
import { mdiDeleteOutline, mdiImageOutline, mdiPaperclip, mdiSend } from '@mdi/js';
import { computed, inject, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { MailLogMail } from '../../api/types/mail-log';
import PageHeader from '../../components/PageHeader.vue';
import SandboxPreview from '../../components/SandboxPreview.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { type AdminConfig, apiUrl } from '../../config';
import { formatDateTime } from '../../format';
import { useMissingRecord } from '../../missingRecord';
import { hasExternalContent } from '../../preview';
import { useSessionStore } from '../../stores/session';
import { useTemplateNames } from '../mail-templates/useTemplateNames';
import ResendDialog from './ResendDialog.vue';

const props = defineProps<{ id: string }>();
const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();
const names = useTemplateNames();
const config = inject<AdminConfig | null>('config', null);

const data = ref<MailLogMail | null>(null);
const loading = ref(false);
const deleting = ref(false);
const message = ref<{ type: 'success' | 'error' | 'warning'; text: string } | null>(null);
const tab = ref<'html' | 'text'>('html');
const pictures = ref(false);
const resending = ref(false);

const external = computed(() => config !== null && data.value?.html != null && hasExternalContent(data.value.html, window.location.origin));
const contentUrl = computed(() => (config === null ? '' : apiUrl(config, `/mail-log/${props.id}/content`)));
const template = computed(() => (data.value?.template ? names({ name: data.value.template, label: null, group: 'system' }).title : null));

async function load(): Promise<void> {
  const { id } = props;
  data.value = null;
  message.value = null;
  pictures.value = false;
  loading.value = true;
  try {
    const answer = await session.api().get<MailLogMail>(`/mail-log/${id}`);
    if (id === props.id) {
      data.value = answer;
      tab.value = answer.html === null ? 'text' : 'html';
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'warning', text: t(problemKey(error.problem)) };
  } finally {
    loading.value = false;
  }
}
watch(() => props.id, load, { immediate: true });

async function loadPictures(): Promise<void> {
  pictures.value = await ask({ title: t('mailLog.pictures.title'), text: t('mailLog.pictures.text'), confirmLabel: t('mailLog.pictures.confirm') });
}

async function remove(): Promise<void> {
  if (!(await ask({ title: t('mailLog.delete.title', 1), text: t('mailLog.delete.text'), confirmLabel: t('mailLog.delete.confirm'), danger: true }))) {
    return;
  }
  deleting.value = true;
  try {
    await session.api().post('/mail-log/delete', { ids: [Number(props.id)] });
    await router.push({ name: 'mail-log' });
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  } finally {
    deleting.value = false;
  }
}

function sent(recipients: string[]): void {
  message.value = { type: 'success', text: t('mailLog.resend.done', { recipients: recipients.join(', ') }) };
}
</script>

<template>
  <PageHeader :title="data ? data.subject || t('mailLog.noSubject') : t('mailLog.title')">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'mail-log' }">{{ t('mailLog.back') }}</v-btn>
      <v-btn v-if="data && session.can('maillog', 'manage')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="deleting" @click="remove">{{ t('mailLog.delete.confirm') }}</v-btn>
      <v-btn v-if="data && session.can('maillog', 'resend')" color="primary" variant="flat" :prepend-icon="mdiSend" @click="resending = true">{{ t('mailLog.resend.open') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-4" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('mailLog.title')" />

  <template v-if="data">
    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('mailLog.section.head') }}</v-card-title>
      <v-card-text>
        <dl class="mail-head">
          <dt>{{ t('mailLog.column.sentAt') }}</dt><dd>{{ formatDateTime(data.sentAt, locale) }}</dd>
          <dt>{{ t('mailLog.column.sender') }}</dt><dd><a v-if="data.sender" :href="`mailto:${data.sender}`">{{ data.sender }}</a><template v-else>{{ t('mailLog.noSender') }}</template></dd>
          <dt>{{ t('mailLog.column.recipients') }}</dt><dd><template v-for="(address, index) in data.recipients" :key="address">{{ index > 0 ? ', ' : '' }}<a :href="`mailto:${address}`">{{ address }}</a></template></dd>
          <template v-if="data.template">
            <dt>{{ t('mailLog.column.template') }}</dt>
            <dd>
              <router-link v-if="data.templateId !== null && session.can('mail', 'read')" :to="{ name: 'mail-template', params: { id: String(data.templateId) } }">{{ template }}</router-link>
              <template v-else>{{ template }}</template>
            </dd>
          </template>
          <template v-if="data.orderId !== null">
            <dt>{{ t('mailLog.column.order') }}</dt><dd><router-link :to="{ name: 'order', params: { id: String(data.orderId) } }">{{ data.orderNumber }}</router-link></dd>
          </template>
          <template v-if="data.shop"><dt>{{ t('mailLog.column.shop') }}</dt><dd>{{ data.shop }}</dd></template>
        </dl>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('mailLog.section.content') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('mailLog.contentText') }}</p>
        <v-tabs v-if="data.html !== null && data.text !== null" v-model="tab" class="mb-3" :aria-label="t('mailLog.section.content')">
          <v-tab value="html">{{ t('mailLog.part.html') }}</v-tab>
          <v-tab value="text">{{ t('mailLog.part.text') }}</v-tab>
        </v-tabs>
        <template v-if="tab === 'html' && data.html !== null">
          <template v-if="pictures">
            <v-btn size="small" variant="tonal" class="mb-2" @click="pictures = false">{{ t('mailLog.pictures.hide') }}</v-btn>
            <!-- empty sandbox: no scripts, forms, links or access to this page; the answer has its own Content-Security-Policy -->
            <iframe sandbox="" referrerpolicy="no-referrer" :src="contentUrl" :title="t('mailLog.frame')" class="mail-frame" />
          </template>
          <template v-else>
            <v-btn v-if="external" size="small" variant="tonal" :prepend-icon="mdiImageOutline" class="mb-2" @click="loadPictures">{{ t('mailLog.pictures.load') }}</v-btn>
            <SandboxPreview :html="data.html" :title="t('mailLog.frame')" :height="560" />
          </template>
        </template>
        <pre v-else-if="data.text !== null" class="mail-text">{{ data.text }}</pre>
        <p v-else>{{ t('mailLog.noContent') }}</p>
      </v-card-text>
    </v-card>

    <v-card v-if="data.links.length > 0" tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('mailLog.section.links') }}</v-card-title>
      <v-card-text>
        <p class="mb-2">{{ t('mailLog.linksText') }}</p>
        <ul class="plain-list">
          <li v-for="link in data.links" :key="link.url + link.text">
            <template v-if="link.text">{{ link.text }}: </template><span class="mail-address">{{ link.url }}</span>
            <v-chip v-if="link.secret" size="x-small" variant="tonal" color="warning" class="ms-1">{{ t('mailLog.secret') }}</v-chip>
          </li>
        </ul>
      </v-card-text>
    </v-card>

    <v-card v-if="data.attachments.length > 0" tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('mailLog.section.attachments') }}</v-card-title>
      <v-card-text>
        <ul class="plain-list">
          <li v-for="file in data.attachments" :key="file.source + file.name">
            <v-icon :icon="mdiPaperclip" size="16" aria-hidden="true" /> {{ file.name }} – {{ t(file.available ? `mailLog.attachment.${file.source}` : 'mailLog.attachment.missing') }}
          </li>
        </ul>
      </v-card-text>
    </v-card>

    <ResendDialog v-model:open="resending" :mail="data" @sent="sent" />
  </template>
</template>

<style scoped>
.mail-head {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 16px;
}
.mail-head dt {
  font-weight: 500;
}
.mail-head dd {
  overflow-wrap: anywhere;
}
.mail-frame {
  display: block;
  width: 100%;
  height: 560px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  background: #fff;
}
.mail-text {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  font: inherit;
}
.mail-address {
  overflow-wrap: anywhere;
}
.plain-list {
  padding-inline-start: 1.25rem;
}
</style>
