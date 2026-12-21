<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Names of the configurator groups and options of the article for one shop (C3c10), as the translation of groups and
// options in the configurator of the Ext JS article module. Groups and options are shared by all articles, so the
// translation applies to every article using them; the card says so and shows the number of articles per group.
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { configuratorBody, configuratorState, type ConfiguratorEdit, type ConfiguratorTranslation, type TranslationField } from '../articleTranslations';
import { useSessionStore } from '../../../stores/session';
import { useTabSave } from './useTabSave';

const props = defineProps<{ articleId: number; shopId: number; changed: string | null; shopName: string; canSave: boolean }>();
const emit = defineEmits<{ saved: [changed: string | null]; reload: []; dirty: [dirty: boolean] }>();
const { t } = useI18n();
const session = useSessionStore();

const data = ref<ConfiguratorTranslation | null>(null);
const edit = ref<ConfiguratorEdit>({ groups: {}, options: {} });
const loadError = ref<string | null>(null);

const body = computed<ReturnType<typeof configuratorBody>>(() => (data.value ? configuratorBody(edit.value, data.value) : {}));
const dirty = computed(() => Object.keys(body.value).length > 0);
const editable = computed(() => props.canSave && (data.value?.canSave ?? false));

const { saving, conflict, message, save, fieldError, problemText } = useTabSave<ConfiguratorTranslation>(
  () => `/articles/${props.articleId}/translations/${props.shopId}/configurator`,
  () => props.changed,
  (result) => apply(result),
  (changed) => emit('saved', changed),
);

function apply(result: ConfiguratorTranslation): void {
  data.value = result;
  edit.value = configuratorState(result);
}

async function load(): Promise<void> {
  loadError.value = null;
  message.value = null;
  try {
    apply(await session.api().get<ConfiguratorTranslation>(`/articles/${props.articleId}/translations/${props.shopId}/configurator`));
  } catch (error) {
    loadError.value = problemText(error);
  }
}

function original(field: TranslationField): string {
  return field.original && field.original.trim() !== ''
    ? t('articleTranslations.translations.original', { text: field.original })
    : t('articleTranslations.translations.originalEmpty');
}

/** Index of a group or option in the request body, for the field errors of a 422 answer. */
function errorIndex(part: 'groups' | 'options', id: number): number {
  const rows: { id: number }[] = body.value[part] ?? [];
  return rows.findIndex((row) => row.id === id);
}

function groupError(id: number, name: 'name' | 'description'): string[] {
  const index = errorIndex('groups', id);
  return index < 0 ? [] : fieldError(`groups.${index}.values.${name}`, 'translations');
}

function optionError(id: number): string[] {
  const index = errorIndex('options', id);
  return index < 0 ? [] : fieldError(`options.${index}.values.name`, 'translations');
}

function submit(force = false): void {
  void save(body.value, force);
}

function reset(): void {
  if (data.value) {
    apply(data.value);
  }
  message.value = null;
}

watch(dirty, (value) => emit('dirty', value));
watch(() => props.shopId, () => void load());
onMounted(load);
</script>

<template>
  <section aria-labelledby="configurator-translations-title">
    <h3 id="configurator-translations-title" class="text-subtitle-1">{{ t('articleTranslations.translations.configurator') }}</h3>
    <v-alert type="info" variant="tonal" density="compact" class="mb-3">{{ t('articleTranslations.translations.configuratorShared') }}</v-alert>
    <v-alert v-if="loadError" type="warning" variant="tonal" density="compact" class="mb-2">{{ t('articleTabs.common.loadFailed') }} {{ loadError }}</v-alert>
    <template v-else-if="data">
      <p v-if="data.groups.length === 0" class="text-body-2">{{ t('articleTranslations.translations.configuratorEmpty') }}</p>
      <template v-else>
        <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-2" role="status">
          {{ message.type === 'success' ? t('articleTranslations.translations.configuratorSaved') : message.text }}
        </v-alert>
        <v-alert v-if="conflict" type="warning" variant="tonal" density="compact" class="mb-2">
          {{ t('articleTabs.common.conflict') }}
          <div class="mt-2 d-flex ga-2">
            <v-btn size="small" variant="tonal" @click="emit('reload')">{{ t('articleTabs.common.reload') }}</v-btn>
            <v-btn size="small" variant="tonal" @click="submit(true)">{{ t('articleTabs.common.overwrite') }}</v-btn>
          </div>
        </v-alert>
        <v-form :readonly="!editable" @submit.prevent>
          <fieldset v-for="group in data.groups" :key="group.id" class="group mb-4">
            <legend class="text-subtitle-2 px-1">
              {{ group.fields.name.original }}
              <span class="text-caption">({{ t('articleTranslations.translations.configuratorArticles', { count: group.articles }) }})</span>
            </legend>
            <v-text-field
              v-model="edit.groups[group.id]!.name"
              :label="t('articleTranslations.translations.groupName')"
              :hint="original(group.fields.name)"
              persistent-hint
              maxlength="255"
              class="mb-3"
              :error-messages="groupError(group.id, 'name')"
            />
            <v-textarea
              v-model="edit.groups[group.id]!.description"
              :label="t('articleTranslations.translations.groupDescription')"
              :hint="original(group.fields.description)"
              persistent-hint
              maxlength="65535"
              rows="2"
              auto-grow
              class="mb-3"
              :error-messages="groupError(group.id, 'description')"
            />
            <v-table v-if="group.options.length > 0" density="compact">
              <caption class="d-sr-only">{{ t('articleTranslations.translations.optionsTable', { group: group.fields.name.original ?? '', shop: shopName }) }}</caption>
              <thead>
                <tr>
                  <th scope="col">{{ t('articleTranslations.translations.option') }}</th>
                  <th scope="col">{{ t('articleTranslations.translations.translation') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="option in group.options" :key="option.id">
                  <th scope="row" class="font-weight-regular">{{ option.fields.name.original }}</th>
                  <td>
                    <v-text-field
                      v-model="edit.options[option.id]"
                      :aria-label="t('articleTranslations.translations.optionLabel', { option: option.fields.name.original ?? '' })"
                      density="compact"
                      maxlength="255"
                      hide-details="auto"
                      :error-messages="optionError(option.id)"
                    />
                  </td>
                </tr>
              </tbody>
            </v-table>
          </fieldset>
        </v-form>
        <div v-if="editable" class="d-flex ga-2 mt-2 align-center">
          <v-btn color="primary" :loading="saving" :disabled="!dirty" @click="submit()">{{ t('articleTranslations.translations.saveConfigurator') }}</v-btn>
          <v-btn variant="text" :disabled="!dirty || saving" @click="reset">{{ t('articleTabs.common.reset') }}</v-btn>
          <span v-if="dirty" class="text-caption">{{ t('articleTabs.common.unsaved') }}</span>
        </div>
      </template>
    </template>
    <v-progress-linear v-else indeterminate :aria-label="t('articleTranslations.translations.configurator')" />
  </section>
</template>

<style scoped>
.group {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  padding: 8px 12px 12px;
}
</style>
