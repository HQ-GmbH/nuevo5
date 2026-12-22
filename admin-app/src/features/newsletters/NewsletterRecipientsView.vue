<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Recipients of newsletters with the proof of their consent; adding, moving and removing (docs/backend/newsletters.md).
import { mdiDeleteOutline, mdiFolderMoveOutline, mdiPlus } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { NewsletterGroup, NewsletterRecipient } from '../../api/types/newsletters';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { chunks } from '../manufacturers/manufacturers';

const { t, te, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const groups = ref<NewsletterGroup[]>([]);
const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const busy = ref(false);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);
const canWrite = computed(() => session.can('newslettermanager', 'write'));
const canDelete = computed(() => session.can('newslettermanager', 'delete'));

const columns = computed(() => [
  { key: 'email', title: t('newsletters.recipients.email') },
  { key: 'name', title: t('newsletters.recipients.name') },
  { key: 'groupId', title: t('newsletters.recipients.group'), exportColumns: [{ key: 'group', title: t('newsletters.recipients.group') }, { key: 'isCustomer', title: t('newsletters.recipients.isCustomer') }] },
  { key: 'confirmed', title: t('newsletters.recipients.confirmed'), exportColumns: [{ key: 'confirmed', title: t('newsletters.recipients.confirmed') }, { key: 'confirmedAt', title: t('newsletters.recipients.confirmedAt') }] },
  { key: 'addedAt', title: t('newsletters.recipients.addedAt'), format: 'datetime' as const },
  { key: 'lastNewsletterId', title: t('newsletters.recipients.lastNewsletter'), exportColumns: [{ key: 'lastNewsletter', title: t('newsletters.recipients.lastNewsletter') }] },
]);
const groupItems = computed(() => groups.value.map((group) => ({ value: group.id, title: group.name })));
const filters = computed(() => [
  { key: 'groupId', title: t('newsletters.recipients.group'), type: 'select' as const, options: groups.value.map((group) => ({ value: group.id, label: group.name })) },
  { key: 'confirmed', title: t('newsletters.recipients.confirmed') },
  { key: 'isCustomer', title: t('newsletters.recipients.isCustomer') },
]);

function row(item: Record<string, unknown>): NewsletterRecipient {
  return item as unknown as NewsletterRecipient;
}

/** Runs an action of the page and shows its problem. */
async function run(action: () => Promise<void>): Promise<void> {
  busy.value = true;
  message.value = null;
  try {
    await action();
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  } finally {
    busy.value = false;
  }
}
onMounted(() => run(async () => {
  groups.value = (await session.api().get<{ data: NewsletterGroup[] }>('/newsletters/groups')).data;
}));

async function removeSelected(): Promise<void> {
  const ids = selected.value.map(Number);
  if (!(await ask({ title: t('newsletters.recipients.removeTitle', ids.length), text: t('newsletters.recipients.removeText'), confirmLabel: t('newsletters.recipients.remove'), danger: true }))) {
    return;
  }
  await run(async () => {
    let removed = 0;
    try {
      for (const part of chunks(ids)) {
        removed += (await session.api().post<{ deleted: number[] }>('/newsletters/recipients/delete', { ids: part })).deleted.length;
      }
    } finally {
      selected.value = [];
      await list.value?.reload();
    }
    message.value = { type: 'success', text: t('newsletters.recipients.removed', removed) };
  });
}

// Dialog for a new recipient and for the group to move to

const dialog = ref<'add' | 'move' | null>(null);
const email = ref('');
const groupId = ref<number | null>(null);
const errors = ref<Record<string, string>>({});

function open(kind: 'add' | 'move'): void {
  email.value = '';
  errors.value = {};
  groupId.value = groups.value.length === 1 ? groups.value[0]!.id : null;
  dialog.value = kind;
}

async function submit(): Promise<void> {
  errors.value = {};
  busy.value = true;
  message.value = null;
  try {
    if (dialog.value === 'add') {
      await session.api().post('/newsletters/recipients', { email: (email.value ?? '').trim(), groupId: groupId.value });
      message.value = { type: 'success', text: t('newsletters.recipients.added') };
    } else {
      let moved = 0;
      let skipped = 0;
      for (const part of chunks(selected.value.map(Number))) {
        const answer = await session.api().post<{ moved: number[]; skipped: number[] }>('/newsletters/recipients/move', { ids: part, groupId: groupId.value });
        moved += answer.moved.length;
        skipped += answer.skipped.length;
      }
      selected.value = [];
      message.value = { type: skipped > 0 ? 'warning' : 'success', text: [t('newsletters.recipients.moved', moved), ...(skipped > 0 ? [t('newsletters.recipients.skipped', skipped)] : [])].join(' ') };
    }
    dialog.value = null;
    await list.value?.reload();
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (error.problem.status === 422 && error.problem.errors) {
      errors.value = Object.fromEntries(error.problem.errors.map(({ field, code }) => [field, field === 'email' && code === 'invalid' ? t('newsletters.invalidMail') : t(te(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid')]));
    } else {
      errors.value = { general: t(problemKey(error.problem)) };
    }
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <PageHeader :title="t('newsletters.recipients.title')" :subtitle="t('newsletters.recipients.intro')">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'newsletters' }">{{ t('newsletters.backToList') }}</v-btn>
      <v-btn v-if="canWrite" color="primary" variant="flat" :prepend-icon="mdiPlus" :disabled="groups.length === 0" @click="open('add')">{{ t('newsletters.recipients.add') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>
  <p class="text-body-2 mb-3">{{ t('newsletters.recipients.confirmedHint') }}</p>

  <!-- no url-state: addresses of people do not belong into the history -->
  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/newsletters/recipients"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('newsletters.recipients.search')"
    :empty-text="t('newsletters.recipients.empty')"
    column-chooser
    exportable
    :selectable="canWrite || canDelete"
  >
    <template #bulk>
      <v-btn v-if="canWrite" variant="tonal" size="small" :prepend-icon="mdiFolderMoveOutline" @click="open('move')">{{ t('newsletters.recipients.move') }}</v-btn>
      <v-btn v-if="canDelete" variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="removeSelected">{{ t('newsletters.recipients.remove') }}</v-btn>
    </template>
    <template #item.name="{ item }">
      <router-link v-if="row(item).customerId !== null" :to="{ name: 'customer', params: { id: String(row(item).customerId) } }">{{ row(item).name || t('newsletters.recipients.customer') }}</router-link>
      <template v-else>{{ row(item).name }}</template>
    </template>
    <template #item.groupId="{ item }">{{ row(item).isCustomer ? t('newsletters.recipients.customers') : row(item).group }}</template>
    <template #item.confirmed="{ item }">
      <v-chip size="small" variant="tonal" :color="row(item).confirmed ? 'success' : 'warning'">{{ row(item).confirmed ? t('newsletters.recipients.confirmedOn', { time: formatDateTime(row(item).confirmedAt, locale) }) : t('newsletters.recipients.notConfirmed') }}</v-chip>
    </template>
    <template #item.lastNewsletterId="{ item }">{{ row(item).lastNewsletter }}</template>
  </ResourceList>

  <v-dialog :model-value="dialog !== null" max-width="520" @update:model-value="dialog = null">
    <v-card>
      <v-card-title tag="h2">{{ dialog === 'move' ? t('newsletters.recipients.move') : t('newsletters.recipients.add') }}</v-card-title>
      <v-form @submit.prevent="submit">
        <v-card-text>
          <v-alert v-if="errors.general" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ errors.general }}</v-alert>
          <template v-if="dialog !== 'move'">
            <v-alert type="info" variant="tonal" density="compact" class="mb-4">{{ t('newsletters.recipients.consent') }}</v-alert>
            <v-text-field v-model="email" type="email" autofocus required aria-required="true" autocomplete="off" maxlength="90" :label="t('newsletters.recipients.email')" class="mb-2" :error-messages="errors.email" />
          </template>
          <v-select v-model="groupId" required aria-required="true" :items="groupItems" :label="t('newsletters.recipients.group')" :error-messages="errors.groupId" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="dialog = null">{{ t('newsletters.close') }}</v-btn>
          <v-btn type="submit" color="primary" variant="flat" :loading="busy" :disabled="groupId === null">{{ dialog === 'move' ? t('newsletters.recipients.move') : t('newsletters.recipients.add') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
