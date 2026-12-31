<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// "Zu erledigen": tasks with their number and the way to them. Tasks without anything to do are left out.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import type { DashboardTask } from '../../../api/types/dashboard';
import { formatNumber } from '../../../format';
import { useSessionStore } from '../../../stores/session';
import { daysAgo, taskTarget } from '../dashboard';

const props = defineProps<{ data: { tasks: DashboardTask[] } }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();
const router = useRouter();

function title(task: DashboardTask): string {
  return task.label ?? (te(`dashboard.task.${task.name}.title`) ? t(`dashboard.task.${task.name}.title`) : task.name);
}

function hint(task: DashboardTask): string {
  if ((task.name === 'withdrawals' || task.name === 'unassigned-withdrawals') && task.plugin === null && task.details.oldest) {
    const days = daysAgo(task.details.oldest);
    return days <= 0 ? t('dashboard.task.withdrawals.today') : t('dashboard.task.withdrawals.days', { n: days }, days);
  }
  if (task.name === 'merchant-requests' && task.plugin === null && task.details.name) {
    return t('dashboard.task.merchant-requests.one', { name: task.details.name });
  }
  if (task.name === 'software-update' && task.plugin === null && task.details.version) {
    return t(task.details.security ? 'dashboard.task.software-update.security' : 'dashboard.task.software-update.version', { version: task.details.version });
  }

  return task.hint ?? (te(`dashboard.task.${task.name}.hint`) ? t(`dashboard.task.${task.name}.hint`) : '');
}

const rows = computed(() => props.data.tasks.filter((task) => task.failed || task.count > 0).map((task) => ({
  name: task.name,
  plugin: task.plugin,
  failed: task.failed,
  count: formatNumber(task.count, 0, locale.value),
  title: title(task),
  hint: task.failed ? t('dashboard.task.failed') : hint(task),
  action: task.action ?? (te(`dashboard.task.${task.name}.action`) ? t(`dashboard.task.${task.name}.action`) : t('dashboard.open')),
  to: taskTarget(task, session.menu, session.can, (name) => router.hasRoute(name)),
})));
</script>

<template>
  <p v-if="rows.length === 0" class="my-0">{{ t('dashboard.task.none') }}</p>
  <ul v-else class="tasks my-0">
    <!-- the first task stands out as the next one -->
    <li v-for="(row, index) in rows" :key="row.name" class="task" :class="{ 'task--next': index === 0 }">
      <span class="task__count">{{ row.failed ? '–' : row.count }}</span>
      <div class="task__text">
        <!-- On phones the whole row leads to the task (::after covers it), the button is left out -->
        <component :is="row.to ? 'router-link' : 'span'" :to="row.to ?? undefined" class="task__title">{{ row.title }}</component>
        <v-chip v-if="row.plugin" size="x-small" label class="ms-2" :title="row.plugin">{{ t('dashboard.plugin') }}</v-chip>
        <p class="text-body-2 text-medium-emphasis my-0">{{ row.hint }}</p>
      </div>
      <v-btn v-if="row.to" :to="row.to" :variant="index === 0 ? 'flat' : 'text'" color="primary" size="small" class="task__action">{{ row.action }}</v-btn>
    </li>
  </ul>
</template>

<style scoped>
.tasks {
  list-style: none;
  padding: 0;
}
.task {
  position: relative;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 8px 0;
}
.task + .task {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.task--next {
  margin: 0 -12px;
  padding: 12px;
  border-radius: 8px;
  background: rgb(var(--v-theme-selection));
  color: rgb(var(--v-theme-on-selection));
}
.task__count {
  min-width: 3rem;
  font-family: var(--v-font-heading, inherit);
  font-size: 1.75rem;
  font-weight: 700;
  line-height: 2.125rem;
  font-variant-numeric: tabular-nums;
}
.task__text {
  flex: 1 1 auto;
  min-width: 0;
  overflow-wrap: anywhere;
}
.task__title {
  color: inherit;
  font-weight: 500;
  text-decoration: none;
}
a.task__title:hover,
a.task__title:focus-visible {
  text-decoration: underline;
}
@media (max-width: 599.98px) {
  .task {
    min-height: 48px;
  }
  .task__count {
    min-width: 2.25rem;
    font-size: 1.375rem;
    line-height: 1.75rem;
  }
  .task__action {
    display: none;
  }
  a.task__title::after {
    content: '';
    position: absolute;
    inset: 0;
  }
}
</style>
