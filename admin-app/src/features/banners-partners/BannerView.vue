<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One banner: picture, category, link and period, with its views and clicks. A copy (?copy=<id>) starts as a new banner
// with the values of another one, "?category=<id>" with that category (docs/backend/banners-partners.md).
import { mdiContentCopy, mdiDeleteOutline, mdiDotsVertical, mdiFileTreeOutline } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { Banner } from '../../api/types/banners-partners';
import type { AttributeField } from '../../api/types/common';
import AttributeForm from '../../components/AttributeForm.vue';
import EntityField from '../../components/EntityField.vue';
import MediaField from '../../components/MediaField.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { attributeFields, fromDateTimeInput, initialValues, toDateTimeInput } from '../../forms';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { BANNER_ALBUM, bannerBody, type BannerEdit, bannerState, copyState, LIMITS, STATUS_COLORS } from './banners';
import BannerStatistic from './BannerStatistic.vue';
import type { RecordBody } from './bodies';
import CategoryTreeDialog from './CategoryTreeDialog.vue';
import HintField from './HintField.vue';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();

function number(value: unknown): number | null {
  return /^[1-9]\d{0,9}$/.test(String(value ?? '')) ? Number(value) : null;
}
const isNew = computed(() => props.id === undefined);
const source = computed(() => (isNew.value ? number(route.query.copy) : null));
const empty = (): BannerEdit => bannerState(null, isNew.value ? number(route.query.category) : null);

const data = ref<Banner | null>(null);
const edit = ref<BannerEdit>(empty());
const stored = ref<BannerEdit>(empty());
const loading = ref(false);
const loadError = ref<string | null>(null);
const removed = ref(false);
const treeOpen = ref(false);

const readonly = computed(() => !session.can('banner', isNew.value ? 'create' : 'update'));
const dirty = computed(() => JSON.stringify(edit.value) !== JSON.stringify(stored.value));
const body = computed<RecordBody>(() => bannerBody(isNew.value ? null : stored.value, edit.value));
const classicModule = computed(() => findMenuItemByController(session.menu, 'Banner'));
const imageFiles = computed(() => (data.value?.imageMedium ? [data.value.imageMedium] : []));

function apply(answer: Banner): void {
  data.value = answer;
  edit.value = bannerState(answer);
  stored.value = bannerState(answer);
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<RecordBody, Banner>({
  get method() {
    return isNew.value ? 'post' as const : 'put' as const;
  },
  path: () => (isNew.value ? '/banners' : `/banners/${props.id}`),
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    apply(answer);
    if (isNew.value) {
      void router.replace({ name: 'banner', params: { id: String(answer.id) } });
    }
  },
});
useUnsavedChanges(() => dirty.value && !removed.value);

const attributeErrors = computed(() => Object.fromEntries(errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

/** Defaults of the free text fields for a new banner; a copy has the values of the other one */
function fieldsLoaded(fields: AttributeField[]): void {
  if (isNew.value && data.value === null) {
    const defaults = initialValues(attributeFields(fields, {}));
    edit.value.attributes = { ...defaults, ...edit.value.attributes };
    // Not an input of the user: nothing to save and no question when leaving the page
    stored.value.attributes = defaults;
  }
}

async function load(): Promise<void> {
  const { id } = props;
  const copy = source.value;
  loadError.value = null;
  clear();
  data.value = null;
  edit.value = empty();
  stored.value = empty();
  if (id === undefined && copy === null) {
    return;
  }
  loading.value = true;
  try {
    const answer = await session.api().get<Banner>(`/banners/${id ?? copy}`);
    if (id !== props.id || copy !== source.value) {
      return;
    }
    if (id === undefined) {
      edit.value = copyState(answer, t('banners.copyOf', { name: answer.description ?? '' }));
    } else {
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
watch(() => [props.id, source.value], ([id]) => {
  if (!id || data.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });

const { remove, busy, error: deleteError } = useDelete({
  type: 'banner',
  path: (id) => `/banners/${id}`,
  text: () => t('banners.deleteText'),
  done: () => {
    removed.value = true;
    void router.push({ name: 'banners' });
  },
});
</script>

<template>
  <PageHeader
    :title="isNew ? t('banners.new') : (data ? data.description || t('banners.unnamed', { id: data.id }) : t('banners.title'))"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn variant="text" :to="{ name: 'banners' }">{{ t('banners.backToList') }}</v-btn>
      <v-menu v-if="data && (session.can('banner', 'create') || session.can('banner', 'delete'))">
        <template #activator="{ props: activator }">
          <v-btn v-bind="activator" variant="text" :append-icon="mdiDotsVertical" :loading="busy">{{ t('banners.more') }}</v-btn>
        </template>
        <v-list>
          <!-- An entry with an address has the role "link", which a list may only contain inside a list item -->
          <div v-if="session.can('banner', 'create')" role="listitem">
            <v-list-item :prepend-icon="mdiContentCopy" :title="t('banners.duplicate')" :to="{ name: 'banner-new', query: { copy: String(data.id) } }" />
          </div>
          <v-list-item v-if="session.can('banner', 'delete')" :prepend-icon="mdiDeleteOutline" base-color="error" :title="t('banners.delete')" @click="remove(data.id, data.description || t('banners.unnamed', { id: data.id }))" />
        </v-list>
      </v-menu>
      <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading || loadError !== null" @click="save(body)">{{ t('banners.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="save(body, true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('banners.title')" />

  <v-form v-if="(isNew && !loading) || data" :readonly="readonly" @submit.prevent>
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('banners.readOnly') }}</v-alert>
    <v-alert v-if="source !== null && loadError === null" type="info" variant="tonal" density="compact" class="mb-4">{{ t('banners.copied') }}</v-alert>
    <p v-if="data" class="mb-4">
      <v-chip size="small" variant="tonal" :color="STATUS_COLORS[data.status]">{{ t(`banners.status.${data.status}`) }}</v-chip>
    </p>
    <v-alert v-if="data?.imageProblem" type="warning" variant="tonal" density="compact" class="mb-4">{{ t(data.imageProblem === 'missing' ? 'banners.problem.missing' : 'banners.problem.noThumbnails') }}</v-alert>
    <v-alert v-if="data && data.otherBanners > 0" type="info" variant="tonal" density="compact" class="mb-4">{{ t('banners.problem.others', data.otherBanners) }}</v-alert>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('banners.group.content') }}</v-card-title>
      <v-card-text>
        <MediaField v-model="edit.image" store="path" :album-id="BANNER_ALBUM" :initial="imageFiles" :label="`${t('banners.field.image')} *`" :hint="t('banners.field.imageHint')" :readonly="readonly" :error-messages="fieldErrors('image')" class="mb-4" />
        <HintField v-slot="{ describedBy }" :label="t('banners.field.description')" :text="t('banners.field.descriptionHint')">
          <v-text-field v-model="edit.description" required aria-required="true" :aria-describedby="describedBy" :maxlength="LIMITS.description" counter :label="`${t('banners.field.description')} *`" :error-messages="fieldErrors('description')" />
        </HintField>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('banners.group.place') }}</v-card-title>
      <v-card-text>
        <EntityField v-model="edit.categoryId" type="category" :label="`${t('banners.field.category')} *`" :hint="t('banners.field.categoryHint')" :readonly="readonly" :error-messages="fieldErrors('categoryId')" />
        <!-- the search needs no right of its own, the tree does -->
        <v-btn v-if="!readonly && session.can('category', 'read')" variant="text" :prepend-icon="mdiFileTreeOutline" @click="treeOpen = true">{{ t('banners.tree.open') }}</v-btn>
        <CategoryTreeDialog v-model="treeOpen" @picked="(id) => (edit.categoryId = id)" />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('banners.group.link') }}</v-card-title>
      <v-card-text>
        <HintField v-slot="{ describedBy }" :label="t('banners.field.link')" :text="t('banners.field.linkHint')">
          <v-text-field v-model="edit.link" inputmode="url" autocomplete="off" spellcheck="false" :aria-describedby="describedBy" :maxlength="LIMITS.link" :label="t('banners.field.link')" :error-messages="fieldErrors('link')" />
        </HintField>
        <v-radio-group v-model="edit.linkTarget" :label="t('banners.field.linkTarget')" :disabled="!edit.link" :error-messages="fieldErrors('linkTarget')">
          <v-radio value="_parent" :label="t('banners.field.sameWindow')" />
          <v-radio value="_blank" :label="t('banners.field.newWindow')" />
        </v-radio-group>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('banners.group.period') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('banners.field.periodIntro') }}</p>
        <div class="d-flex flex-wrap ga-4">
          <v-text-field :model-value="toDateTimeInput(edit.validFrom)" type="datetime-local" class="time" :label="t('banners.field.validFrom')" :error-messages="fieldErrors('validFrom')" @update:model-value="(value) => (edit.validFrom = fromDateTimeInput(value ?? ''))" />
          <v-text-field :model-value="toDateTimeInput(edit.validTo)" type="datetime-local" class="time" :label="t('banners.field.validTo')" :error-messages="fieldErrors('validTo')" @update:model-value="(value) => (edit.validTo = fromDateTimeInput(value ?? ''))" />
        </div>
        <p class="text-body-2 text-medium-emphasis mb-0">{{ t('banners.field.periodCache') }}</p>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('banners.group.attributes') }}</v-card-title>
      <v-card-text>
        <AttributeForm v-model="edit.attributes" table="s_emarketing_banners_attributes" :errors="attributeErrors" :readonly="readonly" @loaded="fieldsLoaded" />
      </v-card-text>
    </v-card>
  </v-form>
  <BannerStatistic v-if="data" :banner-id="data.id" />
</template>

<style scoped>
.time {
  flex: 1 1 240px;
  max-width: 320px;
}
</style>
