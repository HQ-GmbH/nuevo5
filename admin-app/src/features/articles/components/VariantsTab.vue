<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Variants of the article page (C3c6), as the tab "Varianten" of the Ext JS article module: configurator (groups,
// options, type, stored configurators, dependencies, surcharges), generating the variants in steps with progress,
// the variant list with inline and bulk editing, the variant dialog (fields, graduated prices with the price editor
// of the article page, free text fields), main variant, deleting, new numbers and "Stammdaten übernehmen".
// Endpoints: /v1/articles/configurator/*, /v1/articles/{id}/configurator*, /v1/articles/{id}/variants*.
// Images per variant belong to C3c5: after generating, the event "variants-generated" names the new variant ids.
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { mdiArrowDown, mdiArrowLeft, mdiArrowRight, mdiArrowUp, mdiClose, mdiDelete, mdiPencil, mdiPlus, mdiStar, mdiStarOutline } from '@mdi/js';
import { ApiError } from '../../../api/client';
import type { ArticleConfigurator, ArticleFormOptions, ArticleVariantDetail, ArticleVariantRow, ConfiguratorGroup, ConfiguratorSet, VariantDeleteResult, VariantGenerateStep, VariantGenerationPlan, VariantNumbersStep, VariantStep } from '../../../api/types/articles';
import type { FieldValue, ListPage } from '../../../api/types/common';
import {
  changedFields, priceErrors, priceState, pricesBody, splitErrors, variantBody, variantEditState, type PriceEdit, type VariantEdit,
} from '../articleDetail';
import {
  batchErrors, batchRows, bulkRows, combinationCount, configuratorBody, configuratorEdit, keptEdits, moveItem, NUMBER_COMMANDS, rowEdit, runSteps,
  validPattern, type BulkEdit, type ConfiguratorEdit, type VariantRowEdit,
} from '../articleVariants';
import { attributeFormFields } from '../../customers/customers';
import { changedValues, initialValues } from '../../../forms';
import { listQuery } from '../../../lists';
import { formatNumber } from '../../../format';
import { reportDirtyPart } from '../../../composables/useDirtyParts';
import { useDiscardQuestion } from '../../../composables/useUnsavedChanges';
import { useSessionStore } from '../../../stores/session';
import ConfigForm from '../../../components/ConfigForm.vue';
import ArticlePriceEditor from './ArticlePriceEditor.vue';

const props = defineProps<{
  articleId: number;
  options: ArticleFormOptions;
  canSave: boolean;
  taxRate: number;
  /** The article form has unsaved changes. */
  articleDirty: boolean;
}>();
const emit = defineEmits<{
  /** The article changed (main variant, configurator, number of variants): the page reloads it if possible. */
  'article-changed': [];
  /** New variants (ids), e.g. to apply the image rules of C3c5. */
  'variants-generated': [ids: number[]];
}>();
const { t, te, locale } = useI18n();
const session = useSessionStore();

const MAPPING_FIELDS = ['settings', 'stock', 'prices', 'basePrice', 'purchasePrice', 'attributes'] as const;
const COPY_FIELDS = ['stock', 'settings', 'basePrice', 'purchasePrice', 'attributes'] as const;
const DEFAULT_PATTERN = '{mainDetail.number}.{n}';
const commandsText = NUMBER_COMMANDS.map((command) => `{${command}}`).join(', ');
const patternParams = { commands: commandsText, counter: '{n}', names: '{options.name}' };

const configurator = ref<ArticleConfigurator | null>(null);
const allGroups = ref<ConfiguratorGroup[]>([]);
const sets = ref<ConfiguratorSet[]>([]);
const edit = ref<ConfiguratorEdit>(configuratorEdit(null, locale.value));
const original = ref('');
const plan = ref<VariantGenerationPlan | null>(null);
const loading = ref(false);
const busy = ref(false);
const stopRequested = ref(false);
const progress = ref<{ label: string; done: number; total: number } | null>(null);
const message = ref<{ type: 'success' | 'info' | 'warning' | 'error'; text: string } | null>(null);
const configErrors = ref<Record<string, string>>({});

// Configurator form
const groupToAdd = ref<number | null>(null);
const newGroupName = ref('');
const newOptionNames = ref<Record<number, string>>({});
const newDependency = ref<{ parentId: number | null; childId: number | null }>({ parentId: null, childId: null });
const newVariation = ref<{ options: number[]; variation: string; isGross: boolean }>({ options: [], variation: '', isGross: true });
const setToLoad = ref<number | null>(null);
const setDialog = ref<{ name: string; public: boolean } | null>(null);

// Generating
const generation = ref({
  mode: 'merge' as 'merge' | 'replace',
  copy: { stock: true, settings: true, basePrice: true, purchasePrice: true, attributes: true } as Record<(typeof COPY_FIELDS)[number], boolean>,
  numberPattern: DEFAULT_PATTERN,
});

// List
const rows = ref<ArticleVariantRow[]>([]);
const total = ref(0);
const listMeta = ref<{ priceGroup: string; taxInput: boolean }>({ priceGroup: 'EK', taxInput: true });
const listOptions = ref({ page: 1, itemsPerPage: 25, sortBy: [] as Array<{ key: string; order: 'asc' | 'desc' }> });
const search = ref('');
const listLoading = ref(false);
const rowEdits = ref<Record<number, VariantRowEdit>>({});
const rowErrors = ref<Record<number, Record<string, string>>>({});
const selected = ref<number[]>([]);

// Dialogs
const confirmDialog = ref<{ text: string[]; action: () => Promise<void> } | null>(null);
const bulkDialog = ref<BulkEdit | null>(null);
const numbersDialog = ref<{ pattern: string } | null>(null);
const mappingDialog = ref<{ fields: string[]; translations: boolean; onlySelected: boolean } | null>(null);
const variantDialog = ref<{
  detail: ArticleVariantDetail;
  edit: VariantEdit;
  original: Record<string, unknown>;
  active: boolean;
  prices: PriceEdit;
  originalPrices: string;
  attributes: Record<string, FieldValue>;
  errors: { article: Record<string, string>; attributes: Record<string, string>; prices: Record<string, string> };
  saving: boolean;
} | null>(null);

const canDelete = computed(() => configurator.value?.canDelete ?? false);
const editable = computed(() => props.canSave && !busy.value);
const groupsById = computed(() => new Map(allGroups.value.map((group) => [group.id, group])));
const optionNames = computed(() => new Map(allGroups.value.flatMap((group) => group.options.map((option) => [option.id, option.name] as const))));
const configDirty = computed(() => configurator.value !== null && JSON.stringify(configuratorBody(edit.value)) !== original.value);
const combinations = computed(() => combinationCount(edit.value.groups.filter((group) => group.options.length > 0)));
const availableGroups = computed(() =>
  allGroups.value.filter((group) => !edit.value.groups.some((item) => item.id === group.id)).map((group) => ({ title: group.name, value: group.id })),
);
const selectedOptionItems = computed(() =>
  edit.value.groups.flatMap((group) => group.options.map((id) => ({ title: `${groupsById.value.get(group.id)?.name ?? ''}: ${optionNames.value.get(id) ?? id}`, value: id }))),
);
const typeItems = computed(() => [0, 1, 2].map((type) => ({ title: t(`variants.configurator.types.${type}`), value: type })));
const setItems = computed(() => sets.value.map((set) => ({ title: set.name, value: set.id })));
const changedRows = computed(() => batchRows(rows.value, rowEdits.value));
reportDirtyPart(() => props.canSave && (configDirty.value || changedRows.value.length > 0 || Object.keys(variantRequest.value).length > 0));
const confirmRows = useDiscardQuestion(() => props.canSave && changedRows.value.length > 0);
const confirmEdits = useDiscardQuestion(() => props.canSave && (configDirty.value || changedRows.value.length > 0));
const otherVariants = computed(() => plan.value?.otherVariants ?? 0);
const priceGroupName = computed(() => props.options.customerGroups.find((group) => group.key === listMeta.value.priceGroup)?.name ?? listMeta.value.priceGroup);
const headers = computed(() => [
  { title: t('variants.list.number'), key: 'number', sortable: true },
  { title: t('variants.list.options'), key: 'optionText', sortable: false },
  { title: t('variants.list.additionalText'), key: 'additionalText', sortable: true },
  { title: t('variants.list.active'), key: 'active', sortable: true },
  { title: t('variants.list.inStock'), key: 'inStock', sortable: true },
  { title: t('variants.list.price'), key: 'price', sortable: true, align: 'end' as const },
  { title: t('variants.list.ean'), key: 'ean', sortable: true },
  { title: t('variants.list.shippingTime'), key: 'shippingTime', sortable: true },
  { title: t('variants.list.actions'), key: 'actions', sortable: false },
]);

function errorText(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.problem.status === 403) {
      return t('variants.forbidden');
    }
    if (error.problem.code && te(`variants.error.${error.problem.code}`)) {
      return t(`variants.error.${error.problem.code}`);
    }
    const field = error.problem.errors?.[0];
    if (field && te(`variants.error.${field.code}`)) {
      return t(`variants.error.${field.code}`);
    }
    if (error.problem.detail) {
      return error.problem.detail;
    }
  }
  return t('error.generic');
}

function fieldErrorText(code: string | undefined, prefix = 'article.error'): string[] {
  if (!code) {
    return [];
  }
  if (te(`${prefix}.${code}`)) {
    return [t(`${prefix}.${code}`)];
  }
  if (te(`variants.error.${code}`)) {
    return [t(`variants.error.${code}`)];
  }
  return [te(`form.error.${code}`) ? t(`form.error.${code}`) : t('form.error.invalid')];
}

function formatAmount(value: number | null): string {
  return formatNumber(value, 2, locale.value);
}

function applyConfigurator(data: ArticleConfigurator): void {
  configurator.value = data;
  edit.value = configuratorEdit(data, locale.value);
  original.value = JSON.stringify(configuratorBody(edit.value));
  configErrors.value = {};
}

async function loadConfigurator(): Promise<void> {
  const [data, groups, stored] = await Promise.all([
    session.api().get<ArticleConfigurator>(`/articles/${props.articleId}/configurator`),
    session.api().get<{ groups: ConfiguratorGroup[] }>('/articles/configurator/groups'),
    session.api().get<{ sets: ConfiguratorSet[] }>('/articles/configurator/sets'),
  ]);
  allGroups.value = groups.groups;
  sets.value = stored.sets;
  applyConfigurator(data);
}

async function loadPlan(): Promise<void> {
  plan.value = await session.api().get<VariantGenerationPlan>(`/articles/${props.articleId}/variants/generation`);
}

/** $keep: changed fields of the rows stay, for actions that change something else. */
async function loadList(keep = false): Promise<void> {
  listLoading.value = true;
  try {
    const query = listQuery({ ...listOptions.value, search: search.value });
    const page = await session.api().get<ListPage<ArticleVariantRow> & { meta: { priceGroup: string; taxInput: boolean } }>(`/articles/${props.articleId}/variants?${query}`);
    const edits = keep ? keptEdits(rows.value, rowEdits.value, page.data) : Object.fromEntries(page.data.map((row) => [row.id, rowEdit(row)]));
    rows.value = page.data;
    total.value = page.meta.total;
    listMeta.value = { priceGroup: page.meta.priceGroup, taxInput: page.meta.taxInput };
    rowEdits.value = edits;
    rowErrors.value = {};
    selected.value = selected.value.filter((id) => page.data.some((row) => row.id === id));
  } catch (error) {
    message.value = { type: 'error', text: errorText(error) };
  } finally {
    listLoading.value = false;
  }
}

async function loadAll(): Promise<void> {
  loading.value = true;
  try {
    await Promise.all([loadConfigurator(), loadPlan(), loadList()]);
  } catch (error) {
    message.value = { type: 'error', text: errorText(error) };
  } finally {
    loading.value = false;
  }
}

/** Runs an action that changes variants: one at a time, with the message of its result, then reloads. Asks before unsaved input is lost. */
async function run(action: () => Promise<string | null>, articleChanged = true): Promise<void> {
  if (!await confirmEdits()) {
    return;
  }
  busy.value = true;
  stopRequested.value = false;
  message.value = null;
  try {
    const text = await action();
    if (text !== null) {
      message.value = { type: stopRequested.value ? 'info' : 'success', text: stopRequested.value ? `${text} ${t('variants.stopped')}` : text };
    }
  } catch (error) {
    message.value = { type: 'error', text: errorText(error) };
  } finally {
    progress.value = null;
    busy.value = false;
    await Promise.all([loadConfigurator().catch(() => undefined), loadPlan().catch(() => undefined), loadList()]);
    if (articleChanged) {
      emit('article-changed');
    }
  }
}

function ask(text: string[], action: () => Promise<void>): void {
  confirmDialog.value = { text, action };
}

async function confirmed(): Promise<void> {
  const dialog = confirmDialog.value;
  confirmDialog.value = null;
  if (dialog) {
    await dialog.action();
  }
}

// Configurator

function addGroup(id: number | null): void {
  if (id !== null && !edit.value.groups.some((group) => group.id === id)) {
    edit.value.groups = [...edit.value.groups, { id, options: [] }];
  }
  groupToAdd.value = null;
}

function removeGroup(index: number): void {
  edit.value.groups = edit.value.groups.filter((_, position) => position !== index);
}

function moveGroup(index: number, delta: -1 | 1): void {
  edit.value.groups = moveItem(edit.value.groups, index, delta);
}

function setGroupOptions(index: number, ids: number[]): void {
  const group = edit.value.groups[index];
  if (!group) {
    return;
  }
  // Newly chosen options are appended in the order of the shop; chosen ones keep their place
  const positions = new Map((groupsById.value.get(group.id)?.options ?? []).map((option) => [option.id, option.position]));
  const kept = group.options.filter((id) => ids.includes(id));
  const added = ids.filter((id) => !kept.includes(id)).sort((a, b) => (positions.get(a) ?? 0) - (positions.get(b) ?? 0));
  edit.value.groups = edit.value.groups.map((item, position) => (position === index ? { ...item, options: [...kept, ...added] } : item));
}

function moveOption(index: number, optionIndex: number, delta: -1 | 1): void {
  edit.value.groups = edit.value.groups.map((item, position) => (position === index ? { ...item, options: moveItem(item.options, optionIndex, delta) } : item));
}

function groupOptionItems(groupId: number): Array<{ title: string; value: number }> {
  return (groupsById.value.get(groupId)?.options ?? []).map((option) => ({ title: option.name, value: option.id }));
}

async function createGroup(): Promise<void> {
  const name = newGroupName.value.trim();
  if (name === '') {
    return;
  }
  try {
    const group = await session.api().post<ConfiguratorGroup>('/articles/configurator/groups', { name });
    allGroups.value = [...allGroups.value, group];
    addGroup(group.id);
    newGroupName.value = '';
    configErrors.value = {};
  } catch (error) {
    configErrors.value = { newGroup: errorText(error) };
  }
}

async function createOption(groupId: number, index: number): Promise<void> {
  const name = (newOptionNames.value[groupId] ?? '').trim();
  if (name === '') {
    return;
  }
  try {
    const option = await session.api().post<ConfiguratorGroup['options'][number]>(`/articles/configurator/groups/${groupId}/options`, { name });
    allGroups.value = allGroups.value.map((group) => (group.id === groupId ? { ...group, options: [...group.options, option] } : group));
    setGroupOptions(index, [...(edit.value.groups[index]?.options ?? []), option.id]);
    newOptionNames.value = { ...newOptionNames.value, [groupId]: '' };
    configErrors.value = {};
  } catch (error) {
    configErrors.value = { [`option.${groupId}`]: errorText(error) };
  }
}

function addDependency(): void {
  const { parentId, childId } = newDependency.value;
  if (parentId === null || childId === null || parentId === childId) {
    return;
  }
  const exists = edit.value.dependencies.some((rule) => (rule.parentId === parentId && rule.childId === childId) || (rule.parentId === childId && rule.childId === parentId));
  if (!exists) {
    edit.value.dependencies = [...edit.value.dependencies, { parentId, childId }];
  }
  newDependency.value = { parentId: null, childId: null };
}

function addPriceVariation(): void {
  if (newVariation.value.options.length === 0 || newVariation.value.variation.trim() === '') {
    return;
  }
  edit.value.priceVariations = [...edit.value.priceVariations, { ...newVariation.value, options: [...newVariation.value.options] }];
  newVariation.value = { options: [], variation: '', isGross: true };
}

function optionsText(ids: readonly number[]): string {
  return ids.map((id) => optionNames.value.get(id) ?? String(id)).join(' + ');
}

async function saveConfigurator(extra: Record<string, unknown> = {}): Promise<boolean> {
  busy.value = true;
  message.value = null;
  configErrors.value = {};
  try {
    applyConfigurator(await session.api().put<ArticleConfigurator>(`/articles/${props.articleId}/configurator`, { ...configuratorBody(edit.value), ...extra }));
    await loadPlan();
    emit('article-changed');
    return true;
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      configErrors.value = Object.fromEntries(error.problem.errors.map((item) => [item.field, item.code]));
    }
    message.value = { type: 'error', text: errorText(error) };
    return false;
  } finally {
    busy.value = false;
  }
}

async function save(): Promise<void> {
  if (await saveConfigurator()) {
    message.value = { type: 'success', text: t('variants.configurator.saved') };
  }
}

async function storeSet(): Promise<void> {
  const dialog = setDialog.value;
  if (!dialog || dialog.name.trim() === '') {
    return;
  }
  setDialog.value = null;
  if (await saveConfigurator({ name: dialog.name.trim(), public: dialog.public })) {
    sets.value = (await session.api().get<{ sets: ConfiguratorSet[] }>('/articles/configurator/sets')).sets;
    message.value = { type: 'success', text: t('variants.sets.stored', { name: dialog.name.trim() }) };
  }
}

function loadSet(): void {
  const set = sets.value.find((item) => item.id === setToLoad.value);
  if (!set) {
    return;
  }
  const text = [t('variants.sets.loadConfirm', { name: set.name })];
  if (otherVariants.value > 0) {
    text.push(t('variants.sets.loadDeletes', { count: otherVariants.value }));
  }
  ask(text, () => run(async () => {
    await deleteInSteps('all');
    applyConfigurator(await session.api().post<ArticleConfigurator>(`/articles/${props.articleId}/configurator/load-set`, { setId: set.id }));
    setToLoad.value = null;
    return t('variants.sets.loaded', { name: set.name });
  }));
}

// Generating, deleting and the other steps

async function deleteInSteps(scope: 'all' | 'outdated'): Promise<number> {
  let deleted = 0;
  for (;;) {
    const result = await session.api().post<VariantDeleteResult>(`/articles/${props.articleId}/variants/delete`, { scope, limit: 50 });
    deleted += result.deleted.length;
    progress.value = { label: t('variants.list.deleting', { remaining: result.remaining }), done: deleted, total: Math.max(1, deleted + result.remaining) };
    if (result.remaining === 0 || result.deleted.length === 0 || stopRequested.value) {
      return deleted;
    }
  }
}

function generate(): void {
  const current = plan.value;
  if (!current || current.tooMany || configDirty.value) {
    return;
  }
  const text: string[] = [];
  if (current.combinations > current.confirmAbove) {
    text.push(t('variants.generate.confirmMany', { count: current.combinations }));
  }
  if (generation.value.mode === 'replace' && current.otherVariants > 0) {
    text.push(t('variants.generate.confirmReplace', { count: current.otherVariants }));
  }
  if (generation.value.mode === 'merge' && current.outdatedVariants > 0) {
    text.push(t('variants.generate.confirmOutdated', { count: current.outdatedVariants }));
  }
  const action = (): Promise<void> => run(async () => {
    if (generation.value.mode === 'replace' && current.otherVariants > 0) {
      await deleteInSteps('all');
    } else if (generation.value.mode === 'merge' && current.outdatedVariants > 0) {
      await deleteInSteps('outdated');
    }
    if (stopRequested.value) {
      return null;
    }
    const created: number[] = [];
    const failed: string[] = [];
    let skipped = 0;
    await runSteps<VariantGenerateStep>(
      (offset) => session.api().post<VariantGenerateStep>(`/articles/${props.articleId}/variants/generate`, {
        mode: generation.value.mode,
        offset,
        limit: 50,
        confirmed: true,
        numberPattern: generation.value.numberPattern,
        copy: generation.value.copy,
      }),
      (step) => {
        created.push(...step.created);
        failed.push(...step.errors.map((error) => error.number));
        skipped += step.skipped;
        progress.value = { label: t('variants.generate.running', { done: Math.min(step.offset, step.total), total: step.total }), done: Math.min(step.offset, step.total), total: Math.max(1, step.total) };
      },
      () => stopRequested.value,
    );
    if (created.length > 0) {
      emit('variants-generated', created);
    }
    const parts = [t('variants.generate.done', { created: created.length, skipped })];
    if (failed.length > 0) {
      parts.push(t('variants.generate.errors', { count: failed.length, numbers: failed.slice(0, 5).join(', ') }));
    }
    return parts.join(' ');
  });
  if (text.length > 0) {
    ask(text, action);
  } else {
    void action();
  }
}

function deleteVariants(ids: number[]): void {
  if (ids.length === 0) {
    return;
  }
  ask([t('variants.list.deleteConfirm', { count: ids.length })], () => run(async () => {
    const result = await session.api().post<VariantDeleteResult>(`/articles/${props.articleId}/variants/delete`, { variantIds: ids });
    selected.value = [];
    return t('variants.list.deleted', { count: result.deleted.length });
  }));
}

function deleteAll(): void {
  ask([t('variants.list.deleteAllConfirm', { count: otherVariants.value })], () => run(async () => {
    const count = await deleteInSteps('all');
    selected.value = [];
    return t('variants.list.deleted', { count });
  }));
}

function makeMain(row: ArticleVariantRow): void {
  void run(async () => {
    await session.api().post(`/articles/${props.articleId}/variants/${row.id}/main`);
    return t('variants.list.mainSet', { number: row.number });
  });
}

async function saveRows(): Promise<void> {
  const sent = changedRows.value;
  if (sent.length === 0) {
    return;
  }
  busy.value = true;
  message.value = null;
  try {
    const result = await session.api().post<{ variants: number[]; articleChanged: string | null }>(`/articles/${props.articleId}/variants/batch`, { variants: sent });
    message.value = { type: 'success', text: t('variants.list.rowsSaved', { count: result.variants.length }) };
    await loadList();
    if (result.articleChanged !== null) {
      emit('article-changed');
    }
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      rowErrors.value = batchErrors(sent, error.problem.errors);
      message.value = { type: 'error', text: t('variants.list.rowsInvalid') };
    } else {
      message.value = { type: 'error', text: errorText(error) };
    }
  } finally {
    busy.value = false;
  }
}

function discardRows(): void {
  rowEdits.value = Object.fromEntries(rows.value.map((row) => [row.id, rowEdit(row)]));
  rowErrors.value = {};
}

function rowError(id: number, field: string): string[] {
  return fieldErrorText(rowErrors.value[id]?.[field], field === 'number' ? 'article.numberError' : 'article.error');
}

function applyBulk(): void {
  const dialog = bulkDialog.value;
  const ids = [...selected.value];
  bulkDialog.value = null;
  if (!dialog || ids.length === 0) {
    return;
  }
  const sent = bulkRows(ids, dialog);
  if (sent.length === 0) {
    return;
  }
  void run(async () => {
    const result = await session.api().post<{ variants: number[] }>(`/articles/${props.articleId}/variants/batch`, { variants: sent });
    return t('variants.bulk.done', { count: result.variants.length });
  });
}

function renumber(): void {
  const dialog = numbersDialog.value;
  if (!dialog || !validPattern(dialog.pattern, false)) {
    return;
  }
  numbersDialog.value = null;
  void run(async () => {
    let changed = 0;
    const failed: string[] = [];
    await runSteps<VariantNumbersStep>(
      (offset) => session.api().post<VariantNumbersStep>(`/articles/${props.articleId}/variants/numbers`, { pattern: dialog.pattern, offset, limit: 50 }),
      (step) => {
        changed += step.changed;
        failed.push(...step.errors.map((error) => error.number));
        progress.value = { label: t('variants.numbers.running', { done: Math.min(step.offset, step.total), total: step.total }), done: Math.min(step.offset, step.total), total: Math.max(1, step.total) };
      },
      () => stopRequested.value,
    );
    const parts = [t('variants.numbers.done', { count: changed })];
    if (failed.length > 0) {
      parts.push(t('variants.numbers.errors', { count: failed.length, numbers: failed.slice(0, 5).join(', ') }));
    }
    return parts.join(' ');
  });
}

function applyMainData(): void {
  const dialog = mappingDialog.value;
  if (!dialog || (dialog.fields.length === 0 && !dialog.translations)) {
    return;
  }
  mappingDialog.value = null;
  const ids = dialog.onlySelected ? selected.value.filter((id) => id !== configurator.value?.mainVariantId) : null;
  void run(async () => {
    let processed = 0;
    await runSteps<VariantStep & { processed: number }>(
      (offset) => session.api().post<VariantStep & { processed: number }>(`/articles/${props.articleId}/variants/apply-main-data`, {
        fields: dialog.fields,
        translations: dialog.translations,
        ...(ids !== null ? { variantIds: ids } : { offset, limit: 50 }),
      }),
      (step) => {
        processed += step.processed;
        progress.value = { label: t('variants.mapping.running', { done: Math.min(step.offset, step.total), total: step.total }), done: Math.min(step.offset, step.total), total: Math.max(1, step.total) };
      },
      () => stopRequested.value,
    );
    return t('variants.mapping.done', { count: processed });
  });
}

// Variant dialog

async function openVariant(id: number): Promise<void> {
  message.value = null;
  try {
    const detail = await session.api().get<ArticleVariantDetail>(`/articles/${props.articleId}/variants/${id}`);
    const variantEdit = variantEditState(detail, locale.value);
    const prices = priceState(detail.prices, locale.value);
    variantDialog.value = {
      detail,
      edit: variantEdit,
      original: variantBody(variantEdit),
      active: detail.active,
      prices,
      originalPrices: JSON.stringify(pricesBody(prices, props.options.customerGroups.map((group) => group.key))),
      attributes: initialValues(attributeFormFields(props.options.attributes.fields, detail.attributes)),
      errors: { article: {}, attributes: {}, prices: {} },
      saving: false,
    };
  } catch (error) {
    message.value = { type: 'error', text: errorText(error) };
  }
}

const dialogAttributeFields = computed(() => (variantDialog.value ? attributeFormFields(props.options.attributes.fields, variantDialog.value.detail.attributes) : []));
const dialogRequired = computed(() => props.options.customerGroups.filter((group) => group.requiresPrices).map((group) => group.key));
const dialogPriceErrors = computed(() => (variantDialog.value ? { ...variantDialog.value.errors.prices, ...priceErrors(variantDialog.value.prices, dialogRequired.value) } : {}));

function dialogFieldError(field: string): string[] {
  return fieldErrorText(variantDialog.value?.errors.article[field], field === 'number' ? 'article.numberError' : 'article.error');
}

/** What the dialog would save; empty without a change. */
const variantRequest = computed<Record<string, unknown>>(() => {
  const dialog = variantDialog.value;
  if (!dialog) {
    return {};
  }
  const request: Record<string, unknown> = changedFields(dialog.original, variantBody(dialog.edit));
  if (dialog.active !== dialog.detail.active) {
    request.active = dialog.active;
  }
  const sentPrices = pricesBody(dialog.prices, props.options.customerGroups.map((group) => group.key));
  if (JSON.stringify(sentPrices) !== dialog.originalPrices) {
    request.prices = sentPrices;
  }
  const attributes = changedValues(dialogAttributeFields.value, dialog.attributes);
  if (Object.keys(attributes).length > 0) {
    request.attributes = attributes;
  }

  return request;
});

async function saveVariant(): Promise<void> {
  const dialog = variantDialog.value;
  if (!dialog) {
    return;
  }
  if (Object.keys(priceErrors(dialog.prices, dialogRequired.value)).length > 0) {
    return;
  }
  const request = variantRequest.value;
  if (Object.keys(request).length === 0) {
    variantDialog.value = null;
    return;
  }
  dialog.saving = true;
  try {
    const saved = await session.api().put<ArticleVariantDetail>(`/articles/${props.articleId}/variants/${dialog.detail.id}`, request);
    variantDialog.value = null;
    message.value = { type: 'success', text: t('variants.detail.saved', { number: saved.number }) };
    await loadList(true);
    if (saved.mainVariant) {
      emit('article-changed');
    }
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      dialog.errors = splitErrors(error.problem.errors, (request.prices as Array<Record<string, unknown>> | undefined) ?? []);
    } else {
      dialog.errors = { article: { '': 'invalid' }, attributes: {}, prices: {} };
      message.value = { type: 'error', text: errorText(error) };
    }
  } finally {
    dialog.saving = false;
  }
}

async function updateList(next: { page: number; itemsPerPage: number; sortBy: Array<{ key: string; order: 'asc' | 'desc' }> }): Promise<void> {
  const [stored, wanted] = [listOptions.value, { page: next.page, itemsPerPage: next.itemsPerPage, sortBy: next.sortBy }];
  if (JSON.stringify(wanted) === JSON.stringify(stored)) {
    return;
  }
  listOptions.value = wanted;
  if (!await confirmRows()) {
    // the table has moved on already; this takes it back
    await nextTick();
    listOptions.value = stored;
    return;
  }
  void loadList();
}

let searchTimer: ReturnType<typeof setTimeout> | undefined;
let searched = '';
watch(search, () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(async () => {
    if ((search.value ?? '') === searched) {
      return;
    }
    if (!await confirmRows()) {
      // the field shows what the list was searched for
      search.value = searched;
      return;
    }
    searched = search.value ?? '';
    listOptions.value = { ...listOptions.value, page: 1 };
    void loadList();
  }, 300);
});

onMounted(loadAll);
</script>

<template>
  <v-card class="mb-4">
    <v-card-title tag="h2">{{ t('variants.title') }}</v-card-title>
    <v-card-text>
      <p class="text-body-2 mb-3">{{ t('variants.intro') }}</p>
      <v-alert v-if="articleDirty && canSave" type="info" variant="tonal" density="compact" class="mb-3">{{ t('variants.unsavedArticle') }}</v-alert>
      <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" closable @click:close="message = null">{{ message.text }}</v-alert>
      <div v-if="progress" class="mb-3" role="status">
        <div class="d-flex align-center ga-2 mb-1">
          <span class="text-body-2">{{ progress.label }}</span>
          <v-spacer />
          <v-btn size="small" variant="text" :disabled="stopRequested" @click="stopRequested = true">{{ t('variants.stop') }}</v-btn>
        </div>
        <v-progress-linear :model-value="(progress.done / progress.total) * 100" color="primary" height="6" rounded />
      </div>
      <v-progress-linear v-if="loading" indeterminate class="mb-3" :aria-label="t('variants.loading')" />

      <template v-if="configurator">
        <!-- Configurator -->
        <section class="mb-6" aria-labelledby="variants-configurator">
          <h2 id="variants-configurator" class="mb-2">{{ t('variants.configurator.title') }}</h2>
          <v-form :readonly="!editable" @submit.prevent>
            <v-row density="compact">
              <v-col cols="12" md="4">
                <v-select v-model="edit.type" :items="typeItems" :label="t('variants.configurator.type')" :error-messages="fieldErrorText(configErrors.type)" />
              </v-col>
              <v-col cols="12" md="8" class="d-flex align-center flex-wrap ga-2">
                <v-select
                  v-model="setToLoad"
                  :items="setItems"
                  :label="t('variants.sets.choose')"
                  :no-data-text="t('variants.sets.none')"
                  clearable
                  hide-details
                  density="compact"
                  class="set-select"
                />
                <v-btn variant="tonal" size="small" :disabled="!editable || setToLoad === null" @click="loadSet">{{ t('variants.sets.load') }}</v-btn>
                <v-btn variant="text" size="small" :disabled="!editable || edit.groups.length === 0" @click="setDialog = { name: configurator.set?.name ?? '', public: true }">{{ t('variants.sets.store') }}</v-btn>
              </v-col>
            </v-row>

            <h3 class="mt-2">{{ t('variants.configurator.groups') }}</h3>
            <p class="text-caption mb-2">{{ t('variants.configurator.order') }}</p>
            <p v-if="edit.groups.length === 0" class="text-body-2">{{ t('variants.configurator.noGroups') }}</p>
            <v-sheet v-for="(group, index) in edit.groups" :key="group.id" border rounded class="pa-3 mb-2">
              <div class="d-flex align-center ga-1 mb-2">
                <strong>{{ groupsById.get(group.id)?.name ?? group.id }}</strong>
                <v-spacer />
                <template v-if="editable">
                  <v-btn :icon="mdiArrowUp" size="small" variant="text" :disabled="index === 0" :aria-label="t('variants.configurator.groupUp', { group: groupsById.get(group.id)?.name ?? '' })" @click="moveGroup(index, -1)" />
                  <v-btn :icon="mdiArrowDown" size="small" variant="text" :disabled="index === edit.groups.length - 1" :aria-label="t('variants.configurator.groupDown', { group: groupsById.get(group.id)?.name ?? '' })" @click="moveGroup(index, 1)" />
                  <v-btn :icon="mdiClose" size="small" variant="text" :aria-label="t('variants.configurator.removeGroup', { group: groupsById.get(group.id)?.name ?? '' })" @click="removeGroup(index)" />
                </template>
              </div>
              <v-autocomplete
                :model-value="group.options"
                :items="groupOptionItems(group.id)"
                :label="t('variants.configurator.groupOptions', { group: groupsById.get(group.id)?.name ?? '' })"
                multiple
                chips
                closable-chips
                density="compact"
                :error-messages="group.options.length === 0 ? [t('variants.configurator.emptyGroup')] : fieldErrorText(configErrors[`groups.${index}.options`])"
                @update:model-value="setGroupOptions(index, $event)"
              />
              <div v-if="editable && group.options.length > 1" class="d-flex flex-wrap ga-1 mb-2">
                <v-chip v-for="(optionId, optionIndex) in group.options" :key="optionId" size="small" variant="outlined">
                  <v-btn :icon="mdiArrowLeft" size="x-small" variant="text" :disabled="optionIndex === 0" :aria-label="t('variants.configurator.optionUp', { option: optionNames.get(optionId) ?? '' })" @click="moveOption(index, optionIndex, -1)" />
                  {{ optionNames.get(optionId) }}
                  <v-btn :icon="mdiArrowRight" size="x-small" variant="text" :disabled="optionIndex === group.options.length - 1" :aria-label="t('variants.configurator.optionDown', { option: optionNames.get(optionId) ?? '' })" @click="moveOption(index, optionIndex, 1)" />
                </v-chip>
              </div>
              <div v-if="editable" class="d-flex align-start ga-2">
                <v-text-field
                  v-model="newOptionNames[group.id]"
                  :label="t('variants.configurator.newOption', { group: groupsById.get(group.id)?.name ?? '' })"
                  density="compact"
                  :error-messages="configErrors[`option.${group.id}`] ? [configErrors[`option.${group.id}`]!] : []"
                  @keydown.enter.prevent="createOption(group.id, index)"
                />
                <v-btn variant="tonal" size="small" class="mt-1" :prepend-icon="mdiPlus" :disabled="!(newOptionNames[group.id] ?? '').trim()" @click="createOption(group.id, index)">{{ t('variants.configurator.addOption') }}</v-btn>
              </div>
            </v-sheet>
            <v-row v-if="editable" density="compact" class="mt-1">
              <v-col cols="12" md="6">
                <v-autocomplete v-model="groupToAdd" :items="availableGroups" :label="t('variants.configurator.addGroup')" density="compact" clearable @update:model-value="addGroup($event)" />
              </v-col>
              <v-col cols="12" md="6" class="d-flex align-start ga-2">
                <v-text-field
                  v-model="newGroupName"
                  :label="t('variants.configurator.newGroupName')"
                  density="compact"
                  :error-messages="configErrors.newGroup ? [configErrors.newGroup] : []"
                  @keydown.enter.prevent="createGroup"
                />
                <v-btn variant="tonal" size="small" class="mt-1" :prepend-icon="mdiPlus" :disabled="newGroupName.trim() === ''" @click="createGroup">{{ t('variants.configurator.newGroup') }}</v-btn>
              </v-col>
            </v-row>

            <!-- Dependencies -->
            <h3 class="mt-4">{{ t('variants.rules.dependencies') }}</h3>
            <p class="text-caption mb-2">{{ t('variants.rules.dependenciesHint') }}</p>
            <v-table v-if="edit.dependencies.length > 0" density="compact" class="mb-2">
              <caption class="d-sr-only">{{ t('variants.rules.dependencies') }}</caption>
              <thead>
                <tr>
                  <th scope="col">{{ t('variants.rules.parent') }}</th>
                  <th scope="col">{{ t('variants.rules.child') }}</th>
                  <th scope="col"><span class="d-sr-only">{{ t('variants.list.actions') }}</span></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(rule, index) in edit.dependencies" :key="`${rule.parentId}-${rule.childId}`">
                  <td>{{ optionsText([rule.parentId]) }}</td>
                  <td>{{ optionsText([rule.childId]) }}</td>
                  <td class="text-end">
                    <v-btn
                      v-if="editable"
                      :icon="mdiDelete"
                      size="small"
                      variant="text"
                      :aria-label="t('variants.rules.removeDependency', { parent: optionsText([rule.parentId]), child: optionsText([rule.childId]) })"
                      @click="edit.dependencies = edit.dependencies.filter((_, position) => position !== index)"
                    />
                  </td>
                </tr>
              </tbody>
            </v-table>
            <p v-else class="text-body-2 mb-2">{{ t('variants.rules.noDependencies') }}</p>
            <v-row v-if="editable" density="compact">
              <v-col cols="12" md="6" lg>
                <v-select v-model="newDependency.parentId" :items="selectedOptionItems" :label="t('variants.rules.parent')" density="compact" clearable />
              </v-col>
              <v-col cols="12" md="6" lg>
                <v-select v-model="newDependency.childId" :items="selectedOptionItems" :label="t('variants.rules.child')" density="compact" clearable />
              </v-col>
              <v-col cols="12" lg="auto">
                <v-btn variant="tonal" size="small" class="mt-1" :prepend-icon="mdiPlus" :disabled="newDependency.parentId === null || newDependency.childId === null" @click="addDependency">{{ t('variants.rules.addDependency') }}</v-btn>
              </v-col>
            </v-row>

            <!-- Surcharges -->
            <h3 class="mt-4">{{ t('variants.rules.priceVariations') }}</h3>
            <p class="text-caption mb-2">{{ t('variants.rules.priceVariationsHint') }}</p>
            <v-table v-if="edit.priceVariations.length > 0" density="compact" class="mb-2">
              <caption class="d-sr-only">{{ t('variants.rules.priceVariations') }}</caption>
              <thead>
                <tr>
                  <th scope="col">{{ t('variants.rules.options') }}</th>
                  <th scope="col">{{ t('variants.rules.variation') }}</th>
                  <th scope="col">{{ t('variants.rules.gross') }}</th>
                  <th scope="col"><span class="d-sr-only">{{ t('variants.list.actions') }}</span></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(rule, index) in edit.priceVariations" :key="index">
                  <td>{{ optionsText(rule.options) }}</td>
                  <td>
                    <v-text-field
                      v-model="rule.variation"
                      :label="t('variants.rules.variation')"
                      inputmode="decimal"
                      density="compact"
                      hide-details="auto"
                      :error-messages="fieldErrorText(configErrors[`priceVariations.${index}.variation`])"
                    />
                  </td>
                  <td><v-checkbox v-model="rule.isGross" :aria-label="t('variants.rules.gross')" hide-details density="compact" /></td>
                  <td class="text-end">
                    <v-btn
                      v-if="editable"
                      :icon="mdiDelete"
                      size="small"
                      variant="text"
                      :aria-label="t('variants.rules.removePriceVariation', { options: optionsText(rule.options) })"
                      @click="edit.priceVariations = edit.priceVariations.filter((_, position) => position !== index)"
                    />
                  </td>
                </tr>
              </tbody>
            </v-table>
            <p v-else class="text-body-2 mb-2">{{ t('variants.rules.noPriceVariations') }}</p>
            <v-row v-if="editable" density="compact">
              <v-col cols="12" lg>
                <v-select v-model="newVariation.options" :items="selectedOptionItems" :label="t('variants.rules.options')" multiple chips density="compact" />
              </v-col>
              <v-col cols="6" md="4" lg="2">
                <v-text-field v-model="newVariation.variation" :label="t('variants.rules.variation')" inputmode="decimal" density="compact" />
              </v-col>
              <v-col cols="6" md="4" lg="2">
                <v-switch v-model="newVariation.isGross" :label="newVariation.isGross ? t('variants.rules.gross') : t('variants.rules.net')" color="primary" density="compact" hide-details />
              </v-col>
              <v-col cols="12" md="auto">
                <v-btn variant="tonal" size="small" class="mt-1" :prepend-icon="mdiPlus" :disabled="newVariation.options.length === 0 || newVariation.variation.trim() === ''" @click="addPriceVariation">{{ t('variants.rules.addPriceVariation') }}</v-btn>
              </v-col>
            </v-row>

            <div class="d-flex align-center flex-wrap ga-2 mt-3">
              <span class="text-body-2">{{ t('variants.configurator.combinations', { count: combinations }) }}</span>
              <v-chip v-if="configDirty" size="small" color="warning" variant="tonal">{{ t('variants.configurator.unsaved') }}</v-chip>
              <v-spacer />
              <v-btn v-if="canSave" color="primary" :disabled="!configDirty || busy" @click="save">{{ t('variants.configurator.save') }}</v-btn>
            </div>
          </v-form>
        </section>

        <!-- Generating -->
        <section v-if="canSave" class="mb-6" aria-labelledby="variants-generate">
          <h2 id="variants-generate" class="mb-2">{{ t('variants.generate.title') }}</h2>
          <p v-if="plan" class="text-body-2 mb-2">
            {{ plan.excluded === null ? t('variants.generate.planUnknown', { combinations: plan.combinations }) : t('variants.generate.plan', { combinations: plan.combinations, excluded: plan.excluded, existing: plan.existing ?? 0 }) }}
          </p>
          <v-alert v-if="plan?.tooMany" type="error" variant="tonal" density="compact" class="mb-2">{{ t('variants.generate.tooMany', { max: plan.maxCombinations }) }}</v-alert>
          <v-alert v-if="plan?.mainVariantOutdated && generation.mode === 'merge'" type="warning" variant="tonal" density="compact" class="mb-2">{{ t('variants.generate.mainOutdated') }}</v-alert>
          <v-alert v-if="configDirty" type="info" variant="tonal" density="compact" class="mb-2">{{ t('variants.generate.unsavedConfigurator') }}</v-alert>
          <v-radio-group v-model="generation.mode" :label="t('variants.generate.mode')" density="compact" :disabled="busy">
            <v-radio value="merge" :label="t('variants.generate.merge')" />
            <v-radio value="replace" :label="t('variants.generate.replace')" />
          </v-radio-group>
          <fieldset class="copy-fields mb-2">
            <legend class="text-body-2">{{ t('variants.generate.copy') }}</legend>
            <div class="d-flex flex-wrap ga-4">
              <v-checkbox v-for="field in COPY_FIELDS" :key="field" v-model="generation.copy[field]" :label="t(`variants.generate.copyFields.${field}`)" density="compact" hide-details :disabled="busy" />
            </div>
            <p class="text-caption mt-1">{{ t('variants.generate.pricesAlways') }}</p>
          </fieldset>
          <v-text-field
            v-model="generation.numberPattern"
            :label="t('variants.generate.numberPattern')"
            :hint="t('variants.generate.numberPatternHint', patternParams)"
            persistent-hint
            density="compact"
            class="pattern mb-2"
            :disabled="busy"
            :error-messages="validPattern(generation.numberPattern, true) ? [] : [t('variants.numbers.invalid', patternParams)]"
          />
          <p class="text-caption mb-2">{{ t('variants.generate.imagesLater') }}</p>
          <v-btn
            color="primary"
            :loading="busy && progress !== null"
            :disabled="busy || configDirty || !plan || plan.tooMany || plan.combinations === 0 || !validPattern(generation.numberPattern, true) || (plan.mainVariantOutdated && generation.mode === 'merge')"
            @click="generate"
          >
            {{ t('variants.generate.start') }}
          </v-btn>
        </section>
      </template>

      <!-- Variant list -->
      <section aria-labelledby="variants-list">
        <h2 id="variants-list" class="mb-2">{{ t('variants.list.title') }}</h2>
        <div class="d-flex align-center flex-wrap ga-2 mb-2">
          <v-text-field v-model="search" :label="t('variants.list.search')" density="compact" hide-details clearable class="search" />
          <v-spacer />
          <template v-if="canSave">
            <span v-if="selected.length > 0" class="text-body-2">{{ t('variants.list.selected', { count: selected.length }) }}</span>
            <v-btn size="small" variant="tonal" :disabled="busy || selected.length === 0" @click="bulkDialog = { active: null, inStock: null, shippingTime: null, additionalText: null }">{{ t('variants.list.bulk') }}</v-btn>
            <v-btn size="small" variant="tonal" :disabled="busy || otherVariants === 0" @click="mappingDialog = { fields: [], translations: false, onlySelected: selected.length > 0 }">{{ t('variants.list.mapping') }}</v-btn>
            <v-btn size="small" variant="tonal" :disabled="busy || otherVariants === 0" @click="numbersDialog = { pattern: DEFAULT_PATTERN }">{{ t('variants.list.numbers') }}</v-btn>
          </template>
          <template v-if="canDelete">
            <v-btn size="small" variant="tonal" color="error" :disabled="busy || selected.length === 0" @click="deleteVariants(selected.filter((id) => id !== configurator?.mainVariantId))">{{ t('variants.list.deleteSelected') }}</v-btn>
            <v-btn size="small" variant="text" color="error" :disabled="busy || otherVariants === 0" @click="deleteAll">{{ t('variants.list.deleteAll') }}</v-btn>
          </template>
        </div>
        <v-data-table-server
          v-model="selected"
          :headers="headers"
          :items="rows"
          :items-length="total"
          :loading="listLoading"
          :page="listOptions.page"
          :items-per-page="listOptions.itemsPerPage"
          :sort-by="listOptions.sortBy"
          :items-per-page-options="[10, 25, 50, 100]"
          :show-select="canSave || canDelete"
          item-value="id"
          density="compact"
          :no-data-text="t('variants.list.none')"
          @update:options="updateList"
        >
          <template #[`item.number`]="{ item }">
            <div class="d-flex align-center ga-1">
              <v-icon v-if="item.mainVariant" :icon="mdiStar" size="small" color="primary" :aria-label="t('variants.list.main')" :title="t('variants.list.main')" />
              <v-text-field
                v-if="editable && rowEdits[item.id]"
                v-model="rowEdits[item.id]!.number"
                :aria-label="t('variants.list.rowLabel', { field: t('variants.list.number'), number: item.number })"
                density="compact"
                hide-details="auto"
                class="cell"
                :error-messages="rowError(item.id, 'number')"
              />
              <span v-else>{{ item.number }}</span>
            </div>
          </template>
          <template #[`item.additionalText`]="{ item }">
            <v-text-field
              v-if="editable && rowEdits[item.id]"
              v-model="rowEdits[item.id]!.additionalText"
              :aria-label="t('variants.list.rowLabel', { field: t('variants.list.additionalText'), number: item.number })"
              density="compact"
              hide-details="auto"
              class="cell"
              :error-messages="rowError(item.id, 'additionalText')"
            />
            <span v-else>{{ item.additionalText ?? '' }}</span>
          </template>
          <template #[`item.active`]="{ item }">
            <v-checkbox
              v-if="rowEdits[item.id]"
              v-model="rowEdits[item.id]!.active"
              :readonly="!editable"
              :aria-label="t('variants.list.rowLabel', { field: t('variants.list.active'), number: item.number })"
              density="compact"
              hide-details
            />
          </template>
          <template #[`item.inStock`]="{ item }">
            <v-text-field
              v-if="editable && rowEdits[item.id]"
              v-model="rowEdits[item.id]!.inStock"
              :aria-label="t('variants.list.rowLabel', { field: t('variants.list.inStock'), number: item.number })"
              inputmode="numeric"
              density="compact"
              hide-details="auto"
              class="cell narrow"
              :error-messages="rowError(item.id, 'inStock')"
            />
            <span v-else>{{ item.inStock }}</span>
          </template>
          <template #[`item.price`]="{ item }">
            <v-btn
              variant="text"
              size="small"
              :title="t('variants.list.priceHint', { group: priceGroupName, mode: listMeta.taxInput ? t('variants.list.gross') : t('variants.list.net') })"
              :aria-label="`${formatAmount(item.price)}${item.priceRows > 1 ? ` (${item.priceRows})` : ''}, ${t('variants.list.edit', { number: item.number })}`"
              @click="openVariant(item.id)"
            >
              {{ formatAmount(item.price) }}<span v-if="item.priceRows > 1" class="text-caption ms-1">({{ item.priceRows }})</span>
            </v-btn>
          </template>
          <template #[`item.ean`]="{ item }">
            <v-text-field
              v-if="editable && rowEdits[item.id]"
              v-model="rowEdits[item.id]!.ean"
              :aria-label="t('variants.list.rowLabel', { field: t('variants.list.ean'), number: item.number })"
              density="compact"
              hide-details="auto"
              class="cell"
              :error-messages="rowError(item.id, 'ean')"
            />
            <span v-else>{{ item.ean ?? '' }}</span>
          </template>
          <template #[`item.shippingTime`]="{ item }">
            <v-text-field
              v-if="editable && rowEdits[item.id]"
              v-model="rowEdits[item.id]!.shippingTime"
              :aria-label="t('variants.list.rowLabel', { field: t('variants.list.shippingTime'), number: item.number })"
              density="compact"
              hide-details="auto"
              class="cell narrow"
              :error-messages="rowError(item.id, 'shippingTime')"
            />
            <span v-else>{{ item.shippingTime ?? '' }}</span>
          </template>
          <template #[`item.actions`]="{ item }">
            <div class="d-flex">
              <v-btn :icon="mdiPencil" variant="text" size="small" :aria-label="t('variants.list.edit', { number: item.number })" :title="t('variants.list.edit', { number: item.number })" @click="openVariant(item.id)" />
              <v-btn
                v-if="canSave && !item.mainVariant"
                :icon="mdiStarOutline"
                variant="text"
                size="small"
                :disabled="busy"
                :aria-label="t('variants.list.makeMain', { number: item.number })"
                :title="t('variants.list.makeMain', { number: item.number })"
                @click="makeMain(item)"
              />
              <v-btn
                v-if="canDelete && !item.mainVariant"
                :icon="mdiDelete"
                variant="text"
                size="small"
                :disabled="busy"
                :aria-label="t('variants.list.delete', { number: item.number })"
                :title="t('variants.list.delete', { number: item.number })"
                @click="deleteVariants([item.id])"
              />
            </div>
          </template>
        </v-data-table-server>
        <div v-if="canSave && changedRows.length > 0" class="d-flex justify-end ga-2 mt-2">
          <v-btn variant="text" :disabled="busy" @click="discardRows">{{ t('variants.list.discardRows') }}</v-btn>
          <v-btn color="primary" :loading="busy" @click="saveRows">{{ t('variants.list.saveRows', { count: changedRows.length }) }}</v-btn>
        </div>
      </section>
    </v-card-text>
  </v-card>

  <!-- Confirmation -->
  <v-dialog :model-value="confirmDialog !== null" max-width="520" @update:model-value="confirmDialog = null">
    <v-card v-if="confirmDialog">
      <v-card-title tag="h2">{{ t('variants.confirm') }}</v-card-title>
      <v-card-text>
        <p v-for="(line, index) in confirmDialog.text" :key="index" class="mb-2">{{ line }}</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="confirmDialog = null">{{ t('variants.cancel') }}</v-btn>
        <v-btn color="primary" @click="confirmed">{{ t('variants.confirm') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <!-- Save as stored configurator -->
  <v-dialog :model-value="setDialog !== null" max-width="480" @update:model-value="setDialog = null">
    <v-card v-if="setDialog">
      <v-card-title tag="h2">{{ t('variants.sets.store') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="setDialog.name" :label="t('variants.sets.name')" counter="255" />
        <v-switch v-model="setDialog.public" :label="t('variants.sets.public')" color="primary" hide-details />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="setDialog = null">{{ t('variants.cancel') }}</v-btn>
        <v-btn color="primary" :disabled="setDialog.name.trim() === ''" @click="storeSet">{{ t('variants.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <!-- Bulk editing -->
  <v-dialog :model-value="bulkDialog !== null" max-width="520" @update:model-value="bulkDialog = null">
    <v-card v-if="bulkDialog">
      <v-card-title tag="h2">{{ t('variants.bulk.title') }}</v-card-title>
      <v-card-text>
        <p class="text-body-2 mb-3">{{ t('variants.bulk.intro', { count: selected.length }) }}</p>
        <div class="d-flex align-center ga-2">
          <v-checkbox :model-value="bulkDialog.active !== null" :label="t('variants.bulk.change', { field: t('variants.list.active') })" hide-details density="compact" @update:model-value="bulkDialog.active = $event ? true : null" />
          <v-switch v-if="bulkDialog.active !== null" v-model="bulkDialog.active" :label="t('variants.list.active')" color="primary" hide-details density="compact" />
        </div>
        <div v-for="field in (['inStock', 'shippingTime', 'additionalText'] as const)" :key="field" class="d-flex align-center ga-2">
          <v-checkbox :model-value="bulkDialog[field] !== null" :label="t('variants.bulk.change', { field: t(`variants.list.${field}`) })" hide-details density="compact" @update:model-value="bulkDialog[field] = $event ? '' : null" />
          <v-text-field v-if="bulkDialog[field] !== null" v-model="bulkDialog[field]" :label="t(`variants.list.${field}`)" density="compact" hide-details />
        </div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="bulkDialog = null">{{ t('variants.cancel') }}</v-btn>
        <v-btn color="primary" @click="applyBulk">{{ t('variants.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <!-- New numbers -->
  <v-dialog :model-value="numbersDialog !== null" max-width="520" @update:model-value="numbersDialog = null">
    <v-card v-if="numbersDialog">
      <v-card-title tag="h2">{{ t('variants.numbers.title') }}</v-card-title>
      <v-card-text>
        <p class="text-body-2 mb-3">{{ t('variants.numbers.intro') }}</p>
        <v-text-field
          v-model="numbersDialog.pattern"
          :label="t('variants.numbers.pattern')"
          :hint="t('variants.numbers.hint', patternParams)"
          persistent-hint
          :error-messages="validPattern(numbersDialog.pattern, false) ? [] : [t('variants.numbers.invalid', patternParams)]"
        />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="numbersDialog = null">{{ t('variants.cancel') }}</v-btn>
        <v-btn color="primary" :disabled="!validPattern(numbersDialog.pattern, false)" @click="renumber">{{ t('variants.list.numbers') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <!-- Take over master data -->
  <v-dialog :model-value="mappingDialog !== null" max-width="560" @update:model-value="mappingDialog = null">
    <v-card v-if="mappingDialog">
      <v-card-title tag="h2">{{ t('variants.mapping.title') }}</v-card-title>
      <v-card-text>
        <p class="text-body-2 mb-2">{{ t('variants.mapping.intro') }}</p>
        <v-checkbox v-for="field in MAPPING_FIELDS" :key="field" v-model="mappingDialog.fields" :value="field" :label="t(`variants.mapping.fields.${field}`)" density="compact" hide-details />
        <v-checkbox v-model="mappingDialog.translations" :label="t('variants.mapping.translations')" density="compact" hide-details />
        <v-radio-group v-model="mappingDialog.onlySelected" :label="t('variants.mapping.scope')" density="compact" class="mt-2">
          <v-radio :value="true" :label="t('variants.mapping.selected', { count: selected.length })" :disabled="selected.length === 0" />
          <v-radio :value="false" :label="t('variants.mapping.all')" />
        </v-radio-group>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="mappingDialog = null">{{ t('variants.cancel') }}</v-btn>
        <v-btn color="primary" :disabled="mappingDialog.fields.length === 0 && !mappingDialog.translations" @click="applyMainData">{{ t('variants.mapping.start') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <!-- One variant -->
  <v-dialog :model-value="variantDialog !== null" max-width="1100" scrollable @update:model-value="variantDialog = null">
    <v-card v-if="variantDialog">
      <v-card-title tag="h2">{{ t('variants.detail.title', { number: variantDialog.detail.number }) }}</v-card-title>
      <v-card-text>
        <v-alert v-if="variantDialog.detail.mainVariant" type="info" variant="tonal" density="compact" class="mb-3">{{ t('variants.detail.main') }}</v-alert>
        <v-alert v-if="Object.keys(variantDialog.errors.article).length > 0 || Object.keys(variantDialog.errors.prices).length > 0" type="error" variant="tonal" density="compact" class="mb-3">{{ t('variants.detail.invalid') }}</v-alert>
        <p v-if="variantDialog.detail.options.length > 0" class="text-body-2 mb-3">
          {{ t('variants.detail.options') }}: {{ variantDialog.detail.options.map((option) => `${option.group}: ${option.option}`).join(', ') }}
        </p>
        <v-form :readonly="!variantDialog.detail.canSave" @submit.prevent>
          <h3>{{ t('variants.detail.fields') }}</h3>
          <v-row density="compact">
            <v-col cols="12" md="4">
              <v-text-field v-model="variantDialog.edit.number" :label="t('article.number')" :error-messages="dialogFieldError('number')" />
            </v-col>
            <v-col cols="12" md="5">
              <v-text-field v-model="variantDialog.edit.additionalText" :label="t('article.additionalText')" :error-messages="dialogFieldError('additionalText')" />
            </v-col>
            <v-col cols="12" md="3" class="d-flex align-center">
              <v-switch v-model="variantDialog.active" :label="t('variants.detail.active')" color="primary" hide-details />
            </v-col>
            <v-col v-for="field in (['ean', 'supplierNumber', 'shippingTime'] as const)" :key="field" cols="12" md="4">
              <v-text-field v-model="variantDialog.edit[field]" :label="t(`article.${field}`)" :error-messages="dialogFieldError(field)" />
            </v-col>
            <v-col v-for="field in (['inStock', 'stockMin', 'minPurchase', 'purchaseSteps', 'maxPurchase'] as const)" :key="field" cols="6" md="2">
              <v-text-field v-model="variantDialog.edit[field]" inputmode="numeric" :label="t(`article.${field}`)" :error-messages="dialogFieldError(field)" />
            </v-col>
            <v-col cols="12" md="2" class="d-flex align-center flex-wrap ga-2">
              <v-switch v-model="variantDialog.edit.lastStock" :label="t('article.lastStock')" color="primary" hide-details density="compact" />
            </v-col>
            <v-col v-for="field in (['weight', 'width', 'height', 'length'] as const)" :key="field" cols="6" md="3">
              <v-text-field v-model="variantDialog.edit[field]" inputmode="decimal" :label="t(`article.${field}`)" :error-messages="dialogFieldError(field)" />
            </v-col>
            <v-col cols="12" md="4">
              <v-text-field v-model="variantDialog.edit.releaseDate" type="date" :label="t('article.releaseDate')" :error-messages="dialogFieldError('releaseDate')" />
            </v-col>
            <v-col cols="12" md="4">
              <v-text-field v-model="variantDialog.edit.purchasePrice" inputmode="decimal" :label="t('article.purchasePrice')" :error-messages="dialogFieldError('purchasePrice')" />
            </v-col>
            <v-col cols="12" md="4" class="d-flex align-center">
              <v-switch v-model="variantDialog.edit.shippingFree" :label="t('article.shippingFree')" color="primary" hide-details />
            </v-col>
            <v-col cols="12" md="3">
              <v-select
                v-model="variantDialog.edit.unitId"
                :items="options.units.map((unit) => ({ title: `${unit.name} (${unit.unit})`, value: unit.id }))"
                clearable
                :label="t('article.unit')"
                :error-messages="dialogFieldError('unitId')"
              />
            </v-col>
            <v-col v-for="field in (['purchaseUnit', 'referenceUnit'] as const)" :key="field" cols="6" md="3">
              <v-text-field v-model="variantDialog.edit[field]" inputmode="decimal" :label="t(`article.${field}`)" :error-messages="dialogFieldError(field)" />
            </v-col>
            <v-col cols="12" md="3">
              <v-text-field v-model="variantDialog.edit.packUnit" :label="t('article.packUnit')" :error-messages="dialogFieldError('packUnit')" />
            </v-col>
          </v-row>

          <h3 class="mt-2">{{ t('variants.detail.prices') }}</h3>
          <ArticlePriceEditor v-model="variantDialog.prices" :groups="options.customerGroups" :tax-rate="variantDialog.detail.taxRate" :errors="dialogPriceErrors" :can-save="variantDialog.detail.canSave" />

          <template v-if="dialogAttributeFields.length > 0">
            <h3 class="mt-4">{{ t('variants.detail.attributes') }}</h3>
            <ConfigForm v-model="variantDialog.attributes" :fields="dialogAttributeFields" :errors="variantDialog.errors.attributes" :reset="new Set()" :resettable="false" />
          </template>
        </v-form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="variantDialog = null">{{ t('variants.cancel') }}</v-btn>
        <v-btn v-if="variantDialog.detail.canSave" color="primary" :loading="variantDialog.saving" @click="saveVariant">{{ t('variants.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.set-select {
  max-width: 320px;
}
.search {
  max-width: 320px;
}
.pattern {
  max-width: 480px;
}
.cell {
  min-width: 120px;
}
.cell.narrow {
  min-width: 80px;
}
.copy-fields {
  border: none;
  padding: 0;
  margin: 0;
}
</style>
