<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Duplicating a category: dialog, result and progress of a large branch. The page opens it with open(id). Texts: i18n.ts.
import { computed, ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, type FieldError } from '../../api/client';
import type { Category } from '../../api/types/categories';
import type { CategoryCopy } from '../../api/types/category-articles';
import EntityField from '../../components/EntityField.vue';
import RunProgress from '../../components/RunProgress.vue';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { copyName } from './categoryArticles';
import { articleProblemKey } from './problems';

/** Parent of the main categories */
const ROOT = 1;

/** Unfinished run that creates the category shown, e.g. after the page was opened again */
const props = defineProps<{ openRun?: { categoryId: number; runId: number } | null }>();
const emit = defineEmits<{ done: [copyId: number] }>();
const { t, te } = useI18n();
const session = useSessionStore();
const id = useId();

const shown = ref(false);
returnFocus(shown);
const category = shallowRef<Category | null>(null);
const parentId = ref<number | null>(null);
const name = ref('');
const active = ref(true);
const copyArticles = ref(true);
const copyManualSorting = ref(false);
const saving = ref(false);
const error = ref<string | null>(null);
const errors = ref<FieldError[]>([]);
const result = ref<{ id: number; name: string; runId: number | null } | null>(null);
const finished = ref(false);

const sameParent = computed(() => (parentId.value ?? ROOT) === category.value?.parentId);
const proposal = computed(() => copyName(category.value?.name ?? '', sameParent.value, t('categoryArticles.duplicate.suffix')));
watch(proposal, (next, previous) => {
  // a name typed in stays
  if (name.value === previous || name.value === '') {
    name.value = next;
  }
});

function errorsOf(field: string): string[] {
  return errors.value.filter((item) => item.field === field).map(({ code }) => t(field === 'name' && code === 'taken' ? 'categoryArticles.duplicate.taken' : te(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid'));
}

/** A slow answer for a category whose dialog was closed must not get into the next one */
let turn = 0;
async function open(categoryId: number): Promise<void> {
  const current = ++turn;
  category.value = null;
  error.value = null;
  errors.value = [];
  shown.value = true;
  try {
    const answer = await session.api().get<Category>(`/categories/${categoryId}`);
    if (current !== turn) {
      return;
    }
    category.value = answer;
    parentId.value = answer.parentId === ROOT ? null : answer.parentId;
    name.value = proposal.value;
    active.value = answer.active;
    copyArticles.value = true;
    copyManualSorting.value = false;
  } catch (failure) {
    if (!(failure instanceof ApiError)) {
      throw failure;
    }
    if (current === turn) {
      error.value = t(problemKey(failure.problem));
    }
  }
}
defineExpose({ open });

function close(): void {
  if (!saving.value) {
    shown.value = false;
  }
}

async function submit(): Promise<void> {
  if (category.value === null || saving.value) {
    return;
  }
  saving.value = true;
  error.value = null;
  errors.value = [];
  try {
    const answer = await session.api().post<CategoryCopy>(`/categories/${category.value.id}/duplicate`, {
      parentId: parentId.value ?? ROOT, name: name.value, active: active.value, copyArticles: copyArticles.value, copyManualSorting: copyArticles.value && copyManualSorting.value,
    });
    result.value = { ...answer, name: name.value.trim() };
    finished.value = answer.runId === null;
    shown.value = false;
    emit('done', answer.id);
  } catch (failure) {
    if (!(failure instanceof ApiError)) {
      throw failure;
    }
    errors.value = failure.problem.errors ?? [];
    error.value = t(failure.status === 422 ? 'save.invalid' : articleProblemKey(failure.problem));
  } finally {
    saving.value = false;
  }
}

const runId = computed(() => (result.value !== null ? result.value.runId : null) ?? props.openRun?.runId ?? null);
function runFinished(): void {
  if (runId.value === result.value?.runId) {
    finished.value = true;
    emit('done', result.value.id);
  } else if (props.openRun) {
    emit('done', props.openRun.categoryId);
  }
}
</script>

<template>
  <v-alert v-if="result" :type="finished ? 'success' : 'info'" :color="finished ? undefined : 'primary'" variant="tonal" density="compact" class="mb-3" role="status">
    {{ t(finished ? 'categoryArticles.duplicate.done' : 'categoryArticles.duplicate.running', { name: result.name }) }}
    <router-link :to="{ name: 'category', params: { id: String(result.id) } }">{{ t('categoryArticles.duplicate.openCopy') }}</router-link>
  </v-alert>
  <v-alert v-if="openRun && openRun.runId !== result?.runId" type="info" color="primary" variant="tonal" density="compact" class="mb-3">{{ t('categoryArticles.duplicate.unfinished') }}</v-alert>
  <RunProgress run-type="category_copy" :run-id="runId" :title="t('categoryArticles.duplicate.run')" :stopped-hint="t('categoryArticles.duplicate.stopped')" class="mb-4" @finished="runFinished" />

  <v-dialog :model-value="shown" max-width="640" scrollable :persistent="saving" :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => { if (!value) close(); }">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ category ? t('categoryArticles.duplicate.title', { name: category.name }) : t('categoryArticles.duplicate.menu') }}</v-card-title>
      <v-card-text>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
        <v-progress-linear v-if="category === null && !error" indeterminate :aria-label="t('categoryArticles.loading')" />
        <form v-if="category" :id="`${id}-form`" @submit.prevent="submit">
          <p class="mb-4">{{ category.descendantCount > 0 ? t('categoryArticles.duplicate.textBranch', { count: category.descendantCount }) : t('categoryArticles.duplicate.text') }}</p>
          <EntityField :model-value="parentId" type="category" :label="t('categoryArticles.duplicate.parent')" :hint="t('categoryArticles.duplicate.parentHint')" :error-messages="errorsOf('parentId')" class="mb-3" @update:model-value="parentId = typeof $event === 'number' ? $event : null" />
          <v-text-field v-model="name" :label="`${t('categoryArticles.duplicate.name')} *`" :hint="t(sameParent ? 'categoryArticles.duplicate.nameHint' : 'categoryArticles.duplicate.nameHintOther')" persistent-hint maxlength="255" :error-messages="errorsOf('name')" class="mb-2" />
          <v-checkbox v-model="copyArticles" :label="t('categoryArticles.duplicate.articles')" :hint="t('categoryArticles.duplicate.articlesHint')" persistent-hint density="compact" />
          <v-checkbox v-model="copyManualSorting" :label="t('categoryArticles.duplicate.sorting')" :disabled="!copyArticles" density="compact" hide-details />
          <v-checkbox v-model="active" :label="t('categoryArticles.duplicate.active')" :hint="t('categoryArticles.duplicate.activeHint')" persistent-hint density="compact" />
        </form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="saving" @click="close">{{ t('categoryArticles.cancel') }}</v-btn>
        <v-btn type="submit" :form="`${id}-form`" color="primary" :loading="saving" :disabled="category === null || name.trim() === ''">{{ t('categoryArticles.duplicate.confirm') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
