<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Mass editing (C3c12): changes for the chosen rows or all hits, preview, run with progress and pause, restoring.
// Every row is saved by the server through the core (prices as on the article page). Since 2026-12-20 the server
// works on the run in the background (cron job or worker); the dialog only shows the progress and may be closed.
import { mdiDelete, mdiPlus } from '@mdi/js';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../../api/client';
import type { ArticleFilterOptions, CategoryOption } from '../../../api/types/articles';
import { categoryLabel } from '../articles';
import {
  formatValue,
  newDraft,
  NO_VALUE,
  operationsToApi,
  runProgress,
  type MassEditChange,
  type MassEditField,
  type MassEditFieldsResponse,
  type MassEditPreview,
  type MassEditRun,
  type MassEditSource,
  type OperationDraft,
} from '../articleMassEdit';
import { useSessionStore } from '../../../stores/session';
import { watchRun } from '../../../backgroundRuns';
import BackgroundRunsHint from '../../../components/BackgroundRunsHint.vue';

const props = defineProps<{
  /** Rows to change; null while the dialog is closed */
  source: MassEditSource | null;
  /** E.g. "3 chosen rows" or "all 120 hits" */
  sourceLabel: string;
  options: ArticleFilterOptions;
  /** A run to continue or restore (from the list of runs) instead of a new one */
  resume?: MassEditRun | null;
}>();
const open = defineModel<boolean>({ default: false });
const emit = defineEmits<{ changed: [] }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();

const definition = ref<MassEditFieldsResponse | null>(null);
const drafts = ref<OperationDraft[]>([]);
const preview = ref<MassEditPreview | null>(null);
const run = ref<MassEditRun | null>(null);
/** The run is watched while the server works on it in the background */
const working = ref<'step' | 'restore' | null>(null);
/** Stop watching (dialog closed); the run goes on on the server */
const watchStopped = ref(false);
const busy = ref(false);
const error = ref<string | null>(null);

const fields = computed(() => definition.value?.fields ?? []);
const operations = computed(() => operationsToApi(drafts.value, fields.value));
const progress = computed(() => (run.value === null ? 0 : runProgress(run.value)));
const firstGroup = computed(() => definition.value?.customerGroups[0]?.key ?? null);

watch(open, async (value) => {
  if (!value) {
    watchStopped.value = true;
    return;
  }
  error.value = null;
  preview.value = null;
  watchStopped.value = false;
  run.value = props.resume ?? null;
  if (props.resume) {
    await loadRun(props.resume.id);
    if (run.value?.background === true) {
      void follow(run.value.status === 'restoring' ? 'restore' : 'step');
    }
  } else {
    drafts.value = [];
  }
  if (definition.value === null) {
    try {
      definition.value = await session.api().get<MassEditFieldsResponse>('/articles/mass-edit/fields');
    } catch {
      error.value = t('massEdit.loadFailed');
    }
  }
}, { immediate: true });
onBeforeUnmount(() => {
  watchStopped.value = true;
});

function field(name: string): MassEditField | undefined {
  return fields.value.find((item) => item.name === name);
}
function fieldLabel(name: string): string {
  const description = field(name);
  if (description?.label !== undefined) {
    return description.label;
  }
  return te(`massEdit.fields.${name}`) ? t(`massEdit.fields.${name}`) : name;
}
const fieldItems = computed(() => {
  const items: Array<{ type?: 'subheader'; title: string; value?: string }> = [];
  let current: string | null = null;
  for (const item of fields.value) {
    if (item.scope !== current) {
      current = item.scope;
      items.push({ type: 'subheader', title: t(`massEdit.groups.${item.scope}`) });
    }
    items.push({ title: fieldLabel(item.name), value: item.name });
  }
  return items;
});
function operatorItems(draft: OperationDraft): Array<{ title: string; value: string }> {
  const type = field(draft.field)?.type ?? '';
  return (field(draft.field)?.operators ?? []).map((operator) => ({
    title: te(`massEdit.operators.${type}.${operator}`) ? t(`massEdit.operators.${type}.${operator}`) : t(`massEdit.operators.${operator}`),
    value: operator,
  }));
}
const booleanItems = computed(() => [
  { title: t('massEdit.yes'), value: true },
  { title: t('massEdit.no'), value: false },
]);

function addDraft(): void {
  const first = fields.value[0];
  if (first !== undefined) {
    drafts.value = [...drafts.value, newDraft(first, firstGroup.value)];
    preview.value = null;
  }
}
function setDraft(index: number, changes: Partial<OperationDraft>): void {
  drafts.value = drafts.value.map((draft, position) => {
    if (position !== index) {
      return draft;
    }
    if (changes.field !== undefined && changes.field !== draft.field) {
      const next = field(changes.field);
      return next === undefined ? draft : { ...newDraft(next, draft.customerGroup ?? firstGroup.value), id: draft.id };
    }
    return { ...draft, ...changes };
  });
  preview.value = null;
}
function removeDraft(index: number): void {
  drafts.value = drafts.value.filter((_, position) => position !== index);
  preview.value = null;
}

// Categories to add or remove: searched by name, as in the filter
const categorySearch = ref('');
const categoryChoices = ref<Array<{ value: number; title: string }>>([]);
let categoryTimer: ReturnType<typeof setTimeout> | undefined;
watch(categorySearch, (value) => {
  clearTimeout(categoryTimer);
  const text = (value ?? '').trim();
  if (text.length < 2) {
    return;
  }
  categoryTimer = setTimeout(async () => {
    try {
      const result = await session.api().get<{ items: CategoryOption[] }>(`/articles/category-options?q=${encodeURIComponent(text.slice(0, 100))}`);
      const known = new Map(categoryChoices.value.map((item) => [item.value, item]));
      for (const item of result.items) {
        known.set(item.id, { value: item.id, title: categoryLabel(item) });
      }
      categoryChoices.value = [...known.values()];
    } catch {
      // no new choices
    }
  }, 300);
});
const supplierItems = computed(() => props.options.suppliers.map((item) => ({ value: item.id, title: item.name })));

async function showPreview(): Promise<void> {
  if (props.source === null || operations.value === null) {
    return;
  }
  busy.value = true;
  error.value = null;
  try {
    preview.value = await session.api().post<MassEditPreview>('/articles/mass-edit/preview', { ...props.source, operations: operations.value });
  } catch (e) {
    error.value = problemText(e);
  } finally {
    busy.value = false;
  }
}

async function start(): Promise<void> {
  if (props.source === null || operations.value === null) {
    return;
  }
  busy.value = true;
  error.value = null;
  try {
    run.value = await session.api().post<MassEditRun>('/articles/mass-edit/runs', { ...props.source, operations: operations.value, background: true });
  } catch (e) {
    error.value = problemText(e);
    return;
  } finally {
    busy.value = false;
  }
  emit('changed');
  await follow('step');
}

/** Hands the run to the background (continue or restore) and shows the progress. */
async function work(kind: 'step' | 'restore'): Promise<void> {
  if (run.value === null || working.value !== null) {
    return;
  }
  error.value = null;
  try {
    run.value = await session.api().post<MassEditRun>(`/articles/mass-edit/runs/${run.value.id}/${kind}`, { background: true });
  } catch (e) {
    error.value = problemText(e);
    return;
  }
  await follow(kind);
}
/** Shows the progress of the run in the background until it is finished, paused or the dialog is closed. */
async function follow(kind: 'step' | 'restore'): Promise<void> {
  if (run.value === null || working.value !== null) {
    return;
  }
  working.value = kind;
  watchStopped.value = false;
  try {
    await watchRun(
      run.value,
      (current) => session.api().get<MassEditRun>(`/articles/mass-edit/runs/${current.id}`),
      (current) => {
        run.value = current;
      },
      (current) => finished(current, kind),
      () => watchStopped.value,
    );
  } catch (e) {
    error.value = problemText(e);
  } finally {
    working.value = null;
    emit('changed');
  }
}
/** Pauses the run: the server finishes the current rows and stops. */
async function pause(): Promise<void> {
  if (run.value === null) {
    return;
  }
  try {
    run.value = await session.api().post<MassEditRun>(`/articles/mass-edit/runs/${run.value.id}/pause`, {});
  } catch (e) {
    error.value = problemText(e);
  }
}
function finished(current: MassEditRun, kind: 'step' | 'restore'): boolean {
  return kind === 'step' ? current.status !== 'open' || current.counts.open === 0 : current.status === 'restored';
}
async function loadRun(id: number): Promise<void> {
  try {
    run.value = await session.api().get<MassEditRun>(`/articles/mass-edit/runs/${id}`);
  } catch {
    // the counts of the last step stay
  }
}

function problemText(e: unknown): string {
  if (e instanceof ApiError) {
    const status = e.problem.status;
    if (status === 403) {
      return t('massEdit.forbidden');
    }
    if (status === 409 && e.problem.code !== undefined && te(`massEdit.conflict.${e.problem.code}`)) {
      return t(`massEdit.conflict.${e.problem.code}`, { max: definition.value?.maxRows ?? 50000 });
    }
    if (status === 422) {
      return t('massEdit.invalid', { fields: (e.problem.errors ?? []).map((item) => errorText(item)).join('; ') });
    }
  }
  return t('massEdit.failed');
}
function errorText(item: { field: string; code: string }): string {
  const match = /^operations\.(\d+)/.exec(item.field);
  const draft = match !== null ? drafts.value[Number(match[1])] : undefined;
  const name = draft !== undefined ? fieldLabel(draft.field) : item.field !== '' ? fieldLabel(item.field) : '';
  const code = te(`massEdit.errors.${item.code}`) ? t(`massEdit.errors.${item.code}`) : item.code;
  return name !== '' ? `${name}: ${code}` : code;
}
function changeText(change: MassEditChange): string {
  const label = fieldLabel(change.field) + (change.customerGroup ? ` (${change.customerGroup})` : '');
  if (change.field === 'categories') {
    const ids = Array.isArray(change.after) ? change.after.map((id) => categoryChoices.value.find((item) => item.value === id)?.title ?? String(id)) : [];
    return `${label}: ${t(change.operator === 'remove' ? 'massEdit.categoriesRemoved' : 'massEdit.categoriesAdded', { names: ids.join(', ') })}`;
  }
  const value = (raw: unknown): string => {
    if (change.field === 'supplierId' && typeof raw === 'number') {
      return props.options.suppliers.find((item) => item.id === raw)?.name ?? String(raw);
    }
    return formatValue(raw, locale.value, t('massEdit.yes'), t('massEdit.no'), field(change.field)?.type);
  };
  const steps = change.rows !== undefined && change.rows > 1 ? ` ${t('massEdit.allSteps', { count: change.rows })}` : '';
  return `${label}: ${value(change.before)} → ${value(change.after)}${steps}`;
}

const statusText = computed(() => {
  if (run.value === null) {
    return '';
  }
  const counts = run.value.counts;
  return t(`massEdit.status.${run.value.status}`, { done: counts.done, total: run.value.total, failed: counts.failed, unchanged: counts.unchanged, restored: counts.restored });
});
</script>

<template>
  <v-dialog v-model="open" max-width="960" scrollable>
    <v-card>
      <v-card-title tag="h2">{{ t('massEdit.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-2">{{ resume ? t('massEdit.resumeIntro', { id: resume.id }) : t('massEdit.intro', { rows: sourceLabel }) }}</p>
        <v-alert v-if="error" type="warning" variant="tonal" class="mb-2" role="alert">{{ error }}</v-alert>
        <v-alert v-if="definition && !definition.canRun && run === null" type="info" variant="tonal" class="mb-2">{{ t('massEdit.noRight') }}</v-alert>

        <!-- Changes -->
        <template v-if="run === null">
          <div v-for="(draft, index) in drafts" :key="draft.id" class="operation" role="group" :aria-label="t('massEdit.change', { number: index + 1 })">
            <v-autocomplete :model-value="draft.field" :items="fieldItems" :label="t('massEdit.field')" density="compact" hide-details auto-select-first @update:model-value="setDraft(index, { field: $event })" />
            <v-select
              v-if="field(draft.field)?.scope === 'price'"
              :model-value="draft.customerGroup"
              :items="definition?.customerGroups ?? []"
              item-title="name"
              item-value="key"
              :label="t('massEdit.customerGroup')"
              density="compact"
              hide-details
              @update:model-value="setDraft(index, { customerGroup: $event })"
            />
            <v-select :model-value="draft.operator" :items="operatorItems(draft)" :label="t('massEdit.operator')" density="compact" hide-details @update:model-value="setDraft(index, { operator: $event })" />
            <template v-if="!NO_VALUE.includes(draft.operator)">
              <v-select v-if="field(draft.field)?.type === 'boolean'" :model-value="draft.value" :items="booleanItems" :label="t('massEdit.value')" density="compact" hide-details @update:model-value="setDraft(index, { value: $event })" />
              <v-autocomplete v-else-if="field(draft.field)?.type === 'id'" :model-value="draft.value" :items="supplierItems" :label="t('massEdit.value')" density="compact" hide-details @update:model-value="setDraft(index, { value: $event })" />
              <v-autocomplete
                v-else-if="field(draft.field)?.type === 'ids'"
                v-model:search="categorySearch"
                :model-value="Array.isArray(draft.value) ? draft.value : []"
                :items="categoryChoices"
                :label="t('massEdit.categories')"
                :no-data-text="t('massEdit.categorySearch')"
                multiple
                chips
                closable-chips
                no-filter
                density="compact"
                hide-details
                @update:model-value="setDraft(index, { value: [...$event] })"
              />
              <v-select
                v-else-if="field(draft.field)?.type === 'select'"
                :model-value="draft.value"
                :items="field(draft.field)?.options ?? []"
                item-title="label"
                item-value="value"
                :label="t('massEdit.value')"
                density="compact"
                hide-details
                @update:model-value="setDraft(index, { value: $event })"
              />
              <v-text-field
                v-else
                :model-value="draft.value"
                :type="field(draft.field)?.type === 'date' ? 'date' : field(draft.field)?.type === 'datetime' ? 'datetime-local' : 'text'"
                :inputmode="field(draft.field)?.type === 'integer' ? 'numeric' : ['number', 'float'].includes(field(draft.field)?.type ?? '') ? 'decimal' : undefined"
                :suffix="draft.operator === 'percent' ? '%' : undefined"
                :maxlength="field(draft.field)?.maxLength ?? 255"
                :label="t('massEdit.value')"
                density="compact"
                hide-details
                @update:model-value="setDraft(index, { value: $event })"
              />
            </template>
            <span v-else />
            <v-btn :icon="mdiDelete" variant="text" size="small" :aria-label="t('massEdit.removeChange', { number: index + 1 })" :title="t('massEdit.removeChange', { number: index + 1 })" @click="removeDraft(index)" />
          </div>
          <v-btn :prepend-icon="mdiPlus" variant="text" :disabled="fields.length === 0 || drafts.length >= (definition?.maxOperations ?? 20)" @click="addDraft">{{ t('massEdit.addChange') }}</v-btn>
          <p class="text-caption mt-2">{{ t('massEdit.priceHint') }}</p>

          <div v-if="preview" class="mt-4" role="status">
            <p class="font-weight-bold">{{ t('massEdit.previewCount', { variants: preview.variants, articles: preview.articles }) }}</p>
            <v-alert v-if="preview.tooMany" type="warning" variant="tonal" class="my-2">{{ t('massEdit.conflict.too_many', { max: definition?.maxRows ?? 50000 }) }}</v-alert>
            <v-table density="compact" class="mt-2">
              <caption class="text-left text-body-2 pb-1">{{ t('massEdit.previewSample') }}</caption>
              <thead>
                <tr>
                  <th scope="col">{{ t('massEdit.number') }}</th>
                  <th scope="col">{{ t('massEdit.name') }}</th>
                  <th scope="col">{{ t('massEdit.changes') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in preview.sample" :key="row.variantId">
                  <td>{{ row.number }}</td>
                  <td>{{ row.additionalText ? `${row.name} – ${row.additionalText}` : row.name }}</td>
                  <td>
                    <div v-for="(change, position) in row.changes" :key="position">{{ changeText(change) }}</div>
                    <div v-if="row.changes.length === 0 && row.errors.length === 0" class="text-medium-emphasis">{{ t('massEdit.nothingToChange') }}</div>
                    <div v-for="(item, position) in row.errors" :key="`e${position}`" class="text-error">{{ errorText(item) }}</div>
                  </td>
                </tr>
              </tbody>
            </v-table>
          </div>
        </template>

        <!-- Run -->
        <template v-else>
          <p class="mb-2" role="status" aria-live="polite">{{ statusText }}</p>
          <p v-if="run.background && working !== null" class="text-body-2 mb-2">{{ t('backgroundRuns.running') }}</p>
          <BackgroundRunsHint :run="run" />
          <v-progress-linear :model-value="progress" height="10" rounded color="primary" :aria-label="t('massEdit.progress')" :indeterminate="working !== null && progress === 0" />
          <p v-if="run.warnings > 0" class="mt-2">{{ t('massEdit.warnings', { count: run.warnings }) }}</p>
          <v-table v-if="(run.failedItems?.length ?? 0) > 0" density="compact" class="mt-2">
            <caption class="text-left text-body-2 pb-1">{{ t('massEdit.failedRows') }}</caption>
            <thead>
              <tr>
                <th scope="col">{{ t('massEdit.number') }}</th>
                <th scope="col">{{ t('massEdit.reason') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in run.failedItems" :key="item.variantId">
                <td>{{ item.number ?? item.variantId }}</td>
                <td>{{ item.errors.map(errorText).join('; ') }}{{ item.restore ? ` (${t('massEdit.restoreFailed')})` : '' }}</td>
              </tr>
            </tbody>
          </v-table>
          <v-table v-if="(run.warningItems?.length ?? 0) > 0" density="compact" class="mt-2">
            <caption class="text-left text-body-2 pb-1">{{ t('massEdit.warningRows') }}</caption>
            <thead>
              <tr>
                <th scope="col">{{ t('massEdit.number') }}</th>
                <th scope="col">{{ t('massEdit.reason') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in run.warningItems" :key="item.variantId">
                <td>{{ item.number ?? item.variantId }}</td>
                <td>{{ item.warnings.map((warning) => t('massEdit.notLower', { group: warning.customerGroupKey, from: warning.from })).join('; ') }}</td>
              </tr>
            </tbody>
          </v-table>
        </template>
      </v-card-text>

      <v-card-actions class="flex-wrap">
        <v-spacer />
        <v-btn @click="open = false">{{ t('massEdit.close') }}</v-btn>
        <template v-if="run === null">
          <v-btn variant="tonal" :disabled="operations === null || source === null" :loading="busy && preview === null" @click="showPreview">{{ t('massEdit.preview') }}</v-btn>
          <v-btn color="primary" variant="flat" :disabled="operations === null || source === null || preview === null || preview.variants === 0 || preview.tooMany || !definition?.canRun" :loading="busy && preview !== null" @click="start">
            {{ t('massEdit.start', preview?.variants ?? 0) }}
          </v-btn>
        </template>
        <template v-else>
          <v-btn v-if="run.background" @click="pause">{{ t('massEdit.pause') }}</v-btn>
          <v-btn v-else-if="run.canContinue" color="primary" variant="tonal" @click="work('step')">{{ t('massEdit.continue') }}</v-btn>
          <v-btn v-if="!run.background && run.canRestore" color="warning" variant="tonal" @click="work('restore')">{{ run.status === 'restoring' ? t('massEdit.continueRestore') : t('massEdit.restore') }}</v-btn>
        </template>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.operation {
  align-items: center;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 8px;
}
.operation > :not(.v-btn) {
  flex: 1 1 160px;
}
</style>
