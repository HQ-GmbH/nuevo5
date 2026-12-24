<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Product stream: settings, conditions with a preview or articles chosen by hand, free text fields, translations. Without
// an id a new stream, starting with the choice of its kind.
import { mdiArrowLeft, mdiContentCopy, mdiDelete } from '@mdi/js';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { AttributeField } from '../../api/types/common';
import type { ProductStream, ProductStreamFormOptions, ProductStreamType } from '../../api/types/product-streams';
import AttributeForm from '../../components/AttributeForm.vue';
import PageHeader from '../../components/PageHeader.vue';
import ProductConditionEditor from '../../components/ProductConditionEditor.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useDelete } from '../../composables/useDelete';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import DuplicateDialog from './DuplicateDialog.vue';
import { attributeDefaults, defaultSorting, streamBody, streamState, type StreamEdit } from './productStreams';
import StreamPreview from './StreamPreview.vue';
import StreamProducts from './StreamProducts.vue';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();

const options = ref<ProductStreamFormOptions | null>(null);
const stream = ref<ProductStream | null>(null);
const newType = ref<ProductStreamType>('condition');
const edit = ref<StreamEdit>(streamState(null));
const original = ref<StreamEdit>(streamState(null));
const loading = ref(false);
const loadError = ref<string | null>(null);
const copying = ref<{ id: number; name: string } | null>(null);

const creating = computed(() => props.id === undefined && stream.value === null);
const type = computed(() => stream.value?.type ?? newType.value);
const readonly = computed(() => !session.can('productstream', creating.value ? 'create' : 'update'));
const dirty = computed(() => Object.keys(streamBody(original.value, edit.value)).length > 0);
const sortingItems = computed(() => (options.value?.sortings ?? []).map((item) => ({ value: item.id, title: item.active ? item.name : `${item.name} (${t('productStreams.inactive')})` })));

function apply(data: ProductStream): void {
  stream.value = data;
  edit.value = streamState(data);
  original.value = streamState(data);
}

const creator = useSave<Record<string, unknown>, ProductStream>({ method: 'post', path: () => '/product-streams', changed: () => null, done: apply });
const updater = useSave<Record<string, unknown>, ProductStream>({ path: () => `/product-streams/${stream.value?.id}`, changed: () => stream.value?.changed ?? null, done: apply });
const saver = computed(() => (creating.value ? creator : updater));
const errors = computed(() => saver.value.errors.value);
const attributeErrors = computed(() => Object.fromEntries(errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

useUnsavedChanges(() => dirty.value && !creator.saving.value && !updater.saving.value);

function nameErrors(): string[] {
  return errors.value.some((error) => error.field === 'name' && error.code === 'html') ? [t('productStreams.html')] : saver.value.fieldErrors('name');
}

async function save(force = false): Promise<void> {
  if (!creating.value) {
    await updater.save(streamBody(original.value, edit.value), force);
    return;
  }
  if (await creator.save(streamBody(original.value, edit.value, newType.value))) {
    updater.message.value = { type: 'success', text: t('productStreams.created') };
    await nextTick();
    await router.replace({ name: 'product-stream', params: { id: String(stream.value?.id) } });
  }
}

let request = 0;
async function load(): Promise<void> {
  const current = ++request;
  loading.value = true;
  loadError.value = null;
  stream.value = null;
  creator.clear();
  updater.clear();
  try {
    const [choices, data] = await Promise.all([
      options.value ?? session.api().get<ProductStreamFormOptions>('/product-streams/form-options'),
      props.id !== undefined ? session.api().get<ProductStream>(`/product-streams/${props.id}`) : null,
    ]);
    if (current !== request) {
      return;
    }
    options.value = choices;
    if (data) {
      apply(data);
    } else {
      edit.value = streamState(null, defaultSorting(choices));
      original.value = streamState(null, defaultSorting(choices));
    }
  } catch (error) {
    noteMissing(error);
    if (current === request) {
      const status = error instanceof ApiError ? error.status : 0;
      loadError.value = t(status === 404 ? 'productStreams.notFound' : status === 403 ? 'productStreams.forbidden' : 'productStreams.loadFailed');
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

/** Defaults of the free text fields are the start values of a new stream, not a change of the user. */
function attributesLoaded(fields: AttributeField[]): void {
  if (creating.value) {
    edit.value.attributes = { ...attributeDefaults(fields), ...edit.value.attributes };
  }
}

const { remove, busy: deleting, error: deleteError } = useDelete({
  type: 'product-stream',
  path: (id) => `/product-streams/${id}`,
  done: () => {
    // deleted: nothing left to save
    original.value = streamState(null);
    edit.value = streamState(null);
    void router.push({ name: 'product-streams' });
  },
});

function copied(copy: ProductStream): void {
  copying.value = null;
  void router.push({ name: 'product-stream', params: { id: String(copy.id) } });
}

// After creating, the address changes to the stream that is already shown
watch(() => props.id, (id) => {
  if (id === undefined || stream.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });
</script>

<template>
  <PageHeader :title="stream ? stream.name : creating ? t('productStreams.newTitle') : t('productStreams.title')" :subtitle="stream ? t(stream.type === 'selection' ? 'productStreams.selectionTitle' : 'productStreams.conditionTitle') : undefined">
    <template #actions>
      <v-btn variant="text" :prepend-icon="mdiArrowLeft" :to="{ name: 'product-streams' }">{{ t('productStreams.back') }}</v-btn>
      <TranslationButton v-if="stream" type="product-stream" :record-id="stream.id" />
      <v-btn v-if="stream && session.can('productstream', 'create')" variant="text" :prepend-icon="mdiContentCopy" @click="copying = { id: stream.id, name: stream.name }">{{ t('productStreams.duplicate') }}</v-btn>
      <v-btn v-if="stream && session.can('productstream', 'delete')" variant="text" color="error" :prepend-icon="mdiDelete" :loading="deleting" @click="remove(stream.id, stream.name)">{{ t('productStreams.delete') }}</v-btn>
      <v-btn v-if="options && !readonly && (creating || stream)" color="primary" variant="flat" :loading="saver.saving.value" :disabled="!creating && !dirty" @click="save()">{{ t(creating ? 'productStreams.saveNew' : 'productStreams.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-progress-linear v-if="loading" indeterminate class="mb-3" />
  <v-alert v-if="loadError" type="warning" variant="tonal" role="alert">
    {{ loadError }}
    <v-btn size="small" variant="text" @click="load">{{ t('productStreams.retry') }}</v-btn>
  </v-alert>
  <SaveMessages :message="saver.message.value" :conflict="saver.conflict.value" @reload="load" @force="save(true)" />
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>

  <template v-if="options && !loading && (creating || stream)">
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-3">{{ t('productStreams.readonly') }}</v-alert>

    <v-card v-if="creating" class="mb-4">
      <v-card-text>
        <v-radio-group v-model="newType" :hint="t('productStreams.typeHint')" persistent-hint>
          <template #label><span>{{ t('productStreams.typeTitle') }}</span></template>
          <v-radio v-for="kind in (['condition', 'selection'] as const)" :key="kind" :value="kind" class="mb-2">
            <template #label>
              <span><strong>{{ t(`productStreams.${kind}Title`) }}</strong><br><span class="text-body-medium">{{ t(`productStreams.${kind}Text`) }}</span></span>
            </template>
          </v-radio>
        </v-radio-group>
      </v-card-text>
    </v-card>

    <v-card class="mb-4">
      <v-card-title tag="h2" class="ma-0">{{ t('productStreams.settings') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="edit.name" :label="t('productStreams.name')" :hint="t('productStreams.nameHint')" persistent-hint maxlength="255" :readonly="readonly" :error-messages="nameErrors()" class="mb-2" />
        <v-alert v-if="stream && stream.sortingId === null" type="info" variant="tonal" density="compact" class="mb-2">{{ t('productStreams.oldSorting') }}</v-alert>
        <v-select v-model="edit.sortingId" :items="sortingItems" :label="t('productStreams.sorting')" :hint="t('productStreams.sortingHint')" persistent-hint :readonly="readonly" :error-messages="saver.fieldErrors('sortingId')" class="mb-2" />
        <v-textarea v-model="edit.description" :label="t('productStreams.description')" :hint="t('productStreams.descriptionHint')" persistent-hint rows="2" auto-grow maxlength="20000" :readonly="readonly" :error-messages="saver.fieldErrors('description')" />
      </v-card-text>
    </v-card>

    <v-row v-if="type === 'condition'">
      <v-col cols="12" lg="7">
        <v-card>
          <v-card-title tag="h2" class="ma-0">{{ t('productConditions.conditions') }}</v-card-title>
          <v-card-text>
            <ProductConditionEditor v-model="edit.conditions" v-model:unsupported="edit.unsupportedConditions" :options="options.conditions" :errors="errors" :readonly="readonly" />
          </v-card-text>
        </v-card>
      </v-col>
      <v-col cols="12" lg="5">
        <v-card>
          <v-card-title tag="h2" class="ma-0">{{ t('productStreams.preview') }}</v-card-title>
          <v-card-text>
            <StreamPreview :conditions="edit.conditions" :unsupported="edit.unsupportedConditions" :stream-id="stream?.id ?? null" :sorting-id="edit.sortingId" :options="options" />
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>
    <v-card v-else-if="stream">
      <v-card-title tag="h2" class="ma-0">{{ t('productStreams.productsTitle') }}</v-card-title>
      <v-card-text>
        <StreamProducts :key="stream.id" :stream-id="stream.id" :readonly="readonly" />
      </v-card-text>
    </v-card>

    <v-card v-if="options.attributes.fields.length > 0 || options.attributes.unsupported.length > 0" class="mt-4">
      <v-card-title tag="h2" class="ma-0">{{ t('productStreams.attributes') }}</v-card-title>
      <v-card-text>
        <AttributeForm
          v-model="edit.attributes"
          table="s_product_streams_attributes"
          :errors="attributeErrors"
          :translation="stream ? { type: 'product-stream', recordId: stream.id } : undefined"
          :readonly="readonly"
          @loaded="attributesLoaded"
        />
      </v-card-text>
    </v-card>
  </template>

  <DuplicateDialog :stream="copying" :unsaved="dirty" @close="copying = null" @done="copied" />
</template>
