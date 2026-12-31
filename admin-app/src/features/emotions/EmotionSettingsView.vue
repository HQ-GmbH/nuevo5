<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Settings of a shopping world or landing page (docs/backend/emotions.md). Only what someone changed is sent; layout and
// columns belong to the designer, because they move elements.
import { mdiContentCopy, mdiDeleteOutline, mdiOpenInNew } from '@mdi/js';
import { computed, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { Emotion, EmotionFormOptions, EmotionPreview, SavedEmotion } from '../../api/types/emotions';
import AttributeForm from '../../components/AttributeForm.vue';
import EntityField from '../../components/EntityField.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useErrorReset } from '../../composables/useErrorReset';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { focusFirstError, focusHeading } from '../../focus';
import { formatNumber } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import PreviewButton from '../emotion-preview/PreviewButton.vue';
import { usePagePreview } from '../emotion-preview/usePagePreview';
import EmotionCopyDialog from './EmotionCopyDialog.vue';
import EmotionDelete from './EmotionDelete.vue';
import EmotionPages from './EmotionPages.vue';
import { deviceText, rebase, type SettingsBody, settingsBody, type SettingsEdit, settingsState, timeProblems } from './emotions';
import { hintTexts } from './hints';
import { pageSubtitle } from './pageHead';
import { loadOtherChange, type OtherChange, otherChangeTitle } from './otherChange';
import PeriodField from './PeriodField.vue';
import StreamListEmpty from './StreamListEmpty.vue';
import { useSavedNote } from './useSavedNote';
import { useSettingErrors } from './useSettingErrors';

const props = defineProps<{ id: string }>();
const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();

const data = shallowRef<Emotion | null>(null);
const edit = ref<SettingsEdit | null>(null);
const options = shallowRef<EmotionFormOptions | null>(null);
const loading = ref(false);
const loadError = ref<string | null>(null);
const actionError = ref<string | null>(null);
const removed = ref(false);

const readonly = computed(() => !session.can('emotion', 'update'));
const classicModule = computed(() => findMenuItemByController(session.menu, 'Emotion'));
const body = computed<SettingsBody>(() => (data.value === null || edit.value === null ? {} : settingsBody(data.value, edit.value)));
const dirty = computed(() => Object.keys(body.value).length > 0);
useUnsavedChanges(() => dirty.value && !removed.value);

function apply(answer: Emotion): void {
  data.value = answer;
  edit.value = settingsState(answer);
}

// Saving

const otherChange = shallowRef<OtherChange | null>(null);
/** The form as it was sent: what is typed during the request stays */
let sent: SettingsEdit | null = null;
const { saving, conflict, errors, message, save, clear } = useSave<SettingsBody, SavedEmotion>({
  path: () => `/emotions/${props.id}`,
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    if (answer.id !== Number(props.id)) {
      // the page shows another shopping world by now
      return;
    }
    const typed = edit.value;
    data.value = answer;
    edit.value = sent === null || typed === null ? settingsState(answer) : rebase(sent, typed, settingsState(answer));
  },
});
const texts = useSettingErrors(errors);
const missingDates = ref<string[]>([]);
const attributeErrors = computed(() => Object.fromEntries(errors.value.filter(({ field }) => field.startsWith('attributes.')).map(({ field, code }) => [field.slice('attributes.'.length), code])));

const SETTINGS = ['name', 'position', 'active', 'landingPage', 'listingVisibility', 'showListing', 'seoTitle', 'seoDescription', 'seoKeywords', 'validFrom', 'validTo', 'customerStreamIds', 'replacementIds', 'devices', 'templateId', 'fullscreen'] as const;
/** What is wrong here depends on the kind of page as well */
const PLACES = ['categoryIds', 'shopIds', 'parentId'] as const;
useErrorReset({
  ...Object.fromEntries(SETTINGS.map((name) => [name, () => edit.value?.[name]])),
  ...Object.fromEntries(PLACES.map((name) => [name, () => [edit.value?.[name], edit.value?.landingPage]])),
}, { errors, message }, 'settings');
useErrorReset({ attributes: () => edit.value?.attributes }, { errors, message });
watch(() => (edit.value === null ? [] : timeProblems(edit.value)), (left) => {
  const before = missingDates.value;
  missingDates.value = before.filter((name) => (left as string[]).includes(name));
  if (before.length > 0 && missingDates.value.length === 0) {
    message.value = null;
  }
});

/** The form, whose first field with an error gets the focus */
const form = ref<{ $el: HTMLElement } | null>(null);
/** Place of the messages; saving is possible from every place of the long page */
const messages = ref<HTMLElement | null>(null);
const note = useSavedNote(messages);
const { open: noteOpen, text: noteText } = note;
const hints = computed(() => hintTexts(data.value?.warnings?.filter(({ code }) => code !== 'stream_list_empty'), t));

async function submit(force = false): Promise<void> {
  if (edit.value === null || data.value === null || saving.value) {
    return;
  }
  note.close();
  actionError.value = null;
  missingDates.value = timeProblems(edit.value);
  if (missingDates.value.length > 0) {
    clear();
    message.value = { type: 'error', text: t('save.invalid') };
  } else {
    sent = JSON.parse(JSON.stringify(edit.value)) as SettingsEdit;
    const { id } = props;
    const saved = await save(body.value, force);
    if (id !== props.id) {
      // the message belongs to the page that was left
      clear();
      return;
    }
    if (saved) {
      await note.show([message.value?.text ?? '', ...hintTexts(data.value.warnings, t)].join(' '));
      return;
    }
    if (conflict.value) {
      const change = await loadOtherChange(session.api(), data.value);
      if (id !== props.id) {
        return;
      }
      otherChange.value = change;
    }
  }
  await showRefusal();
}
async function showRefusal(): Promise<void> {
  messages.value?.scrollIntoView({ block: 'nearest' });
  await focusFirstError(() => form.value?.$el ?? null);
}

const send = usePagePreview(() => props.id, () => {
  missingDates.value = edit.value === null ? [] : timeProblems(edit.value);
  if (missingDates.value.length > 0) {
    clear();
    message.value = { type: 'error', text: t('emotionPreview.refused') };
    return null;
  }
  return body.value;
}, { errors, message });
async function preview(): Promise<EmotionPreview | null> {
  note.close();
  actionError.value = null;
  const answer = await send();
  if (answer === null) {
    await showRefusal();
  }
  return answer;
}

/** An answer to something that is saved on its own; other input stays. */
function takeOver(answer: Emotion): void {
  if (data.value !== null && edit.value !== null) {
    edit.value = rebase(settingsState(data.value), edit.value, settingsState(answer));
  }
  data.value = answer;
}

// Loading

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  actionError.value = null;
  clear();
  note.close();
  missingDates.value = [];
  data.value = null;
  edit.value = null;
  loading.value = true;
  try {
    const [emotion, choices] = await Promise.all([session.api().get<Emotion>(`/emotions/${id}`), options.value ?? session.api().get<EmotionFormOptions>('/emotions/form-options')]);
    if (id === props.id) {
      options.value = choices;
      apply(emotion);
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (id === props.id) {
      loadError.value = t(error.status === 403 ? 'emotionHints.forbidden' : problemKey(error.problem));
    }
  } finally {
    if (id === props.id) {
      loading.value = false;
    }
  }
}
/** The button that asked for it is gone afterwards, or belongs to the page that was left, e.g. after copying */
async function reload(): Promise<void> {
  await load();
  await focusHeading();
}
watch(() => props.id, (_id, before) => void (before === undefined ? load() : reload()), { immediate: true });

// Choices

const isChild = computed(() => edit.value?.landingPage === true && edit.value.parentId !== null);
const subtitle = computed(() => (data.value === null ? undefined : pageSubtitle(data.value, t)));

const visibilities = computed(() => {
  const known = options.value?.listingVisibilities ?? [];
  const stored = edit.value?.listingVisibility ?? '';

  return (known.includes(stored) ? known : [...known, stored]).map((value) => ({ value, title: te(`emotions.visibility.${value}`) ? t(`emotions.visibility.${value}`) : value }));
});
/** The server switches it on as well: otherwise the shop would show neither the articles nor the shopping world */
function chooseVisibility(value: string): void {
  if (edit.value !== null) {
    edit.value.listingVisibility = value;
    edit.value.showListing ||= value === 'only_listing';
  }
}
const listingForced = computed(() => edit.value?.listingVisibility === 'only_listing' && edit.value.showListing);

const templates = computed(() => {
  const known: Array<{ value: number | null; title: string }> = (options.value?.templates ?? []).map(({ id, name }) => ({ value: id, title: name }));
  const stored = data.value?.settings.templateId ?? null;

  return known.some(({ value }) => value === stored) ? known : [...known, { value: stored, title: stored === null ? t('emotions.settings.templateNone') : t('emotions.settings.templateMissing', { id: stored }) }];
});

const devices = computed(() => (options.value?.devices ?? []).map(({ id, minWidth }, index, all) => {
  const device = t(`emotions.device.${id}`);
  const from = formatNumber(minWidth, undefined, locale.value);
  const wider = all[index - 1]?.minWidth;
  const to = wider === undefined ? '' : formatNumber(wider - 1, undefined, locale.value);

  return { id, text: wider === undefined ? t('emotions.deviceWidth.from', { device, from }) : t(minWidth === 0 ? 'emotions.deviceWidth.until' : 'emotions.deviceWidth.between', { device, from, to }) };
}));

const gridText = computed(() => {
  const { mode, cols, cellSpacing, cellHeight } = data.value?.settings ?? { mode: '', cols: 0, cellSpacing: 0, cellHeight: 0 };

  return t('emotions.settings.gridValue', { mode: te(`emotions.mode.${mode}`) ? t(`emotions.mode.${mode}`) : mode, cols, spacing: cellSpacing, height: cellHeight });
});

function clearPeriod(): void {
  if (edit.value !== null) {
    edit.value.validFrom = { date: '', time: '' };
    edit.value.validTo = { date: '', time: '' };
  }
}
const hasPeriod = computed(() => edit.value !== null && [edit.value.validFrom, edit.value.validTo].some(({ date, time }) => date !== '' || time !== ''));
const timeErrors = (name: 'validFrom' | 'validTo'): string[] => (missingDates.value.includes(name) ? [t('emotions.error.date')] : texts(name));

// Copying and deleting

const copying = ref(false);
async function copied([copy]: SavedEmotion[]): Promise<void> {
  if (copy) {
    await router.push({ name: 'emotion-settings', params: { id: String(copy.id) } });
  }
}

const removal = ref<InstanceType<typeof EmotionDelete> | null>(null);
function remove(): void {
  if (data.value !== null) {
    actionError.value = null;
    removal.value?.remove({ id: data.value.id, name: data.value.settings.name, active: data.value.settings.active, elements: data.value.elements.length });
  }
}
function deleted(): void {
  removed.value = true;
  void router.push({ name: 'emotions' });
}
/** Saved at once, as the button says; other input stays unsaved. */
async function deactivate(): Promise<void> {
  if (data.value === null || saving.value) {
    return;
  }
  clear();
  saving.value = true;
  const { id } = props;
  try {
    const answer = await session.api().put<SavedEmotion>(`/emotions/${data.value.id}`, { changed: data.value.changed, settings: { active: false } });
    if (id !== props.id) {
      return;
    }
    takeOver(answer);
    if (edit.value !== null) {
      edit.value.active = false;
    }
    message.value = { type: 'success', text: t('emotions.row.switchedOff', { name: answer.settings.name }) };
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (id !== props.id) {
      return;
    }
    if (error.problem.code === 'changed') {
      actionError.value = t('emotionHints.everybody.conflict');
    } else {
      actionError.value = t(problemKey(error.problem));
    }
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <PageHeader :title="data?.settings.name || t('emotions.settings.title')" :subtitle="subtitle" :part="data ? t('emotionHints.pages.settings') : undefined" preview :preview-label="t('page.newView')" :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'emotions' }">{{ t('emotions.settings.all') }}</v-btn>
      <template v-if="data && edit">
        <PreviewButton v-if="!readonly" :id="data.id" :key="data.id" :name="data.settings.name" :changed="dirty" :devices="edit.devices" :streams="edit.customerStreamIds.length > 0" :create="preview" :disabled="saving" />
        <v-btn v-if="session.can('emotion', 'create')" variant="text" :prepend-icon="mdiContentCopy" :disabled="dirty" :title="dirty ? t('emotions.settings.saveFirst') : undefined" @click="copying = true">{{ t('emotions.copyAction') }}</v-btn>
        <TranslationButton type="emotion" :record-id="data.id" />
        <v-btn v-if="session.can('emotion', 'delete')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" @click="remove">{{ t('emotions.delete') }}</v-btn>
        <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty" @click="submit()">{{ t('emotions.settings.save') }}</v-btn>
      </template>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('emotions.settings.loading')" />

  <template v-if="data && edit">
    <EmotionPages :id="data.id" current="settings" />
    <div ref="messages" class="messages">
      <v-alert v-if="actionError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ actionError }}</v-alert>
      <SaveMessages :message="message" :conflict="conflict" :conflict-title="otherChangeTitle(otherChange, t, locale)" @reload="reload" @force="submit(true)" />
      <StreamListEmpty :key="data.id" :emotion="data" :unsaved="dirty" :disabled="saving || conflict" @saved="takeOver" />
      <v-alert v-if="hints.length > 0" type="warning" variant="tonal" density="compact" class="mb-3" :title="t('emotionHints.title')">
        <ul class="ps-5">
          <li v-for="hint in hints" :key="hint">{{ hint }}</li>
        </ul>
      </v-alert>
      <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-3">{{ t('emotions.settings.readonly') }}</v-alert>
    </div>

    <v-form ref="form" :readonly="readonly" class="cards" @submit.prevent>
      <v-card tag="section">
        <v-card-title tag="h2">{{ t('emotions.settings.general') }}</v-card-title>
        <v-card-text>
          <v-text-field v-model="edit.name" :label="t('emotions.settings.name')" :hint="t(edit.landingPage && !isChild ? 'emotions.settings.nameHintLandingPage' : 'emotions.settings.nameHint')" persistent-hint required aria-required="true" maxlength="255" class="mb-3" :error-messages="texts('name')" />
          <v-text-field v-model="edit.position" type="number" min="1" step="1" :label="t('emotions.settings.position')" :hint="t('emotions.settings.positionHint')" persistent-hint class="mb-3" :error-messages="texts('position').length > 0 ? [t('emotions.error.position')] : []" />
          <v-switch v-model="edit.active" color="primary" :label="t('emotions.settings.active')" :readonly="readonly" hide-details="auto" :error-messages="texts('active')" />
        </v-card-text>
      </v-card>

      <v-card tag="section">
        <v-card-title tag="h2">{{ t('emotions.settings.place') }}</v-card-title>
        <v-card-text>
          <v-radio-group v-model="edit.landingPage" :label="t('emotions.settings.kind')" hide-details="auto" class="mb-3" :readonly="readonly" :error-messages="texts('landingPage')">
            <v-radio :value="false" :label="t('emotions.new.category')" />
            <v-radio :value="true" :label="t('emotions.new.landingPage')" />
          </v-radio-group>
          <template v-if="!edit.landingPage">
            <EntityField v-model="edit.categoryIds" type="category" multiple :label="t('emotions.settings.categories')" :hint="t('emotions.settings.categoriesHint')" :readonly="readonly" class="mb-4" :error-messages="texts('categoryIds')" />
            <v-select :model-value="edit.listingVisibility" :items="visibilities" :label="t('emotions.settings.visibility')" class="mb-1" :readonly="readonly" :error-messages="texts('listingVisibility')" @update:model-value="chooseVisibility" />
            <v-checkbox v-model="edit.showListing" :label="t('emotions.settings.showListing')" :hint="t(listingForced ? 'emotions.settings.showListingForced' : 'emotions.settings.showListingHint')" persistent-hint class="mb-4" :readonly="readonly || listingForced" :error-messages="texts('showListing')" />
            <ShopSelect v-model="edit.shopIds" multiple :label="t('emotions.settings.shops')" :hint="t('emotions.settings.shopsAll')" :readonly="readonly" :error-messages="texts('shopIds')" />
          </template>
          <template v-else>
            <EntityField v-model="edit.parentId" type="emotion" :filter="{ master: true }" :label="t('emotions.settings.parent')" :hint="t(data.children.length > 0 ? 'emotions.settings.parentLocked' : 'emotions.settings.parentHint')" :readonly="readonly || data.children.length > 0" class="mb-3" :error-messages="texts('parentId')" />
            <v-alert v-if="isChild" type="info" variant="tonal" density="compact" class="mb-3">
              {{ t('emotions.settings.childText') }}
              <router-link :to="{ name: 'emotion-settings', params: { id: String(edit.parentId) } }">{{ t('emotions.settings.toParent') }}</router-link>
            </v-alert>
            <ShopSelect v-model="edit.shopIds" multiple :label="t('emotions.settings.shops')" :hint="isChild ? undefined : t('emotions.settings.shopsLandingPage')" :readonly="readonly" :error-messages="texts('shopIds')" />
            <h3 class="mt-4 mb-1">{{ t('emotions.settings.addresses') }}</h3>
            <ul v-if="data.addresses.length > 0" class="ps-5">
              <li v-for="address in data.addresses" :key="address.shopId">
                {{ address.shop }}: <a :href="address.url" target="_blank" rel="noopener noreferrer">{{ address.url }}<v-icon :icon="mdiOpenInNew" size="14" class="ms-1" aria-hidden="true" /><span class="d-sr-only">{{ t('emotions.settings.newWindow') }}</span></a>
              </li>
            </ul>
            <p v-else class="mb-0">{{ t('emotions.settings.noAddresses') }}</p>
          </template>
        </v-card-text>
      </v-card>

      <v-card v-if="edit.landingPage" tag="section">
        <v-card-title tag="h2">{{ t('emotions.settings.seo') }}</v-card-title>
        <v-card-text>
          <v-text-field v-model="edit.seoTitle" :label="t('emotions.settings.seoTitle')" maxlength="255" class="mb-1" :error-messages="texts('seoTitle')" />
          <v-textarea v-model="edit.seoDescription" :label="t('emotions.settings.seoDescription')" :hint="t('emotions.settings.seoDescriptionHint')" persistent-hint :counter="150" rows="2" auto-grow class="mb-3" :error-messages="texts('seoDescription')" />
          <v-text-field v-model="edit.seoKeywords" :label="t('emotions.settings.seoKeywords')" :hint="t('emotions.settings.seoKeywordsHint')" persistent-hint :error-messages="texts('seoKeywords')" />
        </v-card-text>
      </v-card>

      <v-card tag="section">
        <v-card-title tag="h2">{{ t('emotions.settings.time') }}</v-card-title>
        <v-card-text>
          <PeriodField v-model="edit.validFrom" :label="t('emotions.settings.from')" :readonly="readonly" :error-messages="timeErrors('validFrom')" class="mb-3" />
          <PeriodField v-model="edit.validTo" :label="t('emotions.settings.until')" :readonly="readonly" :error-messages="timeErrors('validTo')" class="mb-3" />
          <p class="text-body-2 text-medium-emphasis mb-2">{{ t('emotions.settings.timeHint') }}</p>
          <p v-if="hasPeriod && !edit.active" class="mb-2">{{ t('emotions.settings.timeInactive') }}</p>
          <v-btn v-if="hasPeriod && !readonly" variant="outlined" size="small" @click="clearPeriod">{{ t('emotions.settings.timeClear') }}</v-btn>
        </v-card-text>
      </v-card>

      <v-card tag="section">
        <v-card-title tag="h2">{{ t('emotions.settings.audience') }}</v-card-title>
        <v-card-text>
          <p v-if="edit.landingPage" class="mb-0">{{ t('emotions.settings.audienceLandingPage') }}</p>
          <template v-else>
            <EntityField v-model="edit.customerStreamIds" type="customer-stream" multiple :label="t('emotions.settings.streams')" :hint="t('emotions.settings.streamsHint')" :readonly="readonly" class="mb-4" :error-messages="texts('customerStreamIds')" />
            <EntityField v-model="edit.replacementIds" type="emotion" :filter="{ landingPage: false }" multiple :label="t('emotions.settings.replacement')" :hint="t('emotions.settings.replacementHint')" :readonly="readonly" :error-messages="texts('replacementIds')" />
          </template>
        </v-card-text>
      </v-card>

      <v-card v-if="data.children.length > 0" tag="section">
        <v-card-title tag="h2">{{ t('emotions.settings.children') }}</v-card-title>
        <v-table density="compact">
          <thead>
            <tr><th scope="col">{{ t('emotions.column.name') }}</th><th scope="col">{{ t('emotions.column.devices') }}</th><th scope="col">{{ t('emotions.column.state') }}</th></tr>
          </thead>
          <tbody>
            <tr v-for="child in data.children" :key="child.id">
              <td><router-link :to="{ name: 'emotion-settings', params: { id: String(child.id) } }">{{ child.name }}</router-link></td>
              <td>{{ deviceText(child.devices, t) }}</td>
              <td>{{ t(child.active ? 'emotions.state.active' : 'emotions.state.inactive') }}</td>
            </tr>
          </tbody>
        </v-table>
      </v-card>

      <v-card tag="section">
        <v-card-title tag="h2">{{ t('emotions.settings.layout') }}</v-card-title>
        <v-card-text>
          <fieldset class="devices mb-3">
            <legend class="font-weight-medium">{{ t('emotions.settings.devices') }}</legend>
            <v-checkbox v-for="(device, index) in devices" :key="device.id" v-model="edit.devices" :value="device.id" :label="device.text" density="compact" :readonly="readonly" :hide-details="index < devices.length - 1 || texts('devices').length === 0" :error-messages="texts('devices')" />
          </fieldset>
          <v-select v-model="edit.templateId" :items="templates" :label="t('emotions.settings.template')" :hint="t('emotions.settings.templateHint')" persistent-hint :readonly="readonly" :error-messages="texts('templateId')" />
          <p class="mt-1 mb-2"><router-link :to="{ name: 'emotion-templates' }">{{ t('emotions.settings.manageTemplates') }}</router-link></p>
          <v-checkbox v-model="edit.fullscreen" :label="t('emotions.settings.fullscreen')" :readonly="readonly" hide-details="auto" :error-messages="texts('fullscreen')" />
          <h3 class="mt-3 mb-1">{{ t('emotions.settings.grid') }}</h3>
          <p class="mb-1">{{ gridText }}</p>
          <p class="text-body-2 text-medium-emphasis mb-1">{{ t('emotions.settings.gridText') }}</p>
          <router-link :to="{ name: 'emotion-designer', params: { id: String(data.id) } }">{{ t('emotions.settings.toDesigner') }}</router-link>
        </v-card-text>
      </v-card>

      <v-card tag="section">
        <v-card-title tag="h2">{{ t('emotions.settings.attributes') }}</v-card-title>
        <v-card-text>
          <AttributeForm v-model="edit.attributes" table="s_emotion_attributes" :errors="attributeErrors" :translation="{ type: 'emotion', recordId: data.id }" :readonly="readonly" />
          <router-link v-if="session.can('attributes', 'read')" :to="{ name: 'free-text-fields', params: { table: 's_emotion_attributes' } }">{{ t('emotions.settings.manageAttributes') }}</router-link>
        </v-card-text>
      </v-card>
    </v-form>

    <EmotionCopyDialog v-model:open="copying" :items="[{ id: data.id, name: data.settings.name, landingPage: data.settings.landingPage }]" @copied="copied" />
  </template>
  <EmotionDelete ref="removal" @deleted="deleted" @deactivate="deactivate" @failed="(text: string) => { actionError = text; }" />
  <v-snackbar v-model="noteOpen" class="settings-note" :timeout="8000" location="bottom right">{{ noteText }}</v-snackbar>
</template>

<style scoped>
.cards {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr));
  align-items: start;
  gap: 16px;
}
.devices {
  min-width: 0;
  border: 0;
}
/* what covers the top of the window, for useSavedNote(): the header, the open tasks and the head of the page */
.messages {
  scroll-margin-top: calc(var(--v-layout-top, 56px) + var(--shell-tabs, 0px) + 72px);
}
@media (max-width: 759.98px) {
  .messages {
    scroll-margin-top: calc(var(--v-layout-top, 56px) + var(--shell-tabs, 0px) + 8px);
  }
  /* above the navigation and the bar with the buttons on narrow screens, not over them */
  :global(.v-snackbar.settings-note) {
    margin-bottom: 144px;
  }
}
</style>
