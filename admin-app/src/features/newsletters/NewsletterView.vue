<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One newsletter: text with preview, recipients with their number, term, release and progress of the sending
// (docs/backend/newsletters.md). A released newsletter is locked, so that everybody gets the same text.
import { mdiContentCopy, mdiDeleteOutline, mdiDotsVertical, mdiEmailFastOutline, mdiPlayOutline, mdiSend, mdiUndoVariant } from '@mdi/js';
import { computed, defineAsyncComponent, onMounted, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError, type Problem, type TemplateError } from '../../api/client';
import type { Newsletter, NewsletterFields, NewsletterFormOptions, NewsletterRecipientCount } from '../../api/types/newsletters';
import EntityField from '../../components/EntityField.vue';
import InfoHint from '../../components/InfoHint.vue';
import PageHeader from '../../components/PageHeader.vue';
import RunProgress from '../../components/RunProgress.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatDateTime, formatNumber } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { fromTimeInput, hasSelection, LIMITS, type NewsletterBody, newsletterBody, newsletterState, PLACEHOLDERS, STATUS_COLORS, toTimeInput } from './newsletters';
import NewsletterElements from './NewsletterElements.vue';
import NewsletterPreview from './NewsletterPreview.vue';
import NewsletterResult from './NewsletterResult.vue';
import NewsletterTestMail from './NewsletterTestMail.vue';
import TextError from './TextError.vue';

const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

const COUNT_PAUSE_MS = 400;

const props = defineProps<{ id?: string }>();
const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();

const data = ref<Newsletter | null>(null);
const options = ref<NewsletterFormOptions | null>(null);
const edit = ref<NewsletterFields>(newsletterState(null));
const stored = ref<NewsletterFields>(newsletterState(null));
const loading = ref(false);
const loadError = ref<string | null>(null);
const removed = ref(false);
const tab = ref<'edit' | 'preview'>('edit');
const testMail = ref(false);
const editorField = ref<{ insert: (text: string) => void } | null>(null);
const textError = shallowRef<TemplateError | null>(null);

const isNew = computed(() => props.id === undefined);
const canWrite = computed(() => session.can('newslettermanager', 'write'));
const status = computed(() => data.value?.status ?? 'draft');
const released = computed(() => status.value === 'scheduled' || status.value === 'sending');
/** Text, recipients and term cannot be changed */
const locked = computed(() => !canWrite.value || released.value || status.value === 'sent');
const dirty = computed(() => JSON.stringify(edit.value) !== JSON.stringify(stored.value));
const body = computed<NewsletterBody>(() => newsletterBody(isNew.value ? null : stored.value, edit.value));
const classicModule = computed(() => findMenuItemByController(session.menu, 'NewsletterManager'));

const senders = computed(() => (options.value?.senders ?? []).map((sender) => ({ value: sender.id, title: `${sender.name} <${sender.email}>` })));
const templates = computed(() => (options.value?.templates ?? []).map((template) => ({ value: template.id, title: template.name })));
const customerGroups = computed(() => (options.value?.customerGroups ?? []).map((group) => ({ value: group.key, title: group.name })));
const recipientGroups = computed(() => (options.value?.recipientGroups ?? []).map((group) => ({ value: group.id, title: group.name })));

function apply(answer: Newsletter): void {
  data.value = answer;
  edit.value = newsletterState(answer);
  stored.value = newsletterState(answer);
}

/** Own texts for the answers of saving, releasing and withdrawing */
function ownProblem(problem: Problem): string | null {
  textError.value = problem.code === 'template_error' ? (problem.templateErrors?.[0] ?? null) : null;
  return ['released', 'sent', 'deliveries_summed', 'template_error'].includes(problem.code ?? '') ? `newsletters.problem.${problem.code}` : null;
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<NewsletterBody, Newsletter>({
  get method() {
    return isNew.value ? 'post' as const : 'put' as const;
  },
  path: () => (isNew.value ? '/newsletters' : `/newsletters/${props.id}`),
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    apply(answer);
    if (isNew.value) {
      void router.replace({ name: 'newsletter', params: { id: String(answer.id) } });
    }
  },
  problemKey: ownProblem,
});
useUnsavedChanges(() => dirty.value && !removed.value);

async function submit(extra: NewsletterBody = {}, force = false): Promise<void> {
  textError.value = null;
  await save({ ...body.value, ...extra }, force);
}

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  clear();
  textError.value = null;
  data.value = null;
  loading.value = true;
  try {
    options.value ??= await session.api().get<NewsletterFormOptions>('/newsletters/form-options');
    if (id === undefined) {
      const [sender] = options.value.senders;
      stored.value = newsletterState({ ...options.value.defaults, ...(sender ? { senderMail: sender.email, senderName: sender.name } : {}) });
      edit.value = newsletterState(stored.value);
      return;
    }
    const answer = await session.api().get<Newsletter>(`/newsletters/${id}`);
    if (id === props.id) {
      apply(answer);
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  } finally {
    loading.value = false;
  }
}
// After creating, the address changes to the new record, which is there already
watch(() => props.id, (id) => {
  if (id === undefined || data.value?.id !== Number(id)) {
    tab.value = 'edit';
    void load();
  }
});
onMounted(load);

function takeSender(id: number | null): void {
  const sender = options.value?.senders.find((item) => item.id === id);
  if (sender) {
    edit.value.senderMail = sender.email;
    edit.value.senderName = sender.name;
  }
}

// Number of recipients, also for input that is not saved yet

const count = ref<NewsletterRecipientCount | null>(null);
const countFailed = ref(false);
let countRequest = 0;
let countTimer: ReturnType<typeof setTimeout> | undefined;

async function loadCount(): Promise<void> {
  const current = ++countRequest;
  countFailed.value = false;
  const { shopId, confirmedOnly, customerGroups: groups, recipientGroups: lists, customerStreams: streams } = edit.value;
  if (!hasSelection(edit.value)) {
    count.value = { total: 0, unconfirmed: 0, excluded: 0 };
    return;
  }
  try {
    const answer = await session.api().post<NewsletterRecipientCount>('/newsletters/recipient-count', { shopId, confirmedOnly, customerGroups: groups, recipientGroups: lists, customerStreams: streams });
    if (current === countRequest) {
      count.value = answer;
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (current === countRequest) {
      count.value = null;
      countFailed.value = true;
    }
  }
}
watch(() => JSON.stringify([edit.value.shopId, edit.value.confirmedOnly, edit.value.customerGroups, edit.value.recipientGroups, edit.value.customerStreams]), () => {
  clearTimeout(countTimer);
  if (edit.value.shopId > 0) {
    countTimer = setTimeout(() => void loadCount(), COUNT_PAUSE_MS);
  }
});

// Release and sending

const acting = ref(false);
/** Reason why it cannot be released, by the first field the server names */
const releaseErrors = computed(() => errors.value.filter((error) => error.field === 'recipients' || error.field === 'voucher' || (error.field === 'shopId' && error.code === 'inactive') || (error.field === 'content' && error.code === 'required')));

async function act(path: 'release' | 'withdraw', payload?: object): Promise<void> {
  acting.value = true;
  clear();
  textError.value = null;
  try {
    apply(await session.api().post<Newsletter>(`/newsletters/${props.id}/${path}`, payload));
    message.value = { type: 'success', text: t(`newsletters.${path}.done`) };
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    const { problem } = error;
    if (problem.status === 409 && problem.code === 'changed') {
      message.value = { type: 'warning', text: t('newsletters.problem.changed') };
    } else {
      errors.value = problem.errors ?? [];
      message.value = releaseErrors.value.length > 0 ? null : { type: 'error', text: t(ownProblem(problem) ?? problemKey(problem)) };
    }
  } finally {
    acting.value = false;
  }
}

async function release(): Promise<void> {
  clearTimeout(countTimer);
  await loadCount();
  const total = count.value?.total ?? 0;
  if (count.value !== null && total === 0) {
    clear();
    errors.value = [{ field: 'recipients', code: 'no_recipients' }];
    return;
  }
  const unconfirmed = count.value?.unconfirmed ?? 0;
  const excluded = count.value?.excluded ?? 0;
  const { scheduledAt } = stored.value;
  const later = scheduledAt !== null && new Date(scheduledAt.replace(' ', 'T')) > new Date();
  const confirmed = await ask({
    title: t('newsletters.release.title'),
    text: [
      count.value === null ? t('newsletters.release.unknownCount') : t('newsletters.release.count', { n: formatNumber(total, 0, locale.value) }, total),
      later ? t('newsletters.release.later', { time: formatDateTime(scheduledAt, locale.value) }) : t('newsletters.release.now'),
      ...(unconfirmed > 0 ? [t('newsletters.release.unconfirmed', { n: formatNumber(unconfirmed, 0, locale.value) }, unconfirmed)] : []),
      ...(excluded > 0 ? [t('newsletters.excluded', { n: formatNumber(excluded, 0, locale.value) }, excluded)] : []),
      ...(status.value === 'paused' ? [t('newsletters.release.rest')] : []),
      t('newsletters.release.final'),
    ].join(' '),
    confirmLabel: t('newsletters.release.action'),
  });
  if (confirmed) {
    await act('release', { changed: data.value?.changed ?? null });
  }
}

async function withdraw(): Promise<void> {
  if (await ask({ title: t('newsletters.withdraw.title'), text: t('newsletters.withdraw.text'), confirmLabel: t('newsletters.withdraw.action') })) {
    await act('withdraw');
  }
}

const runStopped = computed(() => status.value === 'sending' && data.value?.run != null && !data.value.run.finished && data.value.run.backgroundError !== null);
/** Released in the classic backend: only the cron address sends it */
const onlyCron = computed(() => released.value && (data.value?.run == null || data.value.run.finished));

/** Status and numbers after sending; "published" may have been changed in the meantime and stays. */
async function refresh(): Promise<void> {
  const { id } = props;
  try {
    const answer = await session.api().get<Newsletter>(`/newsletters/${id}`);
    if (id === props.id) {
      const { published } = edit.value;
      const changed = dirty.value;
      apply(answer);
      if (changed) {
        edit.value.published = published;
      }
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  }
}

async function duplicate(): Promise<void> {
  acting.value = true;
  clear();
  try {
    const copy = await session.api().post<Newsletter>(`/newsletters/${props.id}/duplicate`);
    await router.push({ name: 'newsletter', params: { id: String(copy.id) } });
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  } finally {
    acting.value = false;
  }
}

const { remove, busy, error: deleteError } = useDelete({
  type: 'newsletter',
  path: (id) => `/newsletters/${id}`,
  text: () => t('newsletters.deleteText'),
  problemKey: (problem) => (problem.code === 'released' ? 'newsletters.problem.released' : null),
  done: () => {
    removed.value = true;
    void router.push({ name: 'newsletters' });
  },
});
</script>

<template>
  <PageHeader :title="isNew ? t('newsletters.new') : (data ? data.subject || t('newsletters.noSubject') : t('newsletters.title'))" :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null">
    <template v-if="data" #status>
      <v-chip size="small" variant="tonal" :color="STATUS_COLORS[data.status]">{{ t(`newsletters.status.${data.status}`) }}</v-chip>
    </template>
    <template #actions>
      <v-btn variant="text" :to="{ name: 'newsletters' }">{{ t('newsletters.backToList') }}</v-btn>
      <v-menu v-if="data && (canWrite || session.can('newslettermanager', 'delete'))">
        <template #activator="{ props: activator }">
          <v-btn v-bind="activator" variant="text" :append-icon="mdiDotsVertical" :loading="busy">{{ t('newsletters.more') }}</v-btn>
        </template>
        <v-list>
          <v-list-item v-if="canWrite" :prepend-icon="mdiContentCopy" :title="t('newsletters.duplicate')" @click="duplicate" />
          <v-list-item v-if="session.can('newslettermanager', 'delete')" :prepend-icon="mdiDeleteOutline" base-color="error" :title="t('newsletters.delete')" @click="remove(data.id, data.subject || t('newsletters.noSubject'))" />
        </v-list>
      </v-menu>
      <v-btn v-if="canWrite" variant="text" :prepend-icon="mdiEmailFastOutline" :disabled="loading || loadError !== null" @click="testMail = true">{{ t('newsletters.testMail.title') }}</v-btn>
      <v-btn v-if="canWrite && !released" color="primary" variant="flat" :loading="saving" :disabled="(!dirty && !isNew) || loading || loadError !== null" @click="submit()">{{ t('newsletters.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit({}, true)" />
  <TextError v-if="textError" :error="textError" class="mb-3">
    <v-btn v-if="dirty || isNew" size="small" variant="tonal" class="mt-2" @click="submit({ ignoreTemplateErrors: true })">{{ t('newsletters.textError.saveAnyway') }}</v-btn>
  </TextError>
  <v-alert v-for="error in releaseErrors" :key="error.field" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">{{ t(`newsletters.release.missing.${error.field === 'voucher' ? error.code : error.field}`) }}</v-alert>
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('newsletters.title')" />

  <template v-if="data || (isNew && options && !loading)">
    <v-card v-if="data && status !== 'sent'" tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('newsletters.sending.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t(`newsletters.sending.${status}`, { time: formatDateTime(data.scheduledAt, locale) }) }}</p>
        <v-alert v-if="onlyCron" type="info" variant="tonal" density="compact" class="mb-3">{{ t('newsletters.sending.onlyCron') }}</v-alert>
        <RunProgress v-if="status === 'sending' && data.run && !data.run.finished" :key="`${data.run.id}-${data.run.background}`" run-type="newsletters" :run-id="data.run.id" :title="t('newsletters.sending.progress')" :stopped-hint="t('newsletters.sending.stoppedHint')" class="mb-3" @finished="refresh" />
        <div v-if="canWrite" class="d-flex flex-wrap align-center ga-2">
          <v-btn v-if="!released" color="primary" variant="flat" :prepend-icon="mdiSend" :loading="acting" :disabled="dirty" @click="release">{{ t('newsletters.release.action') }}</v-btn>
          <v-btn v-if="runStopped || onlyCron" color="primary" variant="flat" :prepend-icon="mdiPlayOutline" :loading="acting" @click="act('release', { changed: data.changed, force: true })">{{ t(runStopped ? 'newsletters.release.resume' : 'newsletters.release.background') }}</v-btn>
          <v-btn v-if="released" variant="tonal" :prepend-icon="mdiUndoVariant" :loading="acting" @click="withdraw">{{ t('newsletters.withdraw.action') }}</v-btn>
          <span v-if="dirty && !released" class="text-body-2">{{ t('newsletters.release.saveFirst') }}</span>
        </div>
      </v-card-text>
    </v-card>
    <NewsletterResult v-if="data && (status !== 'draft' || data.statistics.recipients > 0) && status !== 'scheduled'" :newsletter="data" :currency="options?.currency ?? null" />

    <v-alert v-if="!canWrite" type="info" variant="tonal" density="compact" class="mb-4">{{ t('newsletters.readOnly') }}</v-alert>
    <v-alert v-else-if="locked" type="info" variant="tonal" density="compact" class="mb-4">{{ t(released ? 'newsletters.lockedReleased' : 'newsletters.lockedSent') }}</v-alert>

    <v-tabs v-model="tab" color="primary" class="mb-4" :aria-label="t('newsletters.title')">
      <v-tab id="newsletter-tab-edit" value="edit" aria-controls="newsletter-form">{{ t('newsletters.tab.edit') }}</v-tab>
      <v-tab id="newsletter-tab-preview" value="preview" aria-controls="newsletter-preview">{{ t('newsletters.tab.preview') }}</v-tab>
    </v-tabs>

    <section v-if="tab === 'preview'" id="newsletter-preview" role="tabpanel" aria-labelledby="newsletter-tab-preview">
      <NewsletterPreview :newsletter-id="data?.id ?? null" :values="body" :readonly="!canWrite" />
    </section>

    <!-- stays in the page beside the preview: its input is not saved yet -->
    <v-form v-show="tab === 'edit'" id="newsletter-form" :readonly="locked" @submit.prevent>
      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('newsletters.group.text') }}</v-card-title>
        <v-card-text>
          <div class="field mb-4">
            <v-text-field v-model="edit.subject" required aria-required="true" :maxlength="LIMITS.subject" counter :label="t('newsletters.field.subject')" aria-describedby="newsletter-subject" :error-messages="fieldErrors('subject')" />
            <InfoHint id="newsletter-subject" :label="t('newsletters.field.subject')" :text="t('newsletters.hint.subject')" />
          </div>
          <div class="field mb-4">
            <v-text-field v-model="edit.headline" :maxlength="LIMITS.headline" :label="t('newsletters.field.headline')" aria-describedby="newsletter-headline" :error-messages="fieldErrors('headline')" />
            <InfoHint id="newsletter-headline" :label="t('newsletters.field.headline')" :text="t('newsletters.hint.headline')" />
          </div>
          <HtmlEditor :key="props.id ?? 'new'" ref="editorField" v-model="edit.content" :label="t('newsletters.field.content')" :hint="t('newsletters.hint.content')" :maxlength="LIMITS.content" :disabled="locked" :error-messages="fieldErrors('content')" />
          <div v-if="!locked" class="d-flex flex-wrap align-center ga-1 mt-3" role="group" :aria-label="t('newsletters.placeholder.title')">
            <span class="text-body-2">{{ t('newsletters.placeholder.title') }}</span>
            <InfoHint id="newsletter-placeholders" :label="t('newsletters.placeholder.title')" :text="t('newsletters.placeholder.hint')" />
            <v-btn v-for="[name, code] in PLACEHOLDERS" :key="name" size="small" variant="tonal" :title="code" @click="editorField?.insert(code)">{{ t(`newsletters.placeholder.${name}`) }}</v-btn>
          </div>
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('newsletters.group.elements') }}</v-card-title>
        <v-card-text>
          <NewsletterElements :key="data?.changed ?? 'new'" v-model="edit.elements" :locked="locked" :errors="errors" @moved="errors = errors.filter((error) => !error.field.startsWith('elements'))" />
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('newsletters.group.recipients') }}</v-card-title>
        <v-card-text>
          <p class="mb-4">{{ t('newsletters.recipientsIntro') }}</p>
          <div class="field mb-2">
            <v-select v-model="edit.customerGroups" multiple chips :closable-chips="!locked" :items="customerGroups" :label="t('newsletters.field.customerGroups')" aria-describedby="newsletter-customer-groups" :error-messages="fieldErrors('customerGroups')" />
            <InfoHint id="newsletter-customer-groups" :label="t('newsletters.field.customerGroups')" :text="t('newsletters.hint.customerGroups')" />
          </div>
          <div class="field mb-2">
            <v-select v-model="edit.recipientGroups" multiple chips :closable-chips="!locked" :items="recipientGroups" :label="t('newsletters.field.recipientGroups')" aria-describedby="newsletter-recipient-groups" :error-messages="fieldErrors('recipientGroups')" />
            <InfoHint id="newsletter-recipient-groups" :label="t('newsletters.field.recipientGroups')" :text="t('newsletters.hint.recipientGroups')" />
          </div>
          <EntityField v-model="edit.customerStreams" type="customer-stream" multiple :label="t('newsletters.field.customerStreams')" :hint="t('newsletters.hint.customerStreams')" :readonly="locked" :error-messages="fieldErrors('customerStreams')" class="mb-4" />
          <v-switch v-model="edit.confirmedOnly" color="primary" :disabled="locked" :label="t('newsletters.field.confirmedOnly')" :hint="t('newsletters.hint.confirmedOnly')" persistent-hint class="mb-4" :error-messages="fieldErrors('confirmedOnly')" />
          <div v-if="status !== 'sent'" aria-live="polite">
            <p v-if="countFailed">{{ t('newsletters.countFailed') }}</p>
            <template v-else-if="count">
              <p class="font-weight-medium">{{ t('newsletters.count', { n: formatNumber(count.total, 0, locale) }, count.total) }}</p>
              <v-alert v-if="count.unconfirmed > 0" type="warning" variant="tonal" density="compact" class="mt-2">{{ t('newsletters.unconfirmed', { n: formatNumber(count.unconfirmed, 0, locale) }, count.unconfirmed) }}</v-alert>
              <v-alert v-if="count.excluded > 0" :type="count.total === 0 ? 'warning' : 'info'" variant="tonal" density="compact" class="mt-2">{{ t('newsletters.excluded', { n: formatNumber(count.excluded, 0, locale) }, count.excluded) }}{{ count.total === 0 ? ` ${t('newsletters.nobodyConfirmed')}` : '' }}</v-alert>
            </template>
          </div>
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('newsletters.group.sender') }}</v-card-title>
        <v-card-text>
          <v-select v-if="!locked && senders.length > 0" :model-value="null" :items="senders" :label="t('newsletters.field.sender')" :hint="t('newsletters.hint.sender')" persistent-hint class="mb-4" @update:model-value="takeSender" />
          <div class="field mb-2">
            <v-text-field v-model="edit.senderMail" required aria-required="true" :maxlength="LIMITS.address" :label="t('newsletters.field.senderMail')" aria-describedby="newsletter-sender-mail" :error-messages="fieldErrors('senderMail')" />
            <InfoHint id="newsletter-sender-mail" :label="t('newsletters.field.senderMail')" :text="t('newsletters.hint.senderMail')" />
          </div>
          <div class="field mb-2">
            <v-text-field v-model="edit.senderName" :maxlength="LIMITS.address" :label="t('newsletters.field.senderName')" aria-describedby="newsletter-sender-name" :error-messages="fieldErrors('senderName')" />
            <InfoHint id="newsletter-sender-name" :label="t('newsletters.field.senderName')" :text="t('newsletters.hint.senderName')" />
          </div>
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('newsletters.group.settings') }}</v-card-title>
        <v-card-text>
          <div class="field mb-2">
            <v-text-field :model-value="toTimeInput(edit.scheduledAt)" type="datetime-local" class="short" :label="t('newsletters.field.scheduledAt')" aria-describedby="newsletter-term" :error-messages="fieldErrors('scheduledAt')" @update:model-value="edit.scheduledAt = fromTimeInput($event)" />
            <InfoHint id="newsletter-term" :label="t('newsletters.field.scheduledAt')" :text="t('newsletters.hint.scheduledAt')" />
          </div>
          <div class="field mb-2">
            <ShopSelect :model-value="edit.shopId || null" :label="t('newsletters.field.shop')" :readonly="locked" :error-messages="fieldErrors('shopId')" @update:model-value="edit.shopId = Number($event)" />
            <InfoHint id="newsletter-shop" :label="t('newsletters.field.shop')" :text="t('newsletters.hint.shop')" />
          </div>
          <div class="field mb-2">
            <v-select v-model="edit.customerGroup" :items="customerGroups" :label="t('newsletters.field.customerGroup')" aria-describedby="newsletter-prices" :error-messages="fieldErrors('customerGroup')" />
            <InfoHint id="newsletter-prices" :label="t('newsletters.field.customerGroup')" :text="t('newsletters.hint.customerGroup')" />
          </div>
          <div class="field mb-2">
            <v-select v-model="edit.templateId" :items="templates" :label="t('newsletters.field.template')" aria-describedby="newsletter-template" :error-messages="fieldErrors('templateId')" />
            <InfoHint id="newsletter-template" :label="t('newsletters.field.template')" :text="t('newsletters.hint.template')" />
          </div>
          <v-switch v-model="edit.plainText" color="primary" :disabled="locked" :label="t('newsletters.field.plainText')" :hint="t('newsletters.hint.plainText')" persistent-hint class="mb-2" :error-messages="fieldErrors('plainText')" />
          <v-switch v-model="edit.published" color="primary" :readonly="!canWrite || released" :disabled="!canWrite || released" :label="t('newsletters.field.published')" :hint="t('newsletters.hint.published')" persistent-hint :error-messages="fieldErrors('published')" />
        </v-card-text>
      </v-card>
    </v-form>
  </template>
  <NewsletterTestMail v-model:open="testMail" :newsletter-id="data?.id ?? null" :values="body" />
</template>

<style scoped>
.field {
  display: flex;
  align-items: flex-start;
  gap: 4px;
}
.field > :first-child {
  flex: 1 1 auto;
  min-width: 0;
}
.short {
  max-width: 360px;
}
</style>
