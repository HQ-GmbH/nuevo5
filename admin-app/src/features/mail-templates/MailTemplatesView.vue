<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// All mail templates in groups, with readable names and an explanation; own templates can be created, copied and deleted
// (docs/backend/mail-templates.md).
import { mdiContentCopy, mdiDeleteOutline, mdiMagnify, mdiPlus } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { MailTemplate, MailTemplateDeleteResult, MailTemplateListItem } from '../../api/types/mail-templates';
import PageHeader from '../../components/PageHeader.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { groupTemplates, LIMITS, visibleSelection } from './mailTemplates';
import { useTemplateNames } from './useTemplateNames';

/** Limit of the API for one request */
const MAX_DELETE = 100;

const { t, te } = useI18n();
const router = useRouter();
const session = useSessionStore();
const ask = useConfirm();
const names = useTemplateNames();

const items = ref<MailTemplateListItem[]>([]);
const loading = ref(true);
const busy = ref(false);
const search = ref('');
const selected = ref<number[]>([]);
const messages = ref<Array<{ type: 'success' | 'warning' | 'error'; text: string }>>([]);

const classicModule = computed(() => findMenuItemByController(session.menu, 'Mail'));
const groups = computed(() => groupTemplates(items.value, search.value ?? '', names));
const chosen = computed(() => visibleSelection(groups.value, selected.value).slice(0, MAX_DELETE));
const canCreate = computed(() => session.can('mail', 'create'));
const canDelete = computed(() => session.can('mail', 'delete'));

/** Runs a request and shows why it failed. */
async function run(action: () => Promise<void>): Promise<void> {
  try {
    await action();
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    messages.value.push({ type: 'error', text: t(problemKey(error.problem)) });
  }
}

async function load(): Promise<void> {
  loading.value = true;
  await run(async () => {
    items.value = (await session.api().get<{ data: MailTemplateListItem[] }>('/mail-templates')).data;
    selected.value = [];
  });
  loading.value = false;
}
onMounted(load);

async function duplicate(item: MailTemplateListItem): Promise<void> {
  messages.value = [];
  busy.value = true;
  await run(async () => {
    const copy = await session.api().post<MailTemplate>(`/mail-templates/${item.id}/duplicate`, {});
    await router.push({ name: 'mail-template', params: { id: String(copy.id) } });
  });
  busy.value = false;
}

async function deleteSelected(): Promise<void> {
  const ids = chosen.value.map((item) => item.id);
  const list = chosen.value.map((item) => names(item).title).join(', ');
  if (!(await ask({ title: t('mailTemplates.deleteConfirm.title', ids.length), text: `${t('mailTemplates.deleteConfirm.names', { names: list })} ${t('mailTemplates.deleteConfirm.text')}`, confirmLabel: t('mailTemplates.delete'), danger: true }))) {
    return;
  }
  messages.value = [];
  busy.value = true;
  await run(async () => {
    const result = await session.api().post<MailTemplateDeleteResult>('/mail-templates/delete', { ids });
    if (result.deleted.length > 0) {
      messages.value.push({ type: 'success', text: t('mailTemplates.deleted', result.deleted.length) });
    }
    if (result.refused.length > 0) {
      messages.value.push({ type: 'warning', text: t('mailTemplates.kept', { names: result.refused.map((item) => item.name).join(', ') }) });
    }
  });
  // Also after an error: some templates may be gone already
  await load();
  busy.value = false;
}

const creating = ref(false);
const draft = ref({ name: '', subject: '' });
const draftErrors = ref<Array<{ field: string; code: string }>>([]);
const draftProblem = ref<string | null>(null);

function openDialog(): void {
  draft.value = { name: '', subject: '' };
  draftErrors.value = [];
  draftProblem.value = null;
  creating.value = true;
}

function draftError(field: string): string[] {
  return draftErrors.value.filter((error) => error.field === field)
    .map(({ code }) => (code === 'taken' || code === 'characters' ? t(`mailTemplates.field.${code}`) : t(te(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid')));
}

async function create(): Promise<void> {
  draftErrors.value = [];
  draftProblem.value = null;
  busy.value = true;
  try {
    const created = await session.api().post<MailTemplate>('/mail-templates', draft.value);
    creating.value = false;
    await router.push({ name: 'mail-template', params: { id: String(created.id) } });
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    draftErrors.value = error.problem.errors ?? [];
    draftProblem.value = draftErrors.value.length > 0 ? null : t(error.problem.code === 'template_error' ? 'mailTemplates.error.title' : problemKey(error.problem));
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <PageHeader
    :title="t('mailTemplates.title')"
    :subtitle="t('mailTemplates.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn v-if="canCreate" color="primary" variant="flat" :prepend-icon="mdiPlus" @click="openDialog">{{ t('mailTemplates.create') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-for="message in messages" :key="message.text" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>

  <v-text-field v-model="search" type="search" :label="t('mailTemplates.search')" :prepend-inner-icon="mdiMagnify" clearable hide-details class="mb-4 search" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('mailTemplates.title')" />
  <p v-else-if="groups.length === 0" role="status">{{ t('mailTemplates.none') }}</p>

  <v-card v-for="{ group, items: rows } in groups" :key="group" tag="section" class="mb-4">
    <v-card-title tag="h2" class="text-h6 text-wrap">
      {{ t(`mailTemplates.group.${group}.title`) }}
      <span class="text-body-2 text-medium-emphasis">({{ t('mailTemplates.count', rows.length) }})</span>
    </v-card-title>
    <v-card-text>
      <p class="mb-2">{{ t(`mailTemplates.group.${group}.text`) }}</p>
      <div v-if="group === 'user' && canDelete" class="mb-2">
        <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :disabled="chosen.length === 0" :loading="busy" @click="deleteSelected">{{ t('mailTemplates.deleteSelected') }}</v-btn>
      </div>
      <v-table density="comfortable">
        <thead>
          <tr>
            <th v-if="group === 'user' && canDelete" scope="col" class="select"><span class="d-sr-only">{{ t('mailTemplates.column.select') }}</span></th>
            <th scope="col" class="name">{{ t('mailTemplates.column.name') }}</th>
            <th scope="col">{{ t('mailTemplates.column.subject') }}</th>
            <th scope="col" class="info">{{ t('mailTemplates.column.info') }}</th>
            <th v-if="canCreate" scope="col"><span class="d-sr-only">{{ t('mailTemplates.duplicate') }}</span></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in rows" :key="item.id">
            <td v-if="group === 'user' && canDelete" class="select">
              <v-checkbox-btn v-model="selected" :value="item.id" :aria-label="t('mailTemplates.selectItem', { name: names(item).title })" />
            </td>
            <td class="py-2">
              <router-link :to="{ name: 'mail-template', params: { id: String(item.id) } }" class="font-weight-medium">{{ names(item).title }}</router-link>
              <p v-if="group === 'system' && names(item).text" class="text-body-2 text-medium-emphasis ma-0">{{ names(item).text }}</p>
            </td>
            <td class="subject">{{ item.subject }}</td>
            <td>
              <v-chip v-if="item.edited && group !== 'user'" size="small" variant="tonal" color="primary" class="me-1 my-1">{{ t('mailTemplates.chip.edited') }}</v-chip>
              <v-chip v-if="!item.isHtml" size="small" variant="tonal" class="me-1 my-1">{{ t('mailTemplates.chip.textOnly') }}</v-chip>
              <v-chip v-if="item.attachments > 0" size="small" variant="tonal" class="my-1">{{ t('mailTemplates.chip.attachments', item.attachments) }}</v-chip>
            </td>
            <td v-if="canCreate" class="text-end">
              <v-btn :icon="mdiContentCopy" variant="text" size="small" :disabled="busy" :title="t('mailTemplates.duplicate')" :aria-label="`${t('mailTemplates.duplicate')}: ${names(item).title}`" @click="duplicate(item)" />
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card-text>
  </v-card>

  <v-dialog v-model="creating" max-width="560">
    <v-card>
      <v-card-title tag="h2">{{ t('mailTemplates.newDialog.title') }}</v-card-title>
      <v-form @submit.prevent="create">
        <v-card-text>
          <p class="mb-4">{{ t('mailTemplates.newDialog.text') }}</p>
          <v-alert v-if="draftProblem" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ draftProblem }}</v-alert>
          <v-text-field v-model="draft.name" autofocus required aria-required="true" :label="t('mailTemplates.newDialog.name')" :hint="t('mailTemplates.newDialog.nameHint')" persistent-hint :maxlength="LIMITS.short" class="mb-3" :error-messages="draftError('name')" />
          <v-text-field v-model="draft.subject" required aria-required="true" :label="t('mailTemplates.newDialog.subject')" :maxlength="LIMITS.short" :error-messages="draftError('subject')" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="creating = false">{{ t('mailTemplates.newDialog.cancel') }}</v-btn>
          <v-btn type="submit" color="primary" variant="flat" :loading="busy">{{ t('mailTemplates.newDialog.submit') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.search {
  max-width: 480px;
}
.select {
  width: 56px;
}
.name {
  width: 45%;
}
.info {
  width: 20%;
}
.subject {
  min-width: 140px;
  overflow-wrap: anywhere;
}
</style>
