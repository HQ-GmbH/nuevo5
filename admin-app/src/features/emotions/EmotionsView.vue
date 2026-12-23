<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Shopping worlds: list with state and position to change in the row, creating, copying and deleting
// (docs/backend/emotions.md). The address /emotions/new opens the list with the dialog to create one.
import { mdiCogOutline, mdiContentCopy, mdiDeleteOutline, mdiDownloadOutline, mdiPlus } from '@mdi/js';
import { computed, nextTick, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { UsagePreview } from '../../api/types/common';
import type { EmotionPreset } from '../../api/types/emotion-transfer';
import type { EmotionDeleteResult, EmotionListItem, EmotionStatusAnswer, SavedEmotion } from '../../api/types/emotions';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { focusIfLost, useRemovalFocus } from '../../focus';
import { findMenuItemByController } from '../../legacy';
import type { ListFilter } from '../../lists';
import { useSessionStore } from '../../stores/session';
import { pluginChecks } from '../../usages';
import ExportDialog from '../emotion-transfer/ExportDialog.vue';
import type { Target } from '../emotion-transfer/transfer';
import UsePresetDialog from '../emotion-transfer/UsePresetDialog.vue';
import { chunks, sendParts } from '../manufacturers/manufacturers';
import EmotionCopyDialog from './EmotionCopyDialog.vue';
import EmotionCreateDialog from './EmotionCreateDialog.vue';
import EmotionDelete, { type DeleteTarget } from './EmotionDelete.vue';
import { deletePlan, deleteResults, deviceText, kindText, loadRows, placeText, stateText } from './emotions';
import { hintTexts, nameList } from './hints';
import { useSavedNote } from './useSavedNote';

const { t, te, locale } = useI18n();
const session = useSessionStore();
const route = useRoute();
const router = useRouter();
const ask = useConfirm();

const classicModule = computed(() => findMenuItemByController(session.menu, 'Emotion'));
const mayCreate = computed(() => session.can('emotion', 'create'));
const mayUpdate = computed(() => session.can('emotion', 'update'));
const mayDelete = computed(() => session.can('emotion', 'delete'));

// Columns and filters

const optional = (section: 'mode' | 'visibility', value: string): string => (te(`emotions.${section}.${value}`) ? t(`emotions.${section}.${value}`) : value);
const column = (key: string): string => t(`emotions.column.${key}`);
const columns = computed(() => [
  { key: 'name', title: column('name') },
  { key: 'landingPage', title: column('kind'), exportColumns: [{ key: 'landingPage', title: column('landingPage') }, { key: 'parentName', title: column('parentName') }] },
  { key: 'categories', title: column('place'), exportColumns: [{ key: 'categories', title: t('emotions.settings.categories') }, { key: 'shops', title: t('emotions.settings.shops') }] },
  { key: 'devices', title: column('devices') },
  { key: 'position', title: column('position') },
  { key: 'active', title: column('state'), exportColumns: (['active', 'validFrom', 'validTo'] as const).map((key) => ({ key, title: column(key) })) },
  { key: 'modifiedAt', title: column('modifiedAt'), format: 'datetime' as const },
  { key: 'template', title: column('template') },
  { key: 'mode', title: column('mode') },
  { key: 'listingVisibility', title: column('listingVisibility') },
  { key: 'actions', title: column('actions'), align: 'end' as const, exportColumns: [] },
]);
/** On a tablet the state and the actions should be visible without scrolling; phones show cards with everything */
const tight = window.innerWidth >= 760 && window.innerWidth < 1100;
const HIDDEN = ['modifiedAt', 'template', 'mode', 'listingVisibility', ...(tight ? ['landingPage', 'devices'] : [])];
const STATES = ['active', 'scheduled', 'inactive', 'expired'] as const;

const filters = computed<ListFilter[]>(() => [
  { key: 'state', title: t('emotions.filter.state'), type: 'select', options: STATES.map((value) => ({ value, label: t(`emotions.state.${value}`) })) },
  { key: 'landingPage', title: t('emotions.filter.landingPage'), type: 'boolean' },
  { key: 'categoryId', title: t('emotions.filter.category'), type: 'entity', entity: 'category' },
  { key: 'shopId', title: t('emotions.filter.shop'), type: 'entity', entity: 'shop' },
  { key: 'device', title: t('emotions.filter.device'), type: 'select', options: [0, 1, 2, 3, 4].map((value) => ({ value, label: t(`emotions.device.${value}`) })) },
  // no choices that are loaded later: the list would drop the filter of an address before it knows them
  { key: 'templateId', title: t('emotions.filter.template'), type: 'entity', entity: 'emotion-template' },
  { key: 'mode', title: t('emotions.filter.mode'), type: 'select', options: ['fluid', 'resize', 'rows'].map((value) => ({ value, label: optional('mode', value) })) },
  { key: 'listingVisibility', title: t('emotions.filter.listingVisibility'), type: 'select', options: ['only_start', 'start_and_listing', 'only_listing'].map((value) => ({ value, label: optional('visibility', value) })) },
  { key: 'modifiedAt', title: t('emotions.filter.modifiedAt'), type: 'date-range' },
]);
const presets = computed(() => [
  ...STATES.map((state) => ({ id: state, name: t(`emotions.preset.${state}`), filters: { state } })),
  { id: 'landing-pages', name: t('emotions.preset.landingPages'), filters: { landingPage: true } },
]);

const list = ref<{ reload: () => Promise<void>; patchItems: (update: (item: Record<string, unknown>) => Record<string, unknown>) => void } | null>(null);
const selected = ref<unknown[]>([]);
function row(item: Record<string, unknown>): EmotionListItem {
  return item as unknown as EmotionListItem;
}

// Messages

interface Message {
  type: 'success' | 'warning' | 'error';
  text: string;
  hints?: string[];
  link?: { text: string; route: string; id: number };
}
const messages = ref<Message[]>([]);
/** Place of the messages; rows further down are changed while it is scrolled out */
const place = ref<HTMLElement | null>(null);
const { open: noteOpen, text: noteText, show: showNote } = useSavedNote(place);
watch(messages, (list) => void showNote(list.flatMap(({ text, hints = [] }) => [text, ...hints]).join(' ')), { deep: true });

function report(error: unknown): void {
  if (!(error instanceof ApiError)) {
    throw error;
  }
  messages.value.push({ type: 'error', text: t(problemKey(error.problem)) });
}

// State and position in the row

const busy = ref(new Set<number>());
/** Typed positions that are not saved yet */
const typed = ref<Record<number, string>>({});

async function change(item: EmotionListItem, fields: { active?: boolean; position?: number }): Promise<void> {
  if (busy.value.has(item.id)) {
    return;
  }
  busy.value.add(item.id);
  messages.value = [];
  try {
    const { warnings, ...answer } = await session.api().patch<EmotionStatusAnswer>(`/emotions/${item.id}/status`, { ...fields, changed: item.statusChanged });
    list.value?.patchItems((entry) => (entry.id === answer.id ? { ...entry, ...answer } : entry));
    const hints = hintTexts(warnings, t);
    const text = fields.position !== undefined
      ? t('emotions.row.moved', { name: answer.name, position: answer.position })
      : t(answer.active ? 'emotions.row.switchedOn' : 'emotions.row.switchedOff', { name: answer.name });
    messages.value = [{ type: hints.length > 0 ? 'warning' : 'success', text, hints }];
  } catch (error) {
    const { problem } = error instanceof ApiError ? error : { problem: null };
    if (problem?.status === 409) {
      messages.value = [{ type: 'warning', text: t('emotions.row.conflict', { name: item.name }) }];
      await list.value?.reload();
    } else if (problem?.errors?.some(({ field }) => field.endsWith('shopIds'))) {
      messages.value = [{ type: 'error', text: t('emotions.row.shop', { name: item.name }), link: { text: t('emotions.row.toSettings'), route: 'emotion-settings', id: item.id } }];
    } else {
      report(error);
    }
  } finally {
    busy.value.delete(item.id);
    delete typed.value[item.id];
  }
}

async function savePosition(item: EmotionListItem): Promise<void> {
  const text = typed.value[item.id];
  if (text === undefined || busy.value.has(item.id)) {
    return;
  }
  const position = Number(text);
  if (text.trim() === '' || position === item.position) {
    delete typed.value[item.id];
  } else if (Number.isInteger(position) && position >= 1 && position <= 2147483647) {
    await change(item, { position });
  }
}
function positionErrors(item: EmotionListItem): string[] {
  const text = typed.value[item.id];

  return text === undefined || text.trim() === '' || (Number.isInteger(Number(text)) && Number(text) >= 1 && Number(text) <= 2147483647) ? [] : [t('emotions.row.position')];
}

// Create

const creating = ref(false);
/** Address of the dialog */
const byAddress = computed(() => route.name === 'emotions-create');
watch(byAddress, (create) => {
  if (create && mayCreate.value) {
    creating.value = true;
  } else if (create) {
    messages.value = [{ type: 'warning', text: t('emotions.new.forbidden') }];
  }
}, { immediate: true });
let leaving = false;
/** The next dialog follows and takes the focus itself */
let handing = false;
const createButton = ref<{ $el: HTMLElement } | null>(null);
watch(creating, (open) => {
  if (!open && byAddress.value && !leaving) {
    // no button has opened the dialog, so there is none to go back to
    void router.replace({ name: 'emotions' }).then(() => focusIfLost(() => (handing ? null : createButton.value?.$el)));
  }
}, { flush: 'post' });
async function created(emotion: SavedEmotion): Promise<void> {
  leaving = true;
  const page = { name: 'emotion-designer', params: { id: String(emotion.id) } };
  // back must not lead to the open dialog again
  await (byAddress.value ? router.replace(page) : router.push(page));
}

/** The other dialog creates it at once: it shows the progress of the files and what does not fit into this shop */
const using = ref(false);
const start = shallowRef<{ preset: EmotionPreset; target: Target } | null>(null);
async function createFrom(preset: EmotionPreset, target: Target): Promise<void> {
  handing = true;
  start.value = { preset, target };
  // the first dialog gives the focus back before the next one remembers where it was
  await nextTick();
  await nextTick();
  using.value = true;
}
/** Also after a new shopping world that is not opened at once */
watch(using, (open) => {
  if (!open) {
    handing = false;
    void list.value?.reload();
  }
});

// Export

const exporting = ref(false);
const exportItem = shallowRef<Pick<EmotionListItem, 'id' | 'name'> | null>(null);
function exportOne(item: EmotionListItem): void {
  exportItem.value = item;
  exporting.value = true;
}

// Copy

const copying = ref(false);
const copyItems = shallowRef<Array<Pick<EmotionListItem, 'id' | 'name' | 'landingPage'>>>([]);
const preparing = ref(false);

function copyOne(item: EmotionListItem): void {
  copyItems.value = [item];
  copying.value = true;
}
/** The chosen ones can be on other pages of the list */
async function copySelected(): Promise<void> {
  messages.value = [];
  preparing.value = true;
  try {
    copyItems.value = await loadRows(session.api(), selected.value.map(Number));
    copying.value = copyItems.value.length > 0;
  } catch (error) {
    report(error);
  } finally {
    preparing.value = false;
  }
}
async function copied(copies: SavedEmotion[], failed: string | null): Promise<void> {
  const hints = [...new Set(copies.flatMap(({ warnings }) => hintTexts(warnings, t)))];
  const [first] = copies;
  messages.value = [
    {
      type: hints.length > 0 ? 'warning' : 'success',
      text: copies.length === 1 && first ? t('emotions.copy.done', { name: first.settings.name }) : t('emotions.copy.doneMany', copies.length),
      hints,
      link: copies.length === 1 && first ? { text: t('emotions.copy.open'), route: 'emotion-designer', id: first.id } : undefined,
    },
    ...(failed === null ? [] : [{ type: 'error' as const, text: failed }]),
  ];
  selected.value = [];
  await list.value?.reload();
}

// Delete

const removal = ref<InstanceType<typeof EmotionDelete> | null>(null);
const rows = ref<HTMLElement | null>(null);
const { remember, restore } = useRemovalFocus(() => rows.value);
function removeOne(event: Event, item: EmotionListItem): void {
  remember(event);
  messages.value = [];
  void removal.value?.remove(item);
}
async function deleted({ id, name }: DeleteTarget): Promise<void> {
  messages.value = [{ type: 'success', text: t('emotions.remove.done', { name }) }];
  selected.value = selected.value.filter((entry) => entry !== id);
  await list.value?.reload();
  await restore();
}
async function deactivate({ id }: DeleteTarget): Promise<void> {
  messages.value = [];
  try {
    const [current] = await loadRows(session.api(), [id]);
    if (current) {
      await change(current, { active: false });
    }
  } catch (error) {
    report(error);
  }
}

async function deleteSelected(): Promise<void> {
  const ids = selected.value.map(Number);
  messages.value = [];
  preparing.value = true;
  try {
    const rows = await loadRows(session.api(), ids);
    const usages: UsagePreview['data'] = [];
    for (const part of chunks(ids)) {
      usages.push(...(await session.api().get<UsagePreview>(`/usages/emotion?${new URLSearchParams(part.map((id) => ['ids[]', String(id)]))}`)).data);
    }
    const plan = deletePlan(rows, usages);
    const kept = plan.kept.map(({ name, reason }) => t(`emotions.remove.kept.${reason}`, { name }));
    const confirmed = await ask(plan.count === 0
      ? { title: t('emotions.remove.noneTitle'), text: kept.join(' '), confirmLabel: '', blocked: true, usages: pluginChecks(usages) }
      : {
          title: t('emotions.remove.manyTitle', ids.length),
          text: [t('emotions.remove.manyCount', plan.count), ...kept, ...(plan.used.length > 0 ? [t('emotions.remove.manyUsed', { names: nameList(plan.used, t) })] : []), t('emotions.remove.manyText')].join(' '),
          confirmLabel: t('emotions.remove.manyConfirm', plan.count),
          danger: true,
        });
    if (!confirmed || plan.count === 0) {
      return;
    }
    const answers: Array<{ results: EmotionDeleteResult[] }> = [];
    try {
      await sendParts(plan.parts, (part) => session.api().post<{ results: EmotionDeleteResult[] }>('/emotions/batch-delete', part), answers);
    } finally {
      const result = deleteResults(answers);
      const names = (of: number[]): string => nameList(of.map((id) => rows.find((entry) => entry.id === id)?.name ?? String(id)), t);
      if (result.deleted.length > 0) {
        messages.value.push({ type: 'success', text: t('emotions.remove.manyDone', result.deleted.length) });
      }
      if (result.blocked.length > 0) {
        messages.value.push({ type: 'warning', text: t('emotions.remove.manyBlocked', { names: names(result.blocked) }) });
      }
      if (result.failed.length > 0) {
        messages.value.push({ type: 'error', text: t('emotions.remove.manyFailed', { names: names(result.failed) }) });
      }
      selected.value = [];
      await list.value?.reload();
      await restore();
    }
  } catch (error) {
    report(error);
  } finally {
    preparing.value = false;
  }
}
</script>

<template>
  <PageHeader :title="t('emotions.title')" :subtitle="t('emotions.subtitle')" preview :preview-label="t('page.newView')" :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null">
    <template #actions>
      <v-btn variant="outlined" :to="{ name: 'emotion-templates' }">{{ t('emotions.templates') }}</v-btn>
      <v-btn variant="outlined" :to="{ name: 'emotion-presets' }">{{ t('emotionTransfer.presets.title') }}</v-btn>
      <v-btn v-if="mayCreate" variant="outlined" :to="{ name: 'emotion-import' }">{{ t('emotionTransfer.import.open') }}</v-btn>
      <v-btn v-if="mayCreate" ref="createButton" color="primary" variant="flat" :prepend-icon="mdiPlus" @click="creating = true">{{ t('emotions.create') }}</v-btn>
    </template>
  </PageHeader>

  <div ref="place" class="messages">
    <v-alert v-for="(message, index) in messages" :key="index" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">
      {{ message.text }}
      <router-link v-if="message.link" :to="{ name: message.link.route, params: { id: String(message.link.id) } }">{{ message.link.text }}</router-link>
      <ul v-if="message.hints?.length" class="ps-5 mt-1">
        <li v-for="hint in message.hints" :key="hint">{{ hint }}</li>
      </ul>
    </v-alert>
  </div>

  <!-- key: the list keeps its filters in the address it was opened with, which is another one after the dialog of /emotions/new -->
  <div ref="rows">
    <ResourceList
      ref="list"
      :key="byAddress ? 'new' : 'list'"
      v-model:selected="selected"
      resource="/emotions"
      item-key="id"
      :columns="columns"
      :hidden-columns="HIDDEN"
      :filters="filters"
      :presets="presets"
      :search-label="t('emotions.search')"
      :empty-text="t('emotions.empty')"
      url-state=""
      column-chooser
      exportable
      :selectable="mayCreate || mayDelete"
    >
      <template #bulk>
        <v-btn v-if="mayCreate" variant="tonal" size="small" :prepend-icon="mdiContentCopy" :disabled="preparing" @click="copySelected">{{ t('emotions.copyAction') }}</v-btn>
        <v-btn v-if="mayDelete" variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="preparing" @click="deleteSelected">{{ t('emotions.delete') }}</v-btn>
      </template>
      <template #empty>
        <v-btn v-if="mayCreate" variant="outlined" size="small" @click="creating = true">{{ t('emotions.create') }}</v-btn>
      </template>
      <template #item.name="{ item }">
        <router-link :to="{ name: 'emotion-designer', params: { id: String(row(item).id) } }" class="row-link">{{ row(item).name }}</router-link>
        <span v-if="row(item).streams" class="d-block text-body-2 text-medium-emphasis">{{ t('emotions.streams') }}</span>
      </template>
      <template #item.landingPage="{ item }">{{ kindText(row(item), t) }}</template>
      <template #item.categories="{ item }">{{ placeText(row(item), t) }}</template>
      <template #item.devices="{ item }">{{ deviceText(row(item).devices, t) }}</template>
      <template #item.position="{ item }">
        <v-text-field
          v-if="mayUpdate"
          :model-value="typed[row(item).id] ?? row(item).position"
          type="number"
          min="1"
          step="1"
          density="compact"
          hide-details="auto"
          class="position"
          :aria-label="t('emotions.positionOf', { name: row(item).name })"
          :error-messages="positionErrors(row(item))"
          :readonly="busy.has(row(item).id)"
          @update:model-value="(value: unknown) => { typed[row(item).id] = String(value ?? ''); }"
          @keydown.enter.prevent="savePosition(row(item))"
          @blur="savePosition(row(item))"
        />
        <template v-else>{{ row(item).position }}</template>
      </template>
      <template #item.active="{ item }">
        <v-switch
          v-if="mayUpdate"
          :model-value="row(item).active"
          color="primary"
          density="compact"
          hide-details
          class="state"
          :label="stateText(row(item), t, locale)"
          :aria-label="t('emotions.stateOf', { state: stateText(row(item), t, locale), name: row(item).name })"
          :readonly="busy.has(row(item).id)"
          @update:model-value="(value: unknown) => change(row(item), { active: value === true })"
        />
        <template v-else>{{ stateText(row(item), t, locale) }}</template>
      </template>
      <template #item.mode="{ item }">{{ optional('mode', row(item).mode) }}</template>
      <template #item.listingVisibility="{ item }">{{ row(item).listingVisibility === null ? '–' : optional('visibility', row(item).listingVisibility!) }}</template>
      <template #item.actions="{ item }">
        <span class="actions">
          <v-btn :icon="mdiCogOutline" variant="text" size="small" density="comfortable" :to="{ name: 'emotion-settings', params: { id: String(row(item).id) } }" :aria-label="t('emotions.settingsOf', { name: row(item).name })" :title="t('emotions.settingsAction')" />
          <v-btn v-if="mayCreate" :icon="mdiContentCopy" variant="text" size="small" density="comfortable" :aria-label="t('emotions.copyOf', { name: row(item).name })" :title="t('emotions.copyAction')" @click="copyOne(row(item))" />
          <v-btn :icon="mdiDownloadOutline" variant="text" size="small" density="comfortable" :aria-label="t('emotions.exportOf', { name: row(item).name })" :title="t('emotions.exportAction')" @click="exportOne(row(item))" />
          <v-btn v-if="mayDelete" data-action="remove" :icon="mdiDeleteOutline" variant="text" size="small" density="comfortable" color="error" :aria-label="t('emotions.deleteOf', { name: row(item).name })" :title="t('emotions.delete')" @click="(event: MouseEvent) => removeOne(event, row(item))" />
        </span>
      </template>
    </ResourceList>
  </div>
  <p class="text-body-2 text-medium-emphasis mt-3">{{ t('emotions.order') }}</p>

  <EmotionCreateDialog v-if="mayCreate" v-model:open="creating" @created="created" @preset="createFrom" />
  <UsePresetDialog v-if="mayCreate" v-model:open="using" :preset="start?.preset ?? null" :start="start?.target" />
  <ExportDialog v-if="exportItem" v-model:open="exporting" :emotion-id="exportItem.id" :name="exportItem.name" />
  <EmotionCopyDialog v-if="mayCreate" v-model:open="copying" :items="copyItems" @copied="copied" />
  <EmotionDelete ref="removal" @deleted="deleted" @deactivate="deactivate" @failed="(text: string) => { messages = [{ type: 'error', text }]; }" />
  <v-snackbar v-model="noteOpen" class="list-note" :timeout="8000" location="bottom right">{{ noteText }}</v-snackbar>
</template>

<style scoped>
.position {
  width: 76px;
  margin-inline-start: auto;
}
/* the text beside the switch would be broken inside of words */
.state {
  width: 128px;
  margin-inline-start: auto;
}
@media (min-width: 760px) {
  .position,
  .state {
    margin-inline-start: 0;
  }
}
.actions {
  display: inline-flex;
  white-space: nowrap;
}
/* what covers the top of the window, for useSavedNote(): the header, the open tasks and the head of the page */
.messages {
  scroll-margin-top: calc(var(--v-layout-top, 56px) + var(--shell-tabs, 0px) + 72px);
}
@media (max-width: 759.98px) {
  .messages {
    scroll-margin-top: calc(var(--v-layout-top, 56px) + var(--shell-tabs, 0px) + 8px);
  }
  /* above the navigation on narrow screens, not over it */
  :global(.v-snackbar.list-note) {
    margin-bottom: 80px;
  }
}
</style>
