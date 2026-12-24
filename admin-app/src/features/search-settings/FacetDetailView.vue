<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One filter: names, where it is shown, its settings and a preview. Without an id a new one, starting with its kind.
import { mdiArrowLeft, mdiDelete } from '@mdi/js';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { Facet, FacetFormOptions, NewFacetType } from '../../api/types/search-settings';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useDelete } from '../../composables/useDelete';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import FacetPreview from './components/FacetPreview.vue';
import FacetSettingsForm from './components/FacetSettingsForm.vue';
import { facetBody, type FacetEdit, facetState, ownErrorKey } from './searchSettings';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();

const options = ref<FacetFormOptions | null>(null);
const facet = ref<Facet | null>(null);
const newType = ref<NewFacetType>('attribute');
const edit = ref<FacetEdit>(facetState(null));
const original = ref<FacetEdit>(facetState(null));
const loading = ref(false);
const loadError = ref<string | null>(null);

const creating = computed(() => props.id === undefined && facet.value === null);
const type = computed(() => facet.value?.type ?? newType.value);
const readonly = computed(() => !session.can('config', creating.value ? 'create' : 'update'));
const dirty = computed(() => Object.keys(facetBody(original.value, edit.value)).length > 0);
/** Types whose names come from their records, e.g. the variant groups */
const withoutLabel = computed(() => edit.value.settings.label === undefined);

function apply(data: Facet): void {
  facet.value = data;
  edit.value = facetState(data);
  original.value = facetState(data);
}

const creator = useSave<Record<string, unknown>, Facet>({ method: 'post', path: () => '/search-facets', changed: () => null, done: apply });
const updater = useSave<Record<string, unknown>, Facet>({ path: () => `/search-facets/${facet.value?.id}`, changed: () => facet.value?.changed ?? null, done: apply });
const saver = computed(() => (creating.value ? creator : updater));

useUnsavedChanges(() => dirty.value && !creator.saving.value && !updater.saving.value);

function fieldErrors(field: string): string[] {
  const own = ownErrorKey(saver.value.errors.value.find((error) => error.field === field)?.code ?? '');

  return own ? [t(own)] : saver.value.fieldErrors(field);
}

async function save(force = false): Promise<void> {
  if (!creating.value) {
    await updater.save(facetBody(original.value, edit.value), force);
    return;
  }
  if (await creator.save(facetBody(original.value, edit.value, newType.value))) {
    updater.message.value = { type: 'success', text: t('searchSettings.facetCreated') };
    await nextTick();
    await router.replace({ name: 'search-facet', params: { id: String(facet.value?.id) } });
  }
}

watch(newType, (next) => {
  const { name, active, displayInCategories, settings } = edit.value;
  original.value = facetState(null, next);
  edit.value = { ...facetState(null, next), name, active, displayInCategories };
  edit.value.settings.label = settings.label ?? '';
  edit.value.settings.parameter = settings.parameter ?? '';
  creator.clear();
});

let request = 0;
async function load(): Promise<void> {
  const current = ++request;
  loading.value = true;
  loadError.value = null;
  facet.value = null;
  creator.clear();
  updater.clear();
  try {
    const [choices, data] = await Promise.all([
      options.value ?? session.api().get<FacetFormOptions>('/search-facets/form-options'),
      props.id !== undefined ? session.api().get<Facet>(`/search-facets/${props.id}`) : null,
    ]);
    if (current !== request) {
      return;
    }
    options.value = choices;
    if (data) {
      apply(data);
    } else {
      edit.value = facetState(null, newType.value);
      original.value = facetState(null, newType.value);
    }
  } catch (error) {
    noteMissing(error);
    if (current === request) {
      const status = error instanceof ApiError ? error.status : 0;
      loadError.value = t(status === 404 ? 'searchSettings.facetNotFound' : status === 403 ? 'searchSettings.forbidden' : 'searchSettings.loadFailed');
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

const { remove, busy: deleting, error: deleteError } = useDelete({
  type: 'facet',
  path: (id) => `/search-facets/${id}`,
  done: () => {
    // deleted: nothing left to save
    edit.value = original.value;
    void router.push({ name: 'search-facets' });
  },
});

// After creating, the address changes to the filter that is already shown
watch(() => props.id, (id) => {
  if (id === undefined || facet.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });
</script>

<template>
  <PageHeader
    :title="facet ? facet.name : creating ? t('searchSettings.newFacet') : t('searchSettings.facetsTitle')"
    :subtitle="facet ? (facet.type === 'unknown' ? t('searchSettings.unknownFacet', { class: facet.className ?? '' }) : t(`searchSettings.facetType.${facet.type}`)) : undefined"
  >
    <template #actions>
      <v-btn variant="text" :prepend-icon="mdiArrowLeft" :to="{ name: 'search-facets' }">{{ t('searchSettings.allFacets') }}</v-btn>
      <TranslationButton v-if="facet && !withoutLabel" type="facet" :record-id="facet.id" />
      <v-btn v-if="facet?.deletable && session.can('config', 'delete')" variant="text" color="error" :prepend-icon="mdiDelete" :loading="deleting" @click="remove(facet.id, facet.name)">{{ t('searchSettings.delete') }}</v-btn>
      <v-btn v-if="options && !readonly && (creating || facet)" color="primary" variant="flat" :loading="saver.saving.value" :disabled="!creating && !dirty" @click="save()">{{ t(creating ? 'searchSettings.create' : 'searchSettings.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-progress-linear v-if="loading" indeterminate class="mb-3" />
  <v-alert v-if="loadError" type="warning" variant="tonal" role="alert">
    {{ loadError }}
    <v-btn size="small" variant="text" @click="load">{{ t('searchSettings.retry') }}</v-btn>
  </v-alert>
  <SaveMessages :message="saver.message.value" :conflict="saver.conflict.value" @reload="load" @force="save(true)" />
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>

  <template v-if="options && !loading && (creating || facet)">
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-3">{{ t('searchSettings.readonly') }}</v-alert>
    <v-alert v-if="facet?.type === 'unknown'" type="info" variant="tonal" class="mb-3">{{ t('searchSettings.unknownFacetText', { class: facet.className || '–' }) }}</v-alert>

    <v-card v-if="creating" class="mb-4">
      <v-card-text>
        <v-radio-group v-model="newType" :hint="t('searchSettings.typeHint')" persistent-hint>
          <template #label><span>{{ t('searchSettings.typeTitle') }}</span></template>
          <v-radio v-for="kind in (['attribute', 'combined'] as const)" :key="kind" :value="kind" class="mb-2">
            <template #label>
              <span><strong>{{ t(`searchSettings.new.${kind}Title`) }}</strong><br><span class="text-body-medium">{{ t(`searchSettings.new.${kind}Text`) }}</span></span>
            </template>
          </v-radio>
        </v-radio-group>
      </v-card-text>
    </v-card>

    <v-row>
      <v-col cols="12" lg="7">
        <v-card class="mb-4">
          <v-card-title tag="h2" class="ma-0">{{ t('searchSettings.general') }}</v-card-title>
          <v-card-text>
            <v-text-field v-model="edit.name" :label="t('searchSettings.internalName')" :hint="t('searchSettings.internalNameHint')" persistent-hint maxlength="255" :readonly="readonly" :error-messages="fieldErrors('name')" class="mb-3" />
            <v-switch v-model="edit.active" :label="t('searchSettings.active')" :hint="t('searchSettings.facetActiveHint')" persistent-hint color="primary" :readonly="readonly" :error-messages="fieldErrors('active')" class="mb-2" />
            <!-- The shop never shows the category filter on category pages -->
            <v-switch v-if="type !== 'category'" v-model="edit.displayInCategories" :label="t('searchSettings.showInCategories')" :hint="t('searchSettings.showInCategoriesHint')" persistent-hint color="primary" :readonly="readonly" :error-messages="fieldErrors('displayInCategories')" />
          </v-card-text>
        </v-card>
        <v-card v-if="type !== 'unknown'">
          <v-card-title tag="h2" class="ma-0">{{ t('searchSettings.facetSettings') }}</v-card-title>
          <v-card-text>
            <FacetSettingsForm
              v-model="edit.settings"
              :type="type"
              :creating="creating"
              :default-label="facet?.defaultLabel ?? null"
              :stored-label="original.settings.label ?? ''"
              :options="options"
              :errors="saver.errors.value"
              :field-errors="(field: string) => fieldErrors(`settings.${field}`)"
              :readonly="readonly"
            />
          </v-card-text>
        </v-card>
      </v-col>
      <v-col cols="12" lg="5">
        <v-card>
          <v-card-title tag="h2" class="ma-0">{{ t('searchSettings.preview') }}</v-card-title>
          <v-card-text>
            <FacetPreview :key="facet?.id ?? newType" :facet="facet" :type="newType" :edit="edit" :original="original" :options="options" />
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>
  </template>
</template>
