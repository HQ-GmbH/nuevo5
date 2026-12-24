<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One webhook: receiver and events, its secret, a test message and its log. The secret is shown once after creating or
// renewing it; the API asks for the password of the user before.
import { mdiDeleteOutline, mdiDotsVertical, mdiKeyVariant, mdiSendOutline } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { IntegrationToken } from '../../api/types/integration-tokens';
import type { CreatedWebhook, RenewedSecret, WebhookDetail, WebhookEventType, WebhookSettings, WebhookTestResult } from '../../api/types/webhooks';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { focusHeading, focusIfLost } from '../../focus';
import { formatDateTime, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import DeliveryList from './DeliveryList.vue';
import SecretDialog from './SecretDialog.vue';
import { eventGroups, tokenChoices, webhookBody, type WebhookEdit, webhookEdit, webhookState } from './webhooks';
import WebhookState from './WebhookState.vue';

const props = defineProps<{ id?: string }>();
const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();

const data = ref<WebhookDetail | null>(null);
const edit = ref<WebhookEdit>(webhookEdit(null));
const settings = ref<WebhookSettings | null>(null);
const types = ref<WebhookEventType[]>([]);
/** null: the role may not see the access tokens */
const tokens = ref<IntegrationToken[] | null>(null);
const loading = ref(false);
const loadError = ref<string | null>(null);
/** The page moves on by itself: no question about unsaved input */
const leaving = ref(false);

const isNew = computed(() => props.id === undefined);
const canUpdate = computed(() => session.can('webhooks', 'update'));
const readonly = computed(() => !session.can('webhooks', isNew.value ? 'create' : 'update'));
const body = computed(() => webhookBody(edit.value));
const dirty = computed(() => JSON.stringify(body.value) !== JSON.stringify(webhookBody(webhookEdit(data.value))));
const newAddress = computed(() => data.value !== null && body.value.url !== data.value.url);

const secret = ref<{ value: string; createdId: number | null } | null>(null);
useUnsavedChanges(() => !leaving.value && (secret.value !== null || dirty.value), (question) => ask(
  secret.value === null ? question : { ...question, title: t('webhooks.secret.leaveTitle'), text: t('webhooks.secret.leaveText'), confirmLabel: t('webhooks.secret.leave') },
));

function apply(webhook: WebhookDetail | null): void {
  data.value = webhook;
  edit.value = webhookEdit(webhook);
}

async function loadTokens(): Promise<IntegrationToken[] | null> {
  if (!session.can('usermanager', 'read')) {
    return null;
  }
  try {
    return (await session.api().get<{ items: IntegrationToken[] }>('/integration-tokens')).items;
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    // the choice is optional, the page works without it
    return null;
  }
}

async function load(): Promise<void> {
  const { id } = props;
  // the page of a new webhook takes the place of the form, whose button had the focus
  const created = leaving.value;
  leaving.value = false;
  loadError.value = null;
  test.value = null;
  actionError.value = null;
  secret.value = null;
  clear();
  apply(null);
  loading.value = true;
  try {
    const [webhook, state, events, choices] = await Promise.all([
      id === undefined ? null : session.api().get<WebhookDetail>(`/webhooks/${id}`),
      session.api().get<WebhookSettings>('/webhooks/settings'),
      session.api().get<{ data: WebhookEventType[] }>('/webhooks/event-types'),
      loadTokens(),
    ]);
    if (id !== props.id) {
      return;
    }
    settings.value = state;
    types.value = events.data;
    tokens.value = choices;
    apply(webhook);
    if (created) {
      void focusHeading();
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (id === props.id) {
      loadError.value = t(problemKey(error.problem));
    }
  } finally {
    if (id === props.id) {
      loading.value = false;
    }
  }
}

/** Creating answers with the id and the secret only; the record is loaded on its own page. */
type Answer = WebhookDetail | (CreatedWebhook & { changed: null });

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<WebhookEdit, Answer>({
  get method() {
    return isNew.value ? 'post' as const : 'put' as const;
  },
  path: () => (isNew.value ? '/webhooks' : `/webhooks/${props.id}`),
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    if ('secret' in answer) {
      secret.value = { value: answer.secret, createdId: answer.id };
    } else {
      apply(answer);
      // it was about the address saved before
      test.value = null;
    }
  },
  problemKey: (problem) => (problem.code === 'limit' ? 'webhooks.limit' : null),
});

function urlErrors(): string[] {
  const own = errors.value.filter(({ field, code }) => field === 'url' && te(`webhooks.urlError.${code}`)).map(({ code }) => t(`webhooks.urlError.${code}`));

  return own.length > 0 ? own : fieldErrors('url');
}

async function switchOn(): Promise<void> {
  edit.value.active = true;
  await save(body.value);
}

function closeSecret(): void {
  const created = secret.value?.createdId ?? null;
  secret.value = null;
  if (created !== null) {
    leaving.value = true;
    void router.replace({ name: 'webhook', params: { id: String(created) } });
  }
}

const renewing = ref(false);
const actionError = ref<string | null>(null);
async function renew(): Promise<void> {
  const webhook = data.value;
  if (webhook === null || renewing.value || !(await ask({
    title: t('webhooks.secret.renewTitle'),
    text: t('webhooks.secret.renewText'),
    warning: webhook.previousSecretUntil !== null ? t('webhooks.secret.renewAgain') : undefined,
    confirmLabel: t('webhooks.secret.renew'),
  }))) {
    return;
  }
  renewing.value = true;
  actionError.value = null;
  try {
    const answer = await session.api().post<RenewedSecret>(`/webhooks/${webhook.id}/secret`);
    webhook.previousSecretUntil = answer.previousSecretUntil;
    secret.value = { value: answer.secret, createdId: null };
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    actionError.value = t(problemKey(error.problem));
  } finally {
    renewing.value = false;
  }
}

const log = ref<{ reload: () => Promise<void> } | null>(null);
const testing = ref(false);
const test = ref<{ type: 'success' | 'error'; text: string } | null>(null);
async function sendTest(): Promise<void> {
  if (data.value === null || testing.value) {
    return;
  }
  testing.value = true;
  test.value = null;
  try {
    const { delivered, status, durationMs, error } = await session.api().post<WebhookTestResult>(`/webhooks/${data.value.id}/test`);
    test.value = delivered
      ? { type: 'success', text: t('webhooks.test.delivered', { status: status ?? '–', ms: formatNumber(durationMs, 0, locale.value) }) }
      : { type: 'error', text: `${t('webhooks.test.failed')} ${t(te(`webhooks.error.${error}`) ? `webhooks.error.${error}` : 'webhooks.error.unknown', { status: status ?? '–' })}` };
    void log.value?.reload();
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    test.value = { type: 'error', text: t(error.problem.code !== 'off' ? problemKey(error.problem) : settings.value?.allowed === false ? 'webhooks.switch.blocked' : 'webhooks.test.off') };
  } finally {
    testing.value = false;
  }
}

const { remove, busy, error: deleteError } = useDelete({
  type: 'webhook',
  path: (id) => `/webhooks/${id}`,
  text: () => t('webhooks.deleteText'),
  done: () => {
    leaving.value = true;
    void router.push({ name: 'webhooks' });
  },
});
const more = ref<{ $el: HTMLElement } | null>(null);
async function removeWebhook({ id, name }: WebhookDetail): Promise<void> {
  if (!(await remove(id, name))) {
    // the entry of the menu that had the focus is gone
    void focusIfLost(() => more.value?.$el);
  }
}

const groups = computed(() => eventGroups(types.value));
const tokenItems = computed(() => {
  const chosen = edit.value.ignoreTokenId;
  const items = tokenChoices(tokens.value ?? [], chosen).map(({ id, name, prefix }) => ({ value: id, title: `${name} (${prefix}…)` }));

  return chosen === null || items.some(({ value }) => value === chosen) ? items : [...items, { value: chosen, title: t('webhooks.field.tokenNumber', { id: chosen }) }];
});
const state = computed(() => (data.value === null ? null : webhookState(data.value)));
const eventsError = computed(() => fieldErrors('events').length > 0);

watch(() => props.id, () => void load(), { immediate: true });
</script>

<template>
  <PageHeader :title="isNew ? t('webhooks.create') : data?.name ?? t('webhooks.one')">
    <template v-if="data" #status><WebhookState :webhook="data" /></template>
    <template #actions>
      <v-btn variant="text" :to="{ name: 'webhooks' }">{{ t('webhooks.back') }}</v-btn>
      <v-menu v-if="data && session.can('webhooks', 'delete')">
        <template #activator="{ props: activator }">
          <v-btn v-bind="activator" ref="more" variant="text" :append-icon="mdiDotsVertical" :loading="busy">{{ t('webhooks.more') }}</v-btn>
        </template>
        <v-list>
          <v-list-item :prepend-icon="mdiDeleteOutline" base-color="error" :title="t('webhooks.delete')" @click="removeWebhook(data)" />
        </v-list>
      </v-menu>
      <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading || loadError !== null" @click="save(body)">{{ t(isNew ? 'webhooks.createButton' : 'webhooks.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">
    {{ loadError }}
    <v-btn size="small" variant="text" @click="load">{{ t('webhooks.retry') }}</v-btn>
  </v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="save(body, true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('webhooks.loading')" />

  <template v-if="!loading && !loadError">
    <v-alert v-if="settings && !settings.enabled" type="info" variant="tonal" class="mb-4">
      {{ t(settings.allowed ? 'webhooks.shopOff' : 'webhooks.switch.blocked') }}
      <router-link v-if="settings.allowed" :to="{ name: 'webhooks' }">{{ t('webhooks.toSwitch') }}</router-link>
    </v-alert>
    <v-alert v-if="data && state === 'disabled'" type="error" variant="tonal" class="mb-4" :title="t('webhooks.disabled.title')">
      <p>{{ t(`webhooks.disabled.${data.disabledReason === 'gone' ? 'gone' : 'failing'}`) }}</p>
      <p>{{ t('webhooks.disabled.next') }}</p>
      <v-btn v-if="canUpdate" size="small" variant="flat" color="primary" :loading="saving" @click="switchOn">{{ t(dirty ? 'webhooks.disabled.switchOnAndSave' : 'webhooks.disabled.switchOn') }}</v-btn>
    </v-alert>
    <v-alert v-else-if="data && (state === 'paused' || state === 'failing')" type="warning" variant="tonal" class="mb-4">
      {{ t(state === 'paused' ? 'webhooks.pausedText' : 'webhooks.failingText', { since: formatDateTime(data.failingSince, locale), until: formatDateTime(data.pausedUntil, locale) }) }}
    </v-alert>

    <v-form :readonly="readonly" @submit.prevent>
      <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t(isNew ? 'webhooks.mayNotCreate' : 'webhooks.readOnly') }}</v-alert>
      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('webhooks.group.receiver') }}</v-card-title>
        <v-card-text>
          <v-text-field v-model="edit.name" required aria-required="true" maxlength="100" autocomplete="off" class="mb-3" :label="`${t('webhooks.field.name')} *`" :hint="t('webhooks.field.nameHint')" persistent-hint :error-messages="fieldErrors('name')" />
          <v-text-field v-model="edit.url" type="url" required aria-required="true" maxlength="500" autocomplete="off" spellcheck="false" placeholder="https://" class="mb-3" :label="`${t('webhooks.field.url')} *`" :hint="t(newAddress ? 'webhooks.field.urlChanged' : 'webhooks.field.urlHint')" persistent-hint :error-messages="urlErrors()" />
          <v-switch v-model="edit.active" color="primary" :label="t('webhooks.field.active')" :hint="t(edit.active ? 'webhooks.field.activeHint' : 'webhooks.field.inactiveHint')" persistent-hint :error-messages="fieldErrors('active')" />
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('webhooks.group.events') }} *</v-card-title>
        <v-card-text>
          <p class="explanation">{{ t('webhooks.field.eventsHint') }}</p>
          <p v-if="eventsError" id="webhook-events-error" role="alert" class="text-error">{{ t('webhooks.field.eventsRequired') }}</p>
          <div class="events">
            <fieldset v-for="group in groups" :key="group.entity" :aria-describedby="eventsError ? 'webhook-events-error' : undefined">
              <legend>{{ te(`webhooks.entity.${group.entity}`) ? t(`webhooks.entity.${group.entity}`) : group.entity }}</legend>
              <v-checkbox v-for="type in group.types" :key="type.type" v-model="edit.events" :value="type.type" :label="type.label" density="compact" hide-details />
            </fieldset>
          </div>
          <p class="explanation mt-4 mb-0">{{ t('webhooks.field.eventsPrivacy') }}</p>
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('webhooks.group.loop') }}</v-card-title>
        <v-card-text>
          <p class="explanation">{{ t('webhooks.field.tokenText') }}</p>
          <v-select v-model="edit.ignoreTokenId" :items="tokenItems" :clearable="!readonly && tokens !== null" class="token" :readonly="readonly || tokens === null" :label="t('webhooks.field.token')" :placeholder="t('webhooks.field.tokenNone')" persistent-placeholder :hint="t(tokens === null ? 'webhooks.field.tokenForbidden' : 'webhooks.field.tokenHint')" persistent-hint :error-messages="fieldErrors('ignoreTokenId')" />
        </v-card-text>
      </v-card>
    </v-form>

    <template v-if="data">
      <v-card v-if="canUpdate" tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('webhooks.test.title') }}</v-card-title>
        <v-card-text>
          <p class="explanation">{{ t('webhooks.test.text') }}</p>
          <p v-if="dirty" class="explanation">{{ t('webhooks.test.saved') }}</p>
          <v-btn variant="tonal" :prepend-icon="mdiSendOutline" :loading="testing" @click="sendTest">{{ t('webhooks.test.send') }}</v-btn>
          <v-alert v-if="test" :type="test.type" variant="tonal" density="compact" class="mt-3" :role="test.type === 'success' ? 'status' : 'alert'">{{ test.text }}</v-alert>
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('webhooks.secret.label') }}</v-card-title>
        <v-card-text>
          <p class="explanation">{{ t('webhooks.secret.text') }}</p>
          <p v-if="data.previousSecretUntil" class="explanation">{{ t('webhooks.secret.previous', { date: formatDateTime(data.previousSecretUntil, locale) }) }}</p>
          <v-btn v-if="canUpdate" variant="tonal" :prepend-icon="mdiKeyVariant" :loading="renewing" @click="renew">{{ t('webhooks.secret.renew') }}</v-btn>
          <v-alert v-if="actionError" type="error" variant="tonal" density="compact" class="mt-3" role="alert">{{ actionError }}</v-alert>
        </v-card-text>
      </v-card>

      <h2 class="mb-2">{{ t('webhooks.tab.log') }}</h2>
      <DeliveryList :key="data.id" ref="log" :types="types" :webhook-id="data.id" />
    </template>
  </template>

  <SecretDialog :secret="secret?.value ?? null" :renewed="secret?.createdId === null" @close="closeSecret" />
</template>

<style scoped>
.explanation {
  max-width: 80ch;
}
.token {
  max-width: 480px;
}
.events {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 16px;
}
.events fieldset {
  min-width: 0;
  padding: 0;
  border: 0;
}
.events legend {
  font-weight: 600;
}
</style>
