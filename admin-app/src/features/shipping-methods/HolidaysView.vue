<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Holidays with their next date and the shipping methods that pause on them (docs/backend/shipping-methods.md).
import { mdiDeleteOutline, mdiPencilOutline, mdiPlus } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { Holiday, HolidayRule } from '../../api/types/shipping-methods';
import PageHeader from '../../components/PageHeader.vue';
import { useDelete } from '../../composables/useDelete';
import { problemKey } from '../../composables/useSave';
import { formatDate } from '../../format';
import { useSessionStore } from '../../stores/session';
import HolidayDialog from './HolidayDialog.vue';

const { t, locale } = useI18n();
const session = useSessionStore();

const holidays = ref<Holiday[] | null>(null);
const error = ref<string | null>(null);
const done = ref<string | null>(null);
const open = ref(false);
/** null: a new one */
const editing = ref<Holiday | null>(null);

const canUpdate = computed(() => session.can('shipping', 'update'));
const canDelete = computed(() => session.can('shipping', 'delete'));

function ruleText(rule: HolidayRule): string {
  if (rule.type === 'other') {
    return t('holiday.rule.other');
  }
  if (rule.type === 'fixed') {
    return t('holiday.rule.fixed', { date: new Intl.DateTimeFormat(locale.value, { day: 'numeric', month: 'long' }).format(new Date(2024, rule.month - 1, rule.day)) });
  }
  if (rule.offset === 0) {
    return t('holiday.rule.easter');
  }

  return t(rule.offset > 0 ? 'holiday.rule.afterEaster' : 'holiday.rule.beforeEaster', Math.abs(rule.offset));
}

/** Only one of two holidays on a day would not pause a shipping method */
function sameDay(holiday: Holiday): string[] {
  return (holidays.value ?? []).filter((other) => other.id !== holiday.id && other.date === holiday.date).map(({ name }) => name);
}

async function load(): Promise<void> {
  error.value = null;
  try {
    holidays.value = (await session.api().get<{ data: Holiday[] }>('/holidays')).data;
  } catch (reason) {
    if (!(reason instanceof ApiError)) {
      throw reason;
    }
    error.value = t(problemKey(reason.problem));
  }
}
onMounted(load);

function edit(holiday: Holiday | null): void {
  done.value = null;
  editing.value = holiday;
  open.value = true;
}
async function saved(): Promise<void> {
  done.value = t('save.saved');
  await load();
}

const { remove, busy, error: deleteError } = useDelete({
  type: 'holiday',
  path: (id) => `/holidays/${id}`,
  text: () => t('holiday.deleteText'),
  done: () => {
    done.value = t('holiday.deleted');
    void load();
  },
});
</script>

<template>
  <PageHeader :title="t('holiday.title')" :subtitle="t('holiday.intro')">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'shipping-methods' }">{{ t('holiday.toShipping') }}</v-btn>
      <v-btn v-if="session.can('shipping', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" @click="edit(null)">{{ t('holiday.create') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="done" type="success" variant="tonal" density="compact" class="mb-2" role="status">{{ done }}</v-alert>
  <v-alert v-if="error || deleteError" type="error" variant="tonal" density="compact" class="mb-2" role="alert">{{ error ?? deleteError }}</v-alert>
  <HolidayDialog v-model="open" :holiday="editing" @saved="saved" />

  <v-progress-linear v-if="holidays === null && !error" indeterminate :aria-label="t('holiday.title')" />
  <p v-else-if="holidays?.length === 0">{{ t('holiday.empty') }}</p>
  <v-card v-else-if="holidays">
    <v-table>
      <thead>
        <tr>
          <th scope="col">{{ t('holiday.column.name') }}</th>
          <th scope="col">{{ t('holiday.column.date') }}</th>
          <th scope="col">{{ t('holiday.column.rule') }}</th>
          <th scope="col" class="text-end">{{ t('holiday.column.shippingMethodCount') }}</th>
          <th v-if="canUpdate || canDelete" scope="col" class="text-end">{{ t('holiday.column.actions') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="holiday in holidays" :key="holiday.id">
          <td>{{ holiday.name }}</td>
          <td>
            {{ formatDate(holiday.date, locale) }}
            <div v-if="sameDay(holiday).length > 0" class="text-body-2">{{ t('holiday.sameDay', { names: sameDay(holiday).join(', ') }) }}</div>
          </td>
          <td>{{ ruleText(holiday.rule) }}</td>
          <td class="text-end">{{ holiday.shippingMethodCount }}</td>
          <td v-if="canUpdate || canDelete" class="text-end text-no-wrap">
            <v-btn v-if="canUpdate" :icon="mdiPencilOutline" variant="text" density="comfortable" :aria-label="t('holiday.editLabel', { name: holiday.name })" @click="edit(holiday)" />
            <v-btn v-if="canDelete" :icon="mdiDeleteOutline" variant="text" density="comfortable" :disabled="busy" :aria-label="t('holiday.deleteLabel', { name: holiday.name })" @click="remove(holiday.id, holiday.name)" />
          </td>
        </tr>
      </tbody>
    </v-table>
  </v-card>
</template>
