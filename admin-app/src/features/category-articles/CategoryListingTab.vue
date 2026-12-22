<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Tab "Sortierungen und Filter" of the category page. Texts: i18n.ts.
import { computed, onActivated, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { Category } from '../../api/types/categories';
import type { CategoryListing } from '../../api/types/category-articles';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useSave } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { listingChanges, type ListingForm, listingForm } from './categoryArticles';
import ListingChoice from './ListingChoice.vue';
import { articleProblemKey } from './problems';

const props = defineProps<{ category: Category }>();
/** The master data have the same time of change: the page takes over the new one */
const emit = defineEmits<{ changed: [saved?: { from: string | null; to: string | null }]; dirty: [value: boolean] }>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const listing = shallowRef<CategoryListing | null>(null);
const form = ref<ListingForm>({ hideSortings: false, sortingIds: [], hideFilter: false, facetIds: [] });
const loadFailed = ref(false);
const copying = ref(false);
const copied = ref<string | null>(null);

const readonly = computed(() => !session.can('category', 'update'));
const changes = computed(() => (listing.value === null ? {} : listingChanges(form.value, listingForm(listing.value))));
const dirty = computed(() => !readonly.value && Object.keys(changes.value).length > 0);
watch(dirty, (value) => emit('dirty', value));

function show(answer: CategoryListing): void {
  listing.value = answer;
  form.value = listingForm(answer);
}

async function load(): Promise<void> {
  loadFailed.value = false;
  clear();
  copied.value = null;
  try {
    show(await session.api().get<CategoryListing>(`/categories/${props.category.id}/listing`));
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadFailed.value = true;
  }
}

const { save, saving, message, conflict, fieldErrors, clear } = useSave<Partial<ListingForm>, CategoryListing>({
  path: () => `/categories/${props.category.id}/listing`,
  changed: () => listing.value?.changed ?? null,
  done: (answer) => {
    const from = listing.value?.changed ?? null;
    show(answer);
    emit('changed', { from, to: answer.changed });
  },
});

async function submit(force = false): Promise<boolean> {
  copied.value = null;

  return save(changes.value, force);
}

// The master data were saved: the own time of change follows, else saving here would report a conflict with oneself
let known = props.category.changed;
function follow(): void {
  const now = props.category.changed;
  if (listing.value !== null && listing.value.changed === known) {
    listing.value = { ...listing.value, changed: now };
  }
  known = now;
}
watch(() => props.category.changed, follow);
onActivated(() => {
  if (dirty.value) {
    follow();
  } else {
    known = props.category.changed;
    void load();
  }
});

async function copy(part: 'sortings' | 'filters'): Promise<void> {
  const count = listing.value?.subcategoryCount ?? 0;
  if (!(await ask({
    title: t(`categoryArticles.${part}.copyTitle`),
    text: t(dirty.value ? 'categoryArticles.listing.copyTextSave' : 'categoryArticles.listing.copyText', { name: props.category.name, count }),
    confirmLabel: t('categoryArticles.listing.copyConfirm'),
  })) || (dirty.value && !(await submit()))) {
    return;
  }
  copying.value = true;
  clear();
  try {
    const answer = await session.api().post<{ count: number }>(`/categories/${props.category.id}/listing/copy`, { part });
    copied.value = answer.count === 0 ? t('categoryArticles.listing.copiedNone') : t('categoryArticles.listing.copied', { count: answer.count });
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(articleProblemKey(error.problem)) };
  } finally {
    copying.value = false;
  }
}
</script>

<template>
  <!-- One root: KeepAlive would show the leave transition of a message on its own -->
  <div>
    <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
    <v-alert v-if="copied" type="success" variant="tonal" density="compact" class="mb-3" role="status">{{ copied }}</v-alert>
    <v-alert v-if="loadFailed" type="warning" variant="tonal" role="alert">{{ t('categoryArticles.loadFailed') }} <v-btn size="small" variant="text" @click="load">{{ t('categoryArticles.retry') }}</v-btn></v-alert>
    <v-progress-linear v-else-if="listing === null" indeterminate :aria-label="t('categoryArticles.loading')" />
    <template v-if="listing">
      <p class="text-body-2 mb-4">{{ t(category.streamId === null ? 'categoryArticles.listing.intro' : 'categoryArticles.listing.introStream') }}</p>
      <v-row>
        <v-col cols="12" lg="6">
          <ListingChoice v-model:ids="form.sortingIds" v-model:hidden="form.hideSortings" part="sortings" :entries="listing.sortings" :defaults="listing.defaultSortingIds" :subcategories="listing.subcategoryCount" :readonly="readonly" :busy="saving || copying" :errors="[...fieldErrors('sortingIds'), ...fieldErrors('hideSortings')]" @copy="copy('sortings')" />
        </v-col>
        <v-col cols="12" lg="6">
          <ListingChoice v-model:ids="form.facetIds" v-model:hidden="form.hideFilter" part="filters" :entries="listing.facets" :defaults="listing.defaultFacetIds" :subcategories="listing.subcategoryCount" :readonly="readonly" :busy="saving || copying" :errors="[...fieldErrors('facetIds'), ...fieldErrors('hideFilter')]" @copy="copy('filters')" />
        </v-col>
      </v-row>
      <v-btn v-if="!readonly" color="primary" :loading="saving" :disabled="!dirty || copying" @click="submit()">{{ t('categoryArticles.listing.save') }}</v-btn>
    </template>
  </div>
</template>
