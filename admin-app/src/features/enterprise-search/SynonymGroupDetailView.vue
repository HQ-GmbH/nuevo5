<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Synonym group of the HQ Enterprise Search (bundled plugin, preview): name, shop, validity, synonyms (one per line),
// redirect, shopping world, product stream and banners of the result page and of the ajax search, as in the Ext JS
// module. The server checks every value; synonym errors name the line.
import { computed, defineAsyncComponent, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import {
  emptySynonymGroup,
  problemKey,
  SEARCH_API,
  synonymErrorField,
  synonymErrorLine,
  synonymGroupInput,
  synonymsFromText,
  type SearchOptions,
  type SynonymGroup,
  type SynonymGroupInput,
} from './enterpriseSearch';
import { fromDateTimeInput, toDateTimeInput } from '../../forms';
import ShellLayout from '../../layouts/ShellLayout.vue';
import { useSessionStore } from '../../stores/session';

// loaded on demand: the editor (Tiptap/ProseMirror) is only needed for the HTML texts
const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

const props = defineProps<{ id?: string }>();
const { t, te } = useI18n();
const router = useRouter();
const session = useSessionStore();

const options = ref<SearchOptions | null>(null);
const group = ref<SynonymGroup | null>(null);
const edit = ref<SynonymGroupInput | null>(null);
const synonymText = ref('');
const errors = ref<Array<{ field: string; code: string }>>([]);
const loadError = ref<string | null>(null);
const saving = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);

const creating = computed(() => props.id === undefined);
const canSave = computed(() => (creating.value ? options.value?.privileges.create : options.value?.privileges.update) === true);
const shopItems = computed(() => (options.value?.shops ?? []).map((shop) => ({ title: shop.name, value: shop.id })));
const emotionItems = computed(() => [
  { title: t('hqSearch.none'), value: null as number | null },
  ...(options.value?.emotions ?? []).map((emotion) => ({ title: emotion.name, value: emotion.id as number | null })),
]);
const streamItems = computed(() => [
  { title: t('hqSearch.none'), value: null as number | null },
  ...(options.value?.productStreams ?? []).map((stream) => ({ title: stream.name, value: stream.id as number | null })),
]);
const title = computed(() => (creating.value ? t('hqSearch.synonyms.newTitle') : t('hqSearch.synonyms.editTitle', { name: group.value?.groupName ?? '' })));

/** Messages of a field; synonym errors ("synonyms.3") are collected at the text area with their line. */
function errorText(field: string): string[] {
  return errors.value
    .filter((error) => synonymErrorField(error.field) === field)
    .map((error) => {
      const line = synonymErrorLine(error.field);
      if (line !== null) {
        return ['characters', 'duplicate'].includes(error.code)
          ? t(`hqSearch.fieldError.${error.code}`, { line })
          : t('hqSearch.fieldError.synonymLine', { line });
      }
      if (field === 'synonyms' && error.code === 'max') {
        return t('hqSearch.fieldError.tooMany');
      }
      return te(`hqSearch.fieldError.${error.code}`) ? t(`hqSearch.fieldError.${error.code}`) : t('hqSearch.fieldError.type');
    });
}

function apply(data: SynonymGroup): void {
  group.value = data;
  edit.value = synonymGroupInput(data);
  synonymText.value = data.synonyms.map((synonym) => synonym.name).join('\n');
  errors.value = [];
}

function setDate(field: 'normalSearchValidFrom' | 'normalSearchValidTo', input: string): void {
  if (edit.value) {
    edit.value = { ...edit.value, [field]: fromDateTimeInput(input) };
  }
}

async function save(): Promise<void> {
  if (!edit.value) {
    return;
  }
  saving.value = true;
  message.value = null;
  errors.value = [];
  const body: SynonymGroupInput = { ...edit.value, groupName: edit.value.groupName.trim(), synonyms: synonymsFromText(synonymText.value) };
  try {
    if (creating.value) {
      const created = await session.api().post<SynonymGroup>(`${SEARCH_API}/synonym-groups`, body);
      await router.replace({ name: 'hq-synonym-group', params: { id: String(created.id) } });
      apply(created);
      message.value = { type: 'success', text: t('hqSearch.synonyms.created') };
    } else {
      apply(await session.api().put<SynonymGroup>(`${SEARCH_API}/synonym-groups/${props.id}`, body));
      message.value = { type: 'success', text: t('hqSearch.saved') };
    }
  } catch (e) {
    if (e instanceof ApiError && e.problem.status === 422) {
      errors.value = e.problem.errors ?? [];
      message.value = { type: 'error', text: t('hqSearch.error.invalid') };
    } else {
      message.value = { type: 'error', text: t(`hqSearch.error.${problemKey(e)}`) };
    }
  } finally {
    saving.value = false;
  }
}

onMounted(async () => {
  try {
    options.value = await session.api().get<SearchOptions>(`${SEARCH_API}/options`);
    if (creating.value) {
      edit.value = emptySynonymGroup(options.value.shops[0]?.id ?? 1);
    } else {
      apply(await session.api().get<SynonymGroup>(`${SEARCH_API}/synonym-groups/${props.id}`));
    }
  } catch (e) {
    loadError.value = e instanceof ApiError && e.problem.status === 404 && options.value !== null ? t('hqSearch.synonyms.notFound') : t(`hqSearch.error.${problemKey(e)}`);
  }
});
</script>

<template>
  <ShellLayout>
    <p class="mb-2"><router-link :to="{ name: 'hq-enterprise-search', query: { tab: 'synonyms' } }">{{ t('hqSearch.back') }}</router-link></p>
    <h1 class="text-h4 mb-4">{{ title }} <v-chip size="small" color="primary" variant="tonal">{{ t('hqSearch.badge') }}</v-chip></h1>

    <v-alert v-if="loadError" type="warning" variant="tonal" role="alert">{{ loadError }}</v-alert>
    <v-progress-linear v-else-if="!edit" indeterminate />
    <form v-else @submit.prevent="save">
      <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-4" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>

      <v-card :title="t('hqSearch.synonyms.sectionGeneral')" class="mb-4">
        <v-card-text>
          <v-text-field v-model="edit.groupName" :label="`${t('hqSearch.synonyms.groupName')} *`" maxlength="255" :readonly="!canSave" :error-messages="errorText('groupName')" />
          <v-select v-model="edit.shopId" :items="shopItems" :label="`${t('hqSearch.shop')} *`" :readonly="!canSave" :error-messages="errorText('shopId')" />
          <v-checkbox v-model="edit.active" :label="t('hqSearch.synonyms.active')" :readonly="!canSave" :error-messages="errorText('active')" />
          <div class="d-flex flex-wrap ga-4">
            <v-text-field
              :model-value="toDateTimeInput(edit.normalSearchValidFrom)"
              type="datetime-local"
              step="1"
              :label="t('hqSearch.synonyms.validFrom')"
              :readonly="!canSave"
              :error-messages="errorText('normalSearchValidFrom')"
              class="date"
              @update:model-value="setDate('normalSearchValidFrom', $event)"
            />
            <v-text-field
              :model-value="toDateTimeInput(edit.normalSearchValidTo)"
              type="datetime-local"
              step="1"
              :label="t('hqSearch.synonyms.validTo')"
              :readonly="!canSave"
              :error-messages="errorText('normalSearchValidTo')"
              class="date"
              @update:model-value="setDate('normalSearchValidTo', $event)"
            />
          </div>
          <v-textarea
            v-model="synonymText"
            :label="t('hqSearch.synonyms.synonyms')"
            :hint="`${t('hqSearch.synonyms.synonymsHint')} ${t('hqSearch.reindexNote')}`"
            persistent-hint
            rows="8"
            auto-grow
            :readonly="!canSave"
            :error-messages="errorText('synonyms')"
          />
        </v-card-text>
      </v-card>

      <v-card :title="t('hqSearch.synonyms.sectionNormal')" class="mb-4">
        <v-card-text>
          <v-text-field
            v-model="edit.normalSearchRedirectUrl"
            :label="t('hqSearch.synonyms.redirectUrl')"
            :hint="t('hqSearch.synonyms.redirectHint')"
            persistent-hint
            maxlength="255"
            :readonly="!canSave"
            :error-messages="errorText('normalSearchRedirectUrl')"
            class="mb-2"
          />
          <v-select v-model="edit.normalSearchEmotionId" :items="emotionItems" :label="t('hqSearch.synonyms.emotion')" :readonly="!canSave" :error-messages="errorText('normalSearchEmotionId')" />
          <v-select v-model="edit.normalSearchProductStreamId" :items="streamItems" :label="t('hqSearch.synonyms.productStream')" :readonly="!canSave" :error-messages="errorText('normalSearchProductStreamId')" />
          <v-text-field v-model="edit.normalSearchBanner" :label="t('hqSearch.synonyms.banner')" maxlength="255" :readonly="!canSave" :error-messages="errorText('normalSearchBanner')" />
          <v-text-field v-model="edit.normalSearchLink" :label="t('hqSearch.synonyms.link')" maxlength="255" :readonly="!canSave" :error-messages="errorText('normalSearchLink')" />
          <HtmlEditor v-model="edit.normalSearchHeader" :label="t('hqSearch.synonyms.header')" :maxlength="65535" :disabled="!canSave" :error-messages="errorText('normalSearchHeader')" />
          <HtmlEditor v-model="edit.normalSearchDescription" :label="t('hqSearch.synonyms.description')" :maxlength="65535" :disabled="!canSave" :error-messages="errorText('normalSearchDescription')" />
        </v-card-text>
      </v-card>

      <v-card :title="t('hqSearch.synonyms.sectionAjax')" class="mb-4">
        <v-card-text>
          <v-text-field v-model="edit.ajaxSearchBanner" :label="t('hqSearch.synonyms.banner')" maxlength="255" :readonly="!canSave" :error-messages="errorText('ajaxSearchBanner')" />
          <v-text-field v-model="edit.ajaxSearchLink" :label="t('hqSearch.synonyms.link')" maxlength="255" :readonly="!canSave" :error-messages="errorText('ajaxSearchLink')" />
          <HtmlEditor v-model="edit.ajaxSearchHeader" :label="t('hqSearch.synonyms.header')" :maxlength="65535" :disabled="!canSave" :error-messages="errorText('ajaxSearchHeader')" />
          <HtmlEditor v-model="edit.ajaxSearchDescription" :label="t('hqSearch.synonyms.description')" :maxlength="65535" :disabled="!canSave" :error-messages="errorText('ajaxSearchDescription')" />
        </v-card-text>
      </v-card>

      <div class="d-flex ga-2">
        <v-btn v-if="canSave" type="submit" color="primary" :loading="saving">{{ t('hqSearch.save') }}</v-btn>
        <v-btn :to="{ name: 'hq-enterprise-search', query: { tab: 'synonyms' } }" variant="text">{{ t('hqSearch.cancel') }}</v-btn>
      </div>
    </form>
  </ShellLayout>
</template>

<style scoped>
.date {
  min-width: 240px;
  max-width: 320px;
}
</style>
