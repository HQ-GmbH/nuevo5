<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Repair of the categories. Shows first what would be deleted; only then it can be started, for exactly this number.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CategoryCheck, MaintenanceEntry, MaintenanceRun } from '../../api/types/maintenance-runs';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import RunCard from './RunCard.vue';

defineProps<{ entry: MaintenanceEntry }>();
const emit = defineEmits<{ changed: [run: MaintenanceRun | null] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const check = ref<CategoryCheck | null>(null);
const checking = ref(false);
const failed = ref(false);

const number = (value: number): string => formatNumber(value, 0, locale.value);
const clean = computed(() => check.value !== null && check.value.orphans.total === 0 && check.value.index.missing === 0 && check.value.index.superfluous === 0 && check.value.index.paths === 0 && check.value.withoutParent.total === 0);
const question = computed(() => {
  const count = check.value?.orphans.total ?? 0;
  return count > 0
    ? { text: t('maintenance.categories.confirmDelete', { count: number(count) }), confirmLabel: t('maintenance.categories.deleteAndRepair'), danger: true }
    : { text: t('maintenance.kind.categories.confirm') };
});

async function load(): Promise<void> {
  checking.value = true;
  failed.value = false;
  try {
    check.value = await session.api().get<CategoryCheck>('/maintenance-runs/category-check');
  } catch {
    failed.value = true;
  } finally {
    checking.value = false;
  }
}

function changed(run: MaintenanceRun | null): void {
  if (run !== null) {
    // The result belongs to the state before the run
    check.value = null;
  }
  emit('changed', run);
}

function refused(code: string | undefined): void {
  if (code === 'changed') {
    void load();
  }
}
</script>

<template>
  <RunCard kind="categories" :entry="entry" :options="{ orphans: check?.orphans.total }" :disabled="check === null || checking" :question="question" @changed="changed" @refused="refused">
    <p class="mb-2">{{ t('maintenance.categories.checkFirst') }}</p>
    <v-btn variant="tonal" class="mb-3" :loading="checking" @click="load">{{ t(check === null ? 'maintenance.categories.check' : 'maintenance.categories.checkAgain') }}</v-btn>
    <v-alert v-if="failed" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">{{ t('maintenance.loadFailed') }}</v-alert>

    <div v-if="check" class="findings mb-4" role="status">
      <p v-if="clean">{{ t('maintenance.categories.clean', { assignments: number(check.assignments), categories: number(check.categories) }) }}</p>
      <h4 class="text-subtitle-1 mt-3">{{ t('maintenance.categories.deleteTitle') }}</h4>
      <p v-if="check.orphans.total === 0">{{ t('maintenance.categories.deleteNone') }}</p>
      <template v-else>
        <p>{{ t('maintenance.categories.deleteText', { count: number(check.orphans.total), article: number(check.orphans.articleMissing), category: number(check.orphans.categoryMissing) }) }}</p>
        <v-table density="compact" class="mt-2">
          <caption class="text-start text-body-2">{{ t('maintenance.categories.examples', { shown: number(check.orphans.examples.length), count: number(check.orphans.total) }) }}</caption>
          <thead>
            <tr>
              <th scope="col">{{ t('maintenance.categories.article') }}</th>
              <th scope="col">{{ t('maintenance.categories.category') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="example in check.orphans.examples" :key="`${example.articleId}-${example.categoryId}`">
              <td>{{ example.article ?? t('maintenance.categories.missing', { id: example.articleId }) }}</td>
              <td>{{ example.category ?? t('maintenance.categories.missing', { id: example.categoryId }) }}</td>
            </tr>
          </tbody>
        </v-table>
      </template>
      <h4 class="text-subtitle-1 mt-3">{{ t('maintenance.categories.indexTitle') }}</h4>
      <p>{{ t('maintenance.categories.indexText', { missing: number(check.index.missing), superfluous: number(check.index.superfluous), paths: number(check.index.paths) }) }}</p>
      <v-alert v-if="check.withoutParent.total > 0" type="warning" variant="tonal" density="compact" class="mt-3">
        {{ t('maintenance.categories.withoutParent', { count: number(check.withoutParent.total), names: check.withoutParent.examples.map((category) => `${category.name} (${category.id})`).join(', ') }) }}
      </v-alert>
    </div>
  </RunCard>
</template>
