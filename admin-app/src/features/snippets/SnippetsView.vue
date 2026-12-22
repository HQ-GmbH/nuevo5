<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Text snippets: search for the text seen in the shop, change it in the list or in all languages at once. Namespace and
// name are extra information for people who work with templates (docs/backend/snippets.md).
import { mdiCheck, mdiClose, mdiDeleteOutline, mdiDotsVertical, mdiDownload, mdiPencilOutline, mdiPlus, mdiTranslate, mdiUpload } from '@mdi/js';
import { computed, nextTick, onMounted, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { ListPage } from '../../api/types/common';
import type { SnippetOptions, SnippetSaved, SnippetText, SnippetVariants } from '../../api/types/snippets';
import { askToClearCaches, CLEAR_RIGHTS } from '../../clearCaches';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import TreeView from '../../components/TreeView.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatNumber } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useUserSettings } from '../../stores/userSettings';
import type { TreeLoader } from '../../trees';
import SnippetExportDialog from './SnippetExportDialog.vue';
import SnippetKeyDialog from './SnippetKeyDialog.vue';
import { type AreaNode, areaKey, areaTree, entryOfRow, MAX_SELECTION, namedArea, sameSet, setKey, setTitle, type TextEntry, textHints } from './snippets';
import SnippetTextsDialog from './SnippetTextsDialog.vue';
import { useSnippetSave } from './useSnippetSave';

type Only = 'all' | 'empty' | 'untranslated' | 'customized';

const { t, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const classicModule = computed(() => findMenuItemByController(session.menu, 'Snippet'));
const mayUpdate = computed(() => session.can('snippet', 'update'));
const mayDelete = computed(() => session.can('snippet', 'delete'));
const mayImport = computed(() => session.can('snippet', 'create') && mayUpdate.value);
const mayClear = computed(() => CLEAR_RIGHTS.some(([resource, privilege]) => session.can(resource, privilege)));

const options = shallowRef<SnippetOptions | null>(null);
const failed = ref(false);
const messages = ref<Array<{ type: 'success' | 'warning' | 'error'; text: string; clear?: boolean }>>([]);

// Shop and language

// last shop and language, and whether the technical columns are shown
const settings = useUserSettings('nuevo5.snippets', { set: '', technical: false });
const chosenSet = ref('');
const set = computed(() => options.value?.sets.find((item) => setKey(item) === chosenSet.value) ?? options.value?.sets[0] ?? null);
const setChoices = computed(() => (options.value?.sets ?? []).map((item) => ({ value: setKey(item), title: item.shopLanguage ? setTitle(item) : t('snippets.otherLanguage', { title: item.language }) })));
watch(chosenSet, (value) => {
  if (value !== settings.value.value.set) {
    settings.update({ set: value });
  }
});

onMounted(async () => {
  try {
    [options.value] = await Promise.all([session.api().get<SnippetOptions>('/snippets/options'), settings.load()]);
    const last = settings.value.value.set;
    chosenSet.value = options.value.sets.some((item) => setKey(item) === last) ? last : setKey(options.value.sets[0] ?? options.value.base);
  } catch {
    failed.value = true;
  }
});

// Areas

const area = shallowRef<AreaNode | null>(null);
const areaIds = computed(() => (area.value === null ? [] : [area.value.id]));
const treeKey = ref(0);
let tree: Promise<Map<string, AreaNode[]>> | null = null;
let paths = new Map<number, string>();

function label(namespace: string, part: string): string {
  const key = areaKey(namespace);
  return key !== null ? t(`snippets.area.${key}`) : part;
}
const loadAreas: TreeLoader<AreaNode> = async (parent) => {
  tree ??= session.api().get<{ data: Array<{ namespace: string; count: number }> }>('/snippets/namespaces').then(({ data }) => areaTree(data, label));
  const children = await tree.catch((error: unknown) => {
    tree = null;
    throw error;
  });
  if (parent === null) {
    const nodes = [...children.values()].flat();
    paths = new Map(nodes.map((node) => [node.id, node.namespace.toLowerCase()]));
    // new and deleted areas shift the IDs
    const chosen = area.value?.namespace.toLowerCase();
    if (chosen !== undefined) {
      area.value = nodes.find((node) => node.namespace.toLowerCase() === chosen) ?? null;
    }
  }
  const items = children.get(parent === null ? '' : paths.get(parent) ?? '') ?? [];
  return { items, total: items.length };
};
function reloadAreas(): void {
  tree = null;
  treeKey.value += 1;
}
watch(locale, reloadAreas);

function areaName(namespace: string): string {
  const named = namedArea(namespace);
  return named !== null ? label(named, named) : `${t('snippets.otherArea')}: ${namespace.split('/')[0] ?? ''}`;
}

// List

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const only = ref<Only>('all');
const onlyChoices = computed(() => (['all', 'empty', 'untranslated', 'customized'] as const).map((value) => ({ value, title: t(`snippets.only.${value}`) })));
const technical = computed<boolean>({ get: () => settings.value.value.technical, set: (value) => settings.update({ technical: value }) });

const query = computed<Record<string, string>>(() => ({
  ...(set.value ? { shop: String(set.value.shopId), locale: String(set.value.localeId) } : {}),
  ...(area.value ? { namespace: area.value.namespace } : {}),
}));
const conditions = computed<Record<string, Record<string, string>>>(() => ({
  ...(only.value === 'empty' ? { empty: { eq: '1' } } : {}),
  ...(only.value === 'untranslated' ? { translated: { eq: '0' } } : {}),
  ...(only.value === 'customized' ? { customized: { eq: '1' } } : {}),
}));
const columns = computed(() => [
  {
    key: 'text',
    title: t('snippets.column.text'),
    exportColumns: [{ key: 'text', title: t('snippets.column.text') }, { key: 'own', title: t('snippets.column.own') }, { key: 'inherited', title: t('snippets.column.inherited') }],
  },
  { key: 'namespace', title: t(technical.value ? 'snippets.column.namespace' : 'snippets.column.area') },
  ...(technical.value ? [{ key: 'name', title: t('snippets.column.name') }] : []),
  { key: 'customized', title: t('snippets.column.state'), exportColumns: [{ key: 'customized', title: t('snippets.column.customized') }] },
  { key: 'actions', title: t('snippets.column.actions'), align: 'end' as const, exportColumns: [] },
]);
watch(() => JSON.stringify(query.value), () => {
  editing.value = null;
  selected.value = [];
});

function row(item: Record<string, unknown>): SnippetText {
  return item as unknown as SnippetText;
}
function short(text: string | null): string {
  const value = (text ?? '').trim();
  return value === '' ? t('snippets.noText') : value.length > 60 ? `${value.slice(0, 60)}…` : value;
}
function sourceLanguage(item: SnippetText): string {
  return options.value?.sets.find((entry) => item.source !== null && sameSet(entry, item.source))?.language ?? '';
}

// Messages after a change

function report(count: number, cachesCleared: boolean, text = t('snippets.saved', count)): void {
  messages.value = cachesCleared ? [{ type: 'success', text }] : [{ type: 'warning', text: t('snippets.savedNoCache'), clear: mayClear.value }];
}
function reportError(error: unknown): void {
  if (!(error instanceof ApiError)) {
    throw error;
  }
  messages.value = [{ type: 'error', text: t(problemKey(error.problem)) }];
}
async function clearCache(): Promise<void> {
  if (await askToClearCaches(['template', 'http'])) {
    messages.value = [];
  }
}

// Editing in the list

const editing = ref<number | null>(null);
const text = ref('');
const { saving, conflict, message, save, fieldErrors, clear } = useSnippetSave();
const edited = shallowRef<TextEntry | null>(null);
const dirty = computed(() => editing.value !== null && edited.value !== null && text.value !== (edited.value.own ?? edited.value.inherited ?? ''));
const { confirmLeave } = useUnsavedChanges(() => dirty.value);

async function edit(item: SnippetText): Promise<void> {
  if (set.value === null || options.value === null || !(await confirmLeave())) {
    return;
  }
  clear();
  edited.value = entryOfRow(item, set.value, '', options.value.base);
  text.value = item.text ?? '';
  editing.value = item.id;
}

function closeEdit(): void {
  editing.value = null;
  clear();
}

function editButtonId(id: number): string {
  return `snippet-text-button-${id}`;
}
// the field is gone: without this the keyboard starts again at the top of the page
async function focusRow(id: number | null): Promise<void> {
  await nextTick();
  if (id !== null && typeof document !== 'undefined') {
    document.getElementById(editButtonId(id))?.focus();
  }
}

function cancelEdit(): void {
  const id = editing.value;
  closeEdit();
  void focusRow(id);
}

/** Another shop, language or area shows other rows: asks before typed text is lost. */
async function choose(change: () => void): Promise<void> {
  if (await confirmLeave()) {
    closeEdit();
    change();
  }
}

async function saveEdit(force = false): Promise<void> {
  const entry = edited.value;
  if (entry === null) {
    return;
  }
  // the text of another language left as it is does not become a translation
  if (!dirty.value) {
    cancelEdit();
    return;
  }
  const value = text.value === '' && !entry.base ? null : text.value;
  const result = await save([{ index: 0, value: { namespace: entry.namespace, name: entry.name, shopId: entry.shopId, localeId: entry.localeId, text: value, changed: entry.changed } }], force);
  if (result !== null) {
    const id = editing.value;
    editing.value = null;
    report(1, result.cachesCleared);
    await list.value?.reload();
    await focusRow(id);
  }
}

// Dialogs

const textsOpen = ref(false);
const textsMode = ref<'translate' | 'bulk'>('translate');
const entries = shallowRef<TextEntry[] | null>(null);
const textsFailed = ref(false);

async function openTexts(mode: 'translate' | 'bulk', load: () => Promise<TextEntry[]>): Promise<void> {
  if (!(await confirmLeave())) {
    return;
  }
  closeEdit();
  textsMode.value = mode;
  entries.value = null;
  textsFailed.value = false;
  textsOpen.value = true;
  try {
    entries.value = await load();
  } catch {
    textsFailed.value = true;
  }
}

function translate(item: SnippetText): void {
  void openTexts('translate', async () => {
    const answer = await session.api().get<SnippetVariants>(`/snippets/variants?${new URLSearchParams({ namespace: item.namespace, name: item.name })}`);
    return answer.values.map((value) => {
      const found = options.value?.sets.find((entry) => sameSet(entry, value));
      return {
        ...value,
        namespace: answer.namespace,
        name: answer.name,
        title: found === undefined ? setKey(value) : found.shopLanguage ? setTitle(found) : t('snippets.otherLanguage', { title: found.language }),
        base: options.value !== null && sameSet(value, options.value.base),
      };
    });
  });
}

async function chosenRows(): Promise<SnippetText[]> {
  const parameters = new URLSearchParams({ ...query.value, limit: String(MAX_SELECTION), 'filter[id][in]': selected.value.map(Number).join(',') });
  return (await session.api().get<ListPage<SnippetText>>(`/snippets?${parameters}`)).data;
}

function editSelected(): void {
  void openTexts('bulk', async () => {
    const current = set.value;
    const base = options.value?.base;
    return current === null || base === undefined ? [] : (await chosenRows()).map((item) => entryOfRow(item, current, technical.value ? `${item.namespace}: ${item.name}` : `${areaName(item.namespace)}: ${short(item.inherited ?? item.text)}`, base));
  });
}

async function saved(result: SnippetSaved): Promise<void> {
  report(result.saved + result.removed, result.cachesCleared);
  await list.value?.reload();
}

const keyOpen = ref(false);
const renaming = shallowRef<{ namespace: string; name: string } | null>(null);
function openKey(item: SnippetText | null): void {
  renaming.value = item === null ? null : { namespace: item.namespace, name: item.name };
  keyOpen.value = true;
}
async function keyDone(cachesCleared: boolean, done: string): Promise<void> {
  report(1, cachesCleared, done);
  reloadAreas();
  await list.value?.reload();
}

const exportOpen = ref(false);

// Deleting

async function remove(load: () => Promise<Array<{ namespace: string; name: string }>>, count: number): Promise<void> {
  if (!(await ask({ title: t('snippets.remove.title', count), text: t('snippets.remove.text'), confirmLabel: t('snippets.delete'), danger: true }))) {
    return;
  }
  try {
    const items = (await load()).map(({ namespace, name }) => ({ namespace, name }));
    const answer = await session.api().post<{ deleted: number; cachesCleared: boolean }>('/snippets/delete', { items });
    report(answer.deleted, answer.cachesCleared, t('snippets.remove.done', answer.deleted));
    reloadAreas();
    await list.value?.reload();
  } catch (error) {
    reportError(error);
  }
}

async function removeArea(node: AreaNode): Promise<void> {
  const below = node.childCount > 0;
  if (!(await ask({
    title: t('snippets.remove.areaTitle'),
    text: t(below ? 'snippets.remove.areaTextBelow' : 'snippets.remove.areaText', { namespace: node.namespace, count: formatNumber(node.count, 0, locale.value) }),
    confirmLabel: t('snippets.remove.areaConfirm'),
    danger: true,
    requireText: node.namespace,
  }))) {
    return;
  }
  try {
    const answer = await session.api().post<{ deleted: number; cachesCleared: boolean }>('/snippets/namespaces/delete', { namespace: node.namespace, below, expected: node.count });
    area.value = null;
    report(answer.deleted, answer.cachesCleared, t('snippets.remove.done', answer.deleted));
  } catch (error) {
    if (error instanceof ApiError && error.problem.code === 'changed') {
      messages.value = [{ type: 'warning', text: t('snippets.remove.areaChanged') }];
    } else {
      reportError(error);
    }
  }
  reloadAreas();
  await list.value?.reload();
}
</script>

<template>
  <PageHeader
    :title="t('snippets.title')"
    :subtitle="t('snippets.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn variant="text" :prepend-icon="mdiDownload" :disabled="options === null" @click="exportOpen = true">{{ t('snippets.export') }}</v-btn>
      <v-btn v-if="mayImport" variant="text" :prepend-icon="mdiUpload" :to="{ name: 'snippet-import' }">{{ t('snippets.import') }}</v-btn>
      <v-btn v-if="session.can('snippet', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" :disabled="options === null" @click="openKey(null)">{{ t('snippets.create') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-for="item in messages" :key="item.text" :type="item.type" variant="tonal" density="compact" class="mb-2" closable :role="item.type === 'success' ? 'status' : 'alert'" @click:close="messages = []">
    {{ item.text }}
    <v-btn v-if="item.clear" size="small" variant="text" @click="clearCache">{{ t('snippets.clearCache') }}</v-btn>
  </v-alert>
  <v-alert v-if="failed" type="error" variant="tonal" role="alert">{{ t('snippets.loadFailed') }}</v-alert>

  <v-row v-else-if="options && set">
    <v-col cols="12" md="3">
      <v-card variant="outlined">
        <v-card-title tag="h2">{{ t('snippets.areas') }}</v-card-title>
        <v-card-text class="areas">
          <v-btn variant="text" size="small" :active="area === null" :aria-pressed="area === null ? 'true' : 'false'" class="mb-1" @click="choose(() => { area = null; })">{{ t('snippets.allAreas') }}</v-btn>
          <TreeView :key="treeKey" :selected="areaIds" :load="loadAreas" :label="t('snippets.areas')" selection="single" @open="(node) => choose(() => { area = node; })">
            <template #label="{ node }">
              {{ node.name }} <span class="text-medium-emphasis">({{ formatNumber(node.count, 0, locale) }})</span>
            </template>
            <template v-if="mayDelete" #actions="{ node }">
              <v-btn
                v-if="technical"
                :icon="mdiDeleteOutline"
                size="x-small"
                variant="text"
                :aria-label="t('snippets.remove.areaAction', { name: node.name })"
                :title="t('snippets.remove.areaAction', { name: node.name })"
                @click="removeArea(node)"
              />
            </template>
          </TreeView>
        </v-card-text>
      </v-card>
    </v-col>
    <v-col cols="12" md="9">
      <v-select
        :model-value="chosenSet"
        :items="setChoices"
        :label="t('snippets.set')"
        :hint="t(set.shopLanguage ? 'snippets.setHint' : 'snippets.setHintLanguage')"
        persistent-hint
        density="compact"
        class="mb-3 set-choice"
        @update:model-value="(value: string) => choose(() => { chosenSet = value; })"
      />
      <ResourceList
        ref="list"
        v-model:selected="selected"
        resource="/snippets"
        item-key="id"
        :columns="columns"
        :extra-query="query"
        :operator-filters="conditions"
        :editing-key="editing"
        :search-label="t('snippets.search')"
        :empty-text="t(only === 'untranslated' ? 'snippets.emptyUntranslated' : 'snippets.empty')"
        url-state=""
        exportable
        :selectable="mayUpdate || mayDelete"
      >
        <template #toolbar>
          <v-select v-model="only" :items="onlyChoices" :label="t('snippets.show')" density="compact" variant="outlined" hide-details class="only" />
        </template>
        <template #toolbar-end>
          <v-switch v-model="technical" color="primary" density="compact" hide-details :label="t('snippets.technical')" />
        </template>
        <template #bulk>
          <template v-if="selected.length <= MAX_SELECTION">
            <v-btn v-if="mayUpdate" variant="tonal" size="small" :prepend-icon="mdiPencilOutline" @click="editSelected">{{ t('snippets.editSelected') }}</v-btn>
            <v-btn v-if="mayDelete" variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" @click="remove(chosenRows, selected.length)">{{ t('snippets.deleteSelected') }}</v-btn>
          </template>
          <span v-else>{{ t('snippets.tooMany', { max: MAX_SELECTION }) }}</span>
        </template>

        <template #item.text="{ item }">
          <button v-if="mayUpdate" :id="editButtonId(row(item).id)" type="button" class="text-button" :title="t('snippets.edit', { text: short(row(item).text) })" @click="edit(row(item))">
            <span class="snippet-text" :class="{ 'text-medium-emphasis': row(item).empty }">{{ row(item).empty ? t('snippets.noText') : row(item).text }}</span>
          </button>
          <span v-else class="snippet-text" :class="{ 'text-medium-emphasis': row(item).empty }">{{ row(item).empty ? t('snippets.noText') : row(item).text }}</span>
        </template>
        <template #edit.text="{ item }">
          <div class="py-2 editor" @keydown.esc.stop="cancelEdit">
            <v-textarea
              v-model="text"
              autofocus
              rows="1"
              max-rows="10"
              auto-grow
              variant="outlined"
              density="compact"
              hide-details="auto"
              :maxlength="options.maxText"
              :aria-label="t('snippets.edit', { text: short(row(item).text) })"
              :error-messages="fieldErrors(0)"
              :max-errors="2"
              @keydown.ctrl.enter="saveEdit()"
              @keydown.meta.enter="saveEdit()"
            />
            <p v-if="edited && !edited.base && edited.inherited" class="text-body-2 text-medium-emphasis mt-1">{{ t('snippets.dialog.fallback', { text: short(edited.inherited) }) }}</p>
            <p v-for="hint in textHints(row(item).namespace, text, row(item).text)" :key="hint.code" class="text-body-2 mt-1" role="status">{{ t(`snippets.hint.${hint.code}`, { names: hint.names }) }}</p>
            <p v-if="message" class="text-body-2 text-error mt-1" role="alert">{{ message }}</p>
            <div class="d-flex flex-wrap ga-2 mt-2">
              <v-btn size="small" color="primary" variant="flat" :prepend-icon="mdiCheck" :loading="saving" @click="saveEdit(conflict)">{{ t(conflict ? 'snippets.conflictForce' : 'snippets.save') }}</v-btn>
              <v-btn size="small" variant="text" :prepend-icon="mdiClose" :disabled="saving" @click="cancelEdit">{{ t('snippets.cancel') }}</v-btn>
            </div>
          </div>
        </template>
        <template #item.namespace="{ item }">
          <code v-if="technical" class="code">{{ row(item).namespace }}</code>
          <template v-else>{{ areaName(row(item).namespace) }}</template>
        </template>
        <template #item.name="{ item }"><code class="code">{{ row(item).name }}</code></template>
        <template #item.customized="{ item }">
          <v-chip v-if="row(item).customized" size="small" color="primary" variant="tonal" :title="t('snippets.stateHelp.customized')">{{ t('snippets.state.customized') }}</v-chip>
          <span v-else-if="!row(item).translated && row(item).source && !sameSet(row(item).source!, set)" class="text-body-2">{{ t('snippets.state.from', { language: sourceLanguage(row(item)) }) }}</span>
          <span v-else class="text-body-2 text-medium-emphasis" :title="t('snippets.stateHelp.delivered')">{{ t('snippets.state.delivered') }}</span>
        </template>
        <template #item.actions="{ item }">
          <div class="d-flex justify-end">
            <v-btn :icon="mdiTranslate" size="small" variant="text" :aria-label="t('snippets.translate', { text: short(row(item).text) })" :title="t('snippets.dialog.translateTitle')" @click="translate(row(item))" />
            <v-menu v-if="mayDelete || (technical && mayUpdate)">
              <template #activator="{ props: activator }">
                <v-btn v-bind="activator" :icon="mdiDotsVertical" size="small" variant="text" :aria-label="t('snippets.more', { text: short(row(item).text) })" />
              </template>
              <v-list density="compact">
                <v-list-item v-if="technical && mayUpdate" :title="t('snippets.rename')" @click="openKey(row(item))" />
                <v-list-item v-if="mayDelete" :title="t('snippets.delete')" @click="remove(async () => [row(item)], 1)" />
              </v-list>
            </v-menu>
          </div>
        </template>
      </ResourceList>
    </v-col>
  </v-row>
  <v-progress-linear v-else indeterminate :aria-label="t('list.loading')" />

  <template v-if="options && set">
    <SnippetTextsDialog
      v-model:open="textsOpen"
      :title="t(textsMode === 'bulk' ? 'snippets.dialog.bulkTitle' : 'snippets.dialog.translateTitle')"
      :intro="textsMode === 'bulk' ? t('snippets.dialog.bulkIntro', { set: setTitle(set) }) : t('snippets.dialog.translateIntro')"
      :entries="entries"
      :failed="textsFailed"
      :max-text="options.maxText"
      @saved="saved"
    />
    <SnippetKeyDialog v-model:open="keyOpen" :rename="renaming" :sets="options.sets" :set="set" :namespace="area?.namespace ?? null" :max-text="options.maxText" @done="keyDone" />
    <SnippetExportDialog v-model:open="exportOpen" :sets="options.sets" :area="area" />
  </template>
</template>

<style scoped>
.areas {
  max-height: 70vh;
  overflow: auto;
}
.set-choice {
  max-width: 520px;
}
.only {
  flex: 0 1 220px;
  min-width: 180px;
}
.text-button {
  width: 100%;
  padding: 4px 0;
  border: 0;
  border-radius: 4px;
  background: none;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: text;
}
.text-button:hover .snippet-text {
  text-decoration: underline dotted;
}
.text-button:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
}
.snippet-text {
  display: -webkit-box;
  overflow: hidden;
  overflow-wrap: anywhere;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 3;
}
.editor {
  min-width: 260px;
}
.code {
  overflow-wrap: anywhere;
  font-size: 0.8125rem;
}
</style>
