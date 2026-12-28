<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Designer of a shopping world: kinds of elements, grid or table, form of the chosen element (docs/backend/emotion-designer.md)
import { mdiArrowExpandHorizontal, mdiChevronDown, mdiChevronUp, mdiDockLeft, mdiDockRight, mdiDotsVertical, mdiMenu, mdiRedo, mdiUndo } from '@mdi/js';
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { useDisplay, useLayout } from 'vuetify';
import { ApiError } from '../../api/client';
import type { PresetSource } from '../../api/types/emotion-transfer';
import type { EmotionComponent, EmotionPreview } from '../../api/types/emotions';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { focusHeading, focusIfLost, returnFocus } from '../../focus';
import { formatDateTime } from '../../format';
import { findMenuItemByController, recordFromQuery } from '../../legacy';
import { missingRecord } from '../../missingRecord';
import { useSessionStore } from '../../stores/session';
import { useWholeWindow } from '../../wholeWindow';
import DesignerAutofill from '../emotion-autofill/DesignerAutofill.vue';
import { useGridAutofill } from '../emotion-autofill/useGridAutofill';
import EmotionPages from '../emotions/EmotionPages.vue';
import { visibleToNobody } from '../emotions/hints';
import { pageSubtitle } from '../emotions/pageHead';
import StreamListEmpty from '../emotions/StreamListEmpty.vue';
import { useSavedNote } from '../emotions/useSavedNote';
import PreviewButton from '../emotion-preview/PreviewButton.vue';
import { presetDraft, transferProblem, warningGroups } from '../emotion-transfer/transfer';
import './coreElements';
import DesignerGrid from './DesignerGrid.vue';
import DesignerTable from './DesignerTable.vue';
import type { ElementProblem } from './document';
import ElementForm from './ElementForm.vue';
import ElementLibrary from './ElementLibrary.vue';
import GridSettings from './GridSettings.vue';
import KeyboardHelp from './KeyboardHelp.vue';
import { keyAction } from './keyboard';
import { sizeOf } from './layout';
import { libraryItems } from './library';
import PositionDialog from './PositionDialog.vue';
import QuestionDialog from './QuestionDialog.vue';
import { useQuestions } from './questions';
import { emotionRegistry } from './registry';
import RowDialog from './RowDialog.vue';
import { type Alias, DEVICES, VIEWS } from './types';
import { useDesigner } from './useDesigner';
import { useElementTexts } from './useElementTexts';
import { useSteady } from './useSteady';
import { useWorkspace } from './useWorkspace';
import ViewConnections from './ViewConnections.vue';

const ChoosePresetDialog = defineAsyncComponent(() => import('../emotion-transfer/ChoosePresetDialog.vue'));
const ExportDialog = defineAsyncComponent(() => import('../emotion-transfer/ExportDialog.vue'));
const SavePresetDialog = defineAsyncComponent(() => import('../emotion-transfer/SavePresetDialog.vue'));

const props = defineProps<{ id: string }>();
const { t, te, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const { width } = useDisplay();
const { mainRect } = useLayout();

/**
 * Three columns; with less room beside the menu, which can be folded, the form is a dialog. The form is built anew when
 * this changes, e.g. when a tablet is turned, and with it its dialogs: as long as one is open, e.g. the areas of a
 * banner, everything stays where it is.
 */
const wide = useSteady(() => width.value - mainRect.value.left >= 1100, () => dialogsAbove() > 0);
const narrow = computed(() => width.value < 600);

const { question, open: questionOpen, ask, answer } = useQuestions();

const announcement = ref('');
let announcing: ReturnType<typeof setTimeout> | undefined;
/** The same text twice is read twice only if it was gone in between */
function announce(text: string): void {
  announcement.value = '';
  clearTimeout(announcing);
  announcing = setTimeout(() => { announcement.value = text; }, 50);
}

const designer = useDesigner({ id: () => Number(props.id), ask, announce, label: (key) => label(key) });
const { emotion, components, loading, loadError, state, layout, dirty, canEdit, canCreate, canArrange, view, views, selected, problems, conflictsHere, notice, undoStep, redoStep, saving, previewRefused, conflict, conflictTime, message } = designer;
// Its own message stays for every other reason
watch(loadError, (key) => {
  if (key === 'designer.load.notFound') {
    missingRecord.value = route.path;
  }
});
const { texts, label } = useElementTexts({ state: () => state.value, components: () => components.value, emotion: () => emotion.value, registry: emotionRegistry });

// Articles the shop puts into the free areas: shown between the elements, changed on a page of their own
const filling = useGridAutofill({ emotion: () => emotion.value, state: () => state.value, components: () => components.value, autofill: () => emotion.value?.autofill ?? null });
const { overlays } = filling;

/** The own version was just saved as this copy */
let copied = false;
const messages = ref<HTMLElement | null>(null);
watch(() => props.id, async () => {
  await designer.load();
  if (copied) {
    copied = false;
    await focusIfLost(() => messages.value);
  }
  // A new shopping world whose elements have to be completed first (UsePresetDialog)
  const preset = recordFromQuery(route.query.preset);
  if (preset !== null && emotion.value !== null) {
    await router.replace({ query: {} });
    // its files are put into the media manager, which needs the right to create
    if (canEdit.value && canCreate.value) {
      await insertPreset(preset);
    } else {
      notice.value = { type: 'warning', text: t('emotionTransfer.choose.forbidden') };
    }
  }
}, { immediate: true });

// Presets and export

const presetOpen = ref(false);
const chooseOpen = ref(false);
const exportOpen = ref(false);
const inserting = ref(false);
const buildHeading = ref<HTMLElement | null>(null);

const presetSource = (): PresetSource => {
  const draft = designer.unsavedChange();
  return { emotionId: Number(props.id), ...(draft === null ? {} : { draft }) };
};

async function insertPreset(preset: number): Promise<void> {
  const { id } = props;
  inserting.value = true;
  try {
    const draft = await presetDraft(session.api(), preset);
    // the page may show another shopping world by now
    if (id !== props.id || !designer.insertPreset(draft)) {
      return;
    }
    // the button that opened the choice is gone
    void nextTick(() => buildHeading.value?.focus());
    const hints = warningGroups(draft.warnings, (key, values) => t(key, values ?? {})).map(({ code, items }) => [t(`emotionTransfer.warning.${code}`), items.join('; ')].filter(Boolean).join(' '));
    if (hints.length > 0) {
      notice.value = { type: 'warning', text: hints.join(' ') };
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    notice.value = { type: 'error', text: t(...transferProblem(error.problem)) };
  } finally {
    inserting.value = false;
  }
}

// Head

const classicTo = computed(() => {
  const item = findMenuItemByController(session.menu, 'Emotion');
  return item === null ? null : { name: 'legacy', params: { id: item.id } };
});
const subtitle = computed(() => (emotion.value === null ? '' : pageSubtitle(emotion.value, t)));

// Display

const DISPLAY_KEY = 'nuevo5.emotion-designer.display';
type Display = 'grid' | 'table';
function storedDisplay(): Display | null {
  try {
    const value = localStorage.getItem(DISPLAY_KEY);
    return value === 'grid' || value === 'table' ? value : null;
  } catch {
    return null;
  }
}
const chosenDisplay = ref<Display | null>(storedDisplay());
const display = computed<Display>(() => chosenDisplay.value ?? (narrow.value ? 'table' : 'grid'));
function setDisplay(value: Display): void {
  chosenDisplay.value = value;
  try {
    localStorage.setItem(DISPLAY_KEY, value);
  } catch {
    // only the choice is not kept
  }
}

const viewItems = computed(() => [...VIEWS].reverse().map((entry) => ({ value: entry, title: `${t(`designer.view.${entry}`)}, ${t(views.value.includes(entry) && views.value.length > 1 ? 'designer.view.connected' : 'designer.view.separate')}` })));
const viewUnused = computed(() => emotion.value !== null && !emotion.value.settings.devices.includes(DEVICES[view.value]));

const library = computed(() => libraryItems(components.value.values(), designer.addable, (name) => t('designer.library.pluginName', { name }), locale.value, (xType) => emotionRegistry.type(xType)?.icon ?? null));
const hiddenHere = computed(() => layout.value.elements.filter((element) => !element.views[view.value].visible).map(({ key, views: places }) => ({ key, shown: [...VIEWS].reverse().filter((entry) => places[entry].visible) })));

function warnings(key: string): string[] {
  const text = texts.value.get(key);
  const found = conflictsHere.value.filter((entry) => entry.key === key).map((entry) => (entry.problem === 'overlap' ? t('designer.warn.overlap') : t('designer.warn.place')));
  const wrong = problems.value.some((problem) => problem.key === key && problem.code !== 'required');

  return [
    ...(text?.incomplete ? [t('designer.warn.incomplete')] : []),
    ...(wrong ? [t('designer.warn.wrong')] : []),
    ...(text?.inactive ? [t('designer.warn.inactive')] : []),
    ...found,
  ];
}
const overlapping = computed(() => conflictsHere.value.filter((entry) => entry.problem === 'overlap').map((entry) => entry.key));

// Chosen element

const grid = ref<InstanceType<typeof DesignerGrid> | null>(null);
const table = ref<InstanceType<typeof DesignerTable> | null>(null);
const elementLibrary = ref<InstanceType<typeof ElementLibrary> | null>(null);
const form = ref<InstanceType<typeof ElementForm> | null>(null);
const formOpen = ref(false);
const { possible: largePossible, large, showLibrary, showProperties, propertiesOn, toggleLarge, toggleLibrary, toggleProperties } = useWorkspace({ width: () => width.value, selected: () => selected.value, formOpen, dragging: () => grid.value?.dragging() ?? false });
// an error has no button to bring the menu back
useWholeWindow(() => large.value && loadError.value === null);
/** Height of the head, which stays in view: with a long name or in a small window it has more lines */
const head = ref<{ $el: HTMLElement } | null>(null);
const headHeight = ref(84);
watch(head, (value, _before, onCleanup) => {
  if (value !== null) {
    const observer = new ResizeObserver(() => { headHeight.value = value.$el.offsetHeight; });
    observer.observe(value.$el);
    onCleanup(() => observer.disconnect());
  }
});
/** Which other views a change applies to; one line of its own, opened from the tools of the large view */
const connectionsOpen = ref(false);
const libraryButton = ref<{ $el: HTMLElement } | null>(null);
const besideGrid = computed(() => display.value === 'grid' && canArrange.value && showLibrary.value);
/** The normal view has fixed columns, see the styles */
const columns = computed(() => (large.value ? { gridTemplateColumns: [...(besideGrid.value ? ['168px'] : []), 'minmax(0, 1fr)', ...(wide.value && current.value !== null && showProperties.value ? ['340px'] : [])].join(' ') } : undefined));

function focusLibrary(): void {
  if (elementLibrary.value !== null) {
    elementLibrary.value.focus();
  } else {
    libraryButton.value?.$el.focus();
  }
}
/** The form as a dialog, on narrow windows */
const formDialog = computed({ get: () => formOpen.value && !wide.value, set: (value) => { formOpen.value = value; } });
returnFocus(formDialog);
/** Open dialogs without the one that holds the form itself */
const dialogsAbove = (): number => document.querySelectorAll('.v-dialog.v-overlay--active').length - (formDialog.value ? 1 : 0);
const positionOpen = ref(false);
const rowAction = ref<'insert' | 'remove'>('insert');
const rowOpen = ref(false);
const helpOpen = ref(false);

const current = computed(() => (selected.value === null ? null : layout.value.elements.find((element) => element.key === selected.value) ?? null));
const currentText = computed(() => (selected.value === null ? null : texts.value.get(selected.value) ?? null));
const shownHere = computed(() => current.value?.views[view.value].visible === true);
const currentPlace = computed(() => {
  const place = current.value?.views[view.value];
  if (place === undefined) {
    return '';
  }
  if (!place.visible) {
    return t('designer.hiddenHere');
  }
  const { rows, cols } = sizeOf(place);
  return t('designer.place', { row: place.startRow, col: place.startCol, height: t('designer.rowsHigh', rows), width: t('designer.colsWide', cols) });
});
const startRow = computed(() => (current.value?.views[view.value].visible ? current.value.views[view.value].startRow : layout.value.rows));

async function edit(key: string, field: string | null = null): Promise<void> {
  selected.value = key;
  formOpen.value = true;
  await nextTick();
  if (wide.value) {
    await form.value?.focusField(field);
  } else {
    pendingField = field;
  }
}
/** The dialog takes the focus itself while it opens */
let pendingField: string | null = null;

/** Elements that are hidden in this view, below the grid */
const hiddenList = ref<HTMLElement | null>(null);

async function closeForm(): Promise<void> {
  const key = selected.value;
  formOpen.value = false;
  if (!wide.value || key === null) {
    return;
  }
  if (display.value === 'table') {
    await table.value?.focusRow(key);
  } else if (current.value?.views[view.value].visible) {
    await grid.value?.focusElement(key);
  } else {
    await nextTick();
    hiddenList.value?.querySelector<HTMLElement>(`[data-hidden="${key}"]`)?.focus();
  }
}

function openPosition(key: string): void {
  selected.value = key;
  positionOpen.value = true;
}

async function duplicateCurrent(): Promise<void> {
  if (selected.value !== null) {
    await designer.duplicateElements([selected.value]);
  }
}

async function removeCurrent(): Promise<void> {
  const key = selected.value;
  if (key === null) {
    return;
  }
  if (display.value === 'grid' && grid.value !== null) {
    await grid.value.removeAndFocus(key);
  } else if (await designer.removeElements([key])) {
    await table.value?.focusRow(null);
  }
}
// removed or undone: a dialog without an element would stay open and empty
watch(current, (value) => {
  if (value === null) {
    formOpen.value = false;
  }
});

/** The button is gone with its entry in the list of hidden elements. */
async function showHidden(key: string): Promise<void> {
  designer.showElement(key);
  await nextTick();
  if (layout.value.elements.some((element) => element.key === key && element.views[view.value].visible)) {
    await grid.value?.focusElement(key);
  }
}

function askRow(action: 'insert' | 'remove'): void {
  rowAction.value = action;
  rowOpen.value = true;
}

async function addFromLibrary(component: EmotionComponent): Promise<void> {
  const key = await designer.addElement(component);
  if (key !== null && wide.value) {
    await edit(key);
  }
}
const banner = computed(() => library.value.find(({ component, problem }) => component.xType === 'emotion-components-banner' && problem === null)?.component ?? null);

// Messages

function problemText({ key, field, code, view: refusedView }: ElementProblem): string {
  if (key === null) {
    return t('designer.save.general');
  }
  const known = designer.fields(key).find((entry) => entry.name === field);
  const name = known === undefined ? '' : known.form?.label ?? known.label;
  const reason = field === 'cssClass'
    ? t('designer.form.cssClassInvalid')
    : field === 'place'
      ? [refusedView === undefined ? '' : t(`designer.view.${refusedView}`), t('designer.warn.place')].filter(Boolean).join(': ')
      : code === 'required' && name !== '' ? t('designer.save.missing', { field: name }) : [name, /\s/.test(code) ? code : te(`form.error.${code}`) ? t(`form.error.${code}`) : t('form.error.invalid')].filter(Boolean).join(': ');

  return `${label(key)}. ${reason}`;
}

async function showProblem(problem: ElementProblem | undefined): Promise<void> {
  if (problem?.key === null || problem === undefined) {
    return;
  }
  if (problem.field === 'place') {
    // the refused place may be in another view
    if (problem.view !== undefined) {
      designer.setView(problem.view);
    }
    openPosition(problem.key);
  } else {
    await edit(problem.key, problem.field);
  }
}

async function showOverlap(): Promise<void> {
  const [key] = overlapping.value;
  if (key !== undefined) {
    selected.value = key;
    await (display.value === 'grid' ? grid.value?.focusElement(key) : table.value?.focusRow(key));
  }
}

/** Covered also by the form while it is a dialog */
const savedNote = useSavedNote(messages, () => formDialog.value);
const { open: savedNoteOpen, text: savedNoteText } = savedNote;
async function save(force = false): Promise<void> {
  savedNote.close();
  const done = await designer.save(force);
  if (done) {
    await savedNote.show([message.value?.text ?? '', ...(visibleToNobody(emotion.value?.warnings) ? [t('emotionHints.warning.stream_list_empty')] : [])].filter(Boolean).join(' '));
  }
  if (!done && (problems.value.length > 0 || message.value !== null || conflict.value)) {
    await nextTick();
    messages.value?.scrollIntoView({ block: 'nearest' });
  }
}

async function preview(): Promise<EmotionPreview | null> {
  savedNote.close();
  const done = await designer.preview();
  if (done === null) {
    await nextTick();
    messages.value?.scrollIntoView({ block: 'nearest' });
  }
  return done;
}

/** The button that asked for it is gone afterwards */
async function reload(): Promise<void> {
  await designer.load();
  await focusHeading();
}

let leaving = false;
async function saveCopy(): Promise<void> {
  const id = await designer.saveAsCopy();
  if (id !== null) {
    leaving = true;
    copied = true;
    await router.push({ name: 'emotion-designer', params: { id } }).finally(() => { leaving = false; });
  }
}

useUnsavedChanges(() => dirty.value && !leaving, async () => {
  const reply = await ask({ title: t('designer.leave.title'), text: t('designer.leave.text'), confirmLabel: t('designer.leave.discard'), cancelLabel: t('designer.leave.stay'), extraLabel: canEdit.value ? t('designer.save.save') : undefined, danger: true });
  return reply === 'extra' ? designer.save() : reply === 'confirm';
});

// Keys outside the grid

function onKey(event: KeyboardEvent): void {
  if (event.defaultPrevented || loading.value || emotion.value === null) {
    return;
  }
  const field = event.target instanceof Element && event.target.closest('input, textarea, select, [contenteditable="true"]') !== null;
  const action = keyAction(event, { focus: field ? 'field' : 'page', readonly: !canEdit.value });
  if (action === null) {
    return;
  }
  event.preventDefault();
  // with a dialog above the page, also one of a form such as a translation, "save" would save something else than what the
  // user looks at
  if (dialogsAbove() > 0 || questionOpen.value || positionOpen.value || rowOpen.value || helpOpen.value || event.repeat) {
    return;
  }
  if (action.type === 'save') {
    void save();
  } else if (action.type === 'undo') {
    designer.undoStepBack();
  } else if (action.type === 'redo') {
    designer.redoStepAgain();
  }
}
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey);
  clearTimeout(announcing);
});

/** In the large view a click beside the elements gives their column back to the grid */
function clearSelection(): void {
  if (large.value) {
    selected.value = null;
  }
}

const stepText = (step: { key: string; values?: Readonly<Record<string, string | number>> } | null): string => (step === null ? '' : t(step.key, step.values ?? {}));
const steps = computed(() => [
  { key: 'undo', icon: mdiUndo, disabled: undoStep.value === null, text: undoStep.value === null ? t('designer.undo') : t('designer.undoStep', { step: stepText(undoStep.value) }), run: designer.undoStepBack },
  { key: 'redo', icon: mdiRedo, disabled: redoStep.value === null, text: redoStep.value === null ? t('designer.redo') : t('designer.redoStep', { step: stepText(redoStep.value) }), run: designer.redoStepAgain },
]);
</script>

<template>
  <div class="designer" :class="large ? 'designer--large' : 'pa-4'" :style="{ '--designer-head': `${headHeight}px` }">
    <p class="designer__live" aria-live="polite">{{ announcement }}</p>

    <template v-if="loading">
      <PageHeader :title="t('designer.title')" preview :preview-label="t('page.newView')" />
      <p role="status">{{ t('designer.load.loading') }}</p>
      <div class="designer__skeleton" aria-hidden="true"><span v-for="n in 6" :key="n" /></div>
    </template>

    <template v-else-if="loadError || !emotion">
      <PageHeader :title="t('designer.title')" preview :preview-label="t('page.newView')" :classic-to="classicTo">
        <template #actions>
          <v-btn variant="text" :to="{ name: 'emotions' }">{{ t('emotions.settings.all') }}</v-btn>
        </template>
      </PageHeader>
      <v-alert type="error" variant="tonal" role="alert" :title="t(loadError ?? 'designer.load.failed')">
        <template v-if="loadError === 'designer.load.failed'">
          <p>{{ t('designer.load.safe') }}</p>
          <v-btn class="mt-3" variant="outlined" @click="reload">{{ t('designer.load.retry') }}</v-btn>
        </template>
      </v-alert>
    </template>

    <template v-else>
      <PageHeader ref="head" :title="emotion.settings.name || t('designer.title')" :subtitle="subtitle" :part="t('emotionHints.pages.designer')" preview :preview-label="t('page.newView')" :classic-to="classicTo">
        <template #actions>
          <v-btn v-if="largePossible" variant="text" :prepend-icon="large ? mdiMenu : mdiArrowExpandHorizontal" @click="toggleLarge">{{ t(large ? 'designer.large.off' : 'designer.large.on') }}</v-btn>
          <v-btn variant="text" :to="{ name: 'emotions' }">{{ t('emotions.settings.all') }}</v-btn>
          <PreviewButton v-if="canEdit" :id="emotion.id" :name="emotion.settings.name" :changed="dirty" :devices="emotion.settings.devices" :streams="emotion.settings.customerStreamIds.length > 0" :create="preview" :disabled="saving" />
          <v-menu>
            <template #activator="{ props: activator }">
              <v-btn v-bind="activator" :icon="mdiDotsVertical" variant="text" :aria-label="t('designer.more')" />
            </template>
            <v-list>
              <v-list-item v-if="canCreate" :title="t('emotionTransfer.save.open')" @click="presetOpen = true" />
              <v-list-item :title="t('emotionTransfer.export.open')" @click="exportOpen = true" />
              <!-- An entry with an address has the role "link", which a list may only contain inside a list item -->
              <div role="listitem">
                <v-list-item :title="t('emotionTransfer.presets.title')" :to="{ name: 'emotion-presets' }" />
              </div>
            </v-list>
          </v-menu>
          <v-btn v-if="canEdit" color="primary" variant="flat" :loading="saving" @click="save()">{{ t('designer.save.save') }}</v-btn>
        </template>
      </PageHeader>
      <div class="designer__pages">
        <EmotionPages :id="emotion.id" current="designer" />
        <div v-if="large" class="designer__bar designer__panels">
          <v-btn v-if="display === 'grid' && canArrange" ref="libraryButton" :variant="showLibrary ? 'tonal' : 'outlined'" :prepend-icon="mdiDockLeft" :aria-pressed="showLibrary" @click="toggleLibrary">{{ t('designer.large.library') }}</v-btn>
          <v-btn v-if="wide" :variant="propertiesOn ? 'tonal' : 'outlined'" :prepend-icon="mdiDockRight" :aria-pressed="propertiesOn" @click="toggleProperties">{{ t('designer.large.properties') }}</v-btn>
        </div>
      </div>

      <div ref="messages" tabindex="-1" class="designer__messages">
        <v-alert v-if="conflict" type="warning" variant="tonal" class="mb-3" role="alert" :title="conflictTime ? t('designer.conflict.titleTime', { time: formatDateTime(conflictTime, locale) }) : t('designer.conflict.title')">
          <p>{{ t('designer.conflict.text') }}</p>
          <p v-if="canCreate">{{ t('designer.conflict.copyText') }}</p>
          <div class="d-flex flex-wrap ga-2 mt-3">
            <v-btn variant="outlined" :disabled="saving" @click="reload">{{ t('save.reload') }}</v-btn>
            <v-btn v-if="canCreate" variant="outlined" :loading="saving" @click="saveCopy">{{ t('designer.conflict.copy') }}</v-btn>
            <v-btn variant="text" :disabled="saving" @click="save(true)">{{ t('save.force') }}</v-btn>
          </div>
        </v-alert>
        <v-alert v-else-if="problems.length > 0 && message?.type === 'error'" type="error" variant="tonal" class="mb-3" role="alert" :title="t(previewRefused ? 'emotionPreview.count' : 'designer.save.count', problems.length)">
          <ul class="ps-5">
            <li v-for="problem in problems" :key="`${problem.key}.${problem.field}`">{{ problemText(problem) }}</li>
          </ul>
          <div class="d-flex flex-wrap align-center ga-2 mt-3">
            <v-btn v-if="problems.some((problem) => problem.key !== null)" variant="outlined" @click="showProblem(problems.find((problem) => problem.key !== null))">{{ t('designer.save.first') }}</v-btn>
            <span class="text-body-2">{{ t('designer.save.kept') }}</span>
          </div>
        </v-alert>
        <SaveMessages v-else :message="message" :conflict="false" />
        <StreamListEmpty :key="emotion.id" :emotion="emotion" :unsaved="dirty" :disabled="saving || conflict" @saved="designer.streamsRemoved" />
        <v-alert v-if="notice" :type="notice.type" variant="tonal" density="compact" class="mb-3" role="alert" closable :close-label="t('confirm.close')" @click:close="notice = null">{{ notice.text }}</v-alert>
        <v-alert v-if="!canEdit" type="info" color="primary" variant="tonal" density="compact" class="mb-3">{{ t('designer.readonly') }}</v-alert>
        <v-alert v-else-if="!canArrange" type="info" color="primary" variant="tonal" density="compact" class="mb-3" :title="layout.mode === 'masonry' ? t('designer.foreignMode.oldTitle') : t('designer.foreignMode.title', { mode: layout.mode })">{{ t(layout.mode === 'masonry' ? 'designer.foreignMode.old' : 'designer.foreignMode.text') }}</v-alert>
      </div>

      <div class="designer__tools">
        <div class="designer__bar">
          <v-select v-if="narrow" :model-value="view" :items="viewItems" :label="t('designer.view.label')" hide-details class="designer__view" @update:model-value="(value: Alias) => designer.setView(value)" />
          <nav v-else :aria-label="t('designer.view.label')" class="designer__pills">
            <v-btn v-for="entry in [...VIEWS].reverse()" :key="entry" :variant="view === entry ? 'flat' : 'outlined'" :color="view === entry ? 'primary' : undefined" :aria-current="view === entry ? 'true' : undefined" @click="designer.setView(entry)">{{ t(`designer.view.${entry}`) }}</v-btn>
          </nav>
          <nav :aria-label="t('designer.display.label')" class="designer__pills">
            <v-btn v-for="entry in (['grid', 'table'] as const)" :key="entry" :variant="display === entry ? 'flat' : 'outlined'" :color="display === entry ? 'primary' : undefined" :aria-current="display === entry ? 'true' : undefined" @click="setDisplay(entry)">{{ t(`designer.display.${entry}`) }}</v-btn>
          </nav>
        </div>
        <p v-if="viewUnused" class="designer__line text-body-2 mb-2">{{ t('designer.view.unused') }}</p>
        <v-btn v-if="large" variant="text" :append-icon="connectionsOpen ? mdiChevronUp : mdiChevronDown" :aria-expanded="connectionsOpen" @click="connectionsOpen = !connectionsOpen">{{ views.length > 1 ? t('designer.large.connected', views.length - 1) : t('designer.large.separate') }}</v-btn>
        <ViewConnections v-if="!large || connectionsOpen" class="designer__line" :designer="designer" />
        <div v-if="canEdit" class="designer__bar">
          <v-btn v-for="{ key, icon, disabled, text, run } in steps" :key="key" variant="outlined" :prepend-icon="large ? undefined : icon" :disabled="disabled" :aria-label="large ? text : undefined" :title="large ? text : undefined" @click="run">
            <v-icon v-if="large" :icon="icon" aria-hidden="true" />
            <template v-else>{{ text }}</template>
          </v-btn>
          <v-btn v-if="display === 'grid'" variant="text" @click="helpOpen = true">{{ t('designer.keys.open') }}</v-btn>
        </div>
      </div>

      <div class="designer__columns" :class="{ 'designer__columns--grid': wide && !large && display === 'grid', 'designer__columns--table': wide && !large && display === 'table' }" :style="columns">
        <section v-if="besideGrid" class="designer__side" aria-labelledby="designer-library">
          <h2 id="designer-library" class="mb-2">{{ t('designer.library.title') }}</h2>
          <ElementLibrary ref="elementLibrary" :items="library" :disabled="!canArrange" draggable @add="addFromLibrary" @grab="(event, component) => grid?.startNew(event, component)" />
        </section>

        <section>
          <h2 id="designer-build" ref="buildHeading" tabindex="-1" class="mb-2">{{ t('designer.build') }}</h2>
          <v-alert v-if="overlapping.length > 0" type="warning" variant="tonal" density="compact" class="mb-3" :title="t('designer.overlap.title', { view: t(`designer.view.${view}`) }, overlapping.length)">
            <p>{{ t('designer.overlap.text') }}</p>
            <v-btn size="small" variant="outlined" class="mt-2" @click="showOverlap">{{ t('designer.overlap.show') }}</v-btn>
          </v-alert>
          <div v-if="layout.elements.length === 0 && display === 'grid'" class="mb-3">
            <p>{{ t(canArrange ? 'designer.empty.grid' : 'designer.empty.table') }}</p>
            <div v-if="canArrange" class="d-flex flex-wrap ga-2 mt-2">
              <v-btn v-if="banner" color="primary" variant="flat" :disabled="inserting" @click="addFromLibrary(banner)">{{ t('designer.library.add', { name: banner.name }) }}</v-btn>
              <v-btn v-if="canCreate" variant="outlined" :loading="inserting" @click="chooseOpen = true">{{ t('emotionTransfer.choose.open') }}</v-btn>
            </div>
          </div>

          <v-btn v-else-if="layout.elements.length === 0 && canArrange && canCreate" class="mb-3" variant="outlined" :loading="inserting" @click="chooseOpen = true">{{ t('emotionTransfer.choose.open') }}</v-btn>

          <DesignerGrid v-if="display === 'grid'" ref="grid" :designer="designer" :texts="texts" :warnings="warnings" :label="label" :overlays="overlays" :row-height="large ? 112 : undefined" @edit="(key) => edit(key)" @announce="announce" @save="save()" @focus-library="focusLibrary" @clear="clearSelection">
            <template v-if="emotion.autofill?.active" #autofill><DesignerAutofill :emotion="emotion" :filling="filling" display="grid" /></template>
          </DesignerGrid>
          <DesignerTable v-else ref="table" :designer="designer" :texts="texts" :warnings="warnings" :label="label" :library="library" :narrow="narrow" :overlays="overlays" @edit="(key) => edit(key)" @position="openPosition">
            <template v-if="emotion.autofill?.active" #autofill><DesignerAutofill :emotion="emotion" :filling="filling" display="table" /></template>
          </DesignerTable>

          <div v-if="canArrange" class="designer__bar mt-3">
            <v-btn variant="outlined" @click="designer.addRow(layout.rows + 1)">{{ t('designer.row.append') }}</v-btn>
            <v-btn variant="outlined" @click="askRow('insert')">{{ t('designer.row.insert') }}</v-btn>
            <v-btn variant="outlined" @click="askRow('remove')">{{ t('designer.row.remove') }}</v-btn>
          </div>

          <section v-if="display === 'grid' && hiddenHere.length > 0" class="mt-6" aria-labelledby="designer-hidden">
            <h2 id="designer-hidden" class="mb-2">{{ t('designer.hidden.title') }}</h2>
            <ul ref="hiddenList" class="designer__hidden">
              <li v-for="{ key, shown } in hiddenHere" :key="key">
                <span>{{ label(key) }}<template v-if="shown.length > 0">, {{ t('designer.hidden.only', { views: designer.viewNames(shown) }) }}</template></span>
                <span class="d-flex flex-wrap">
                  <v-btn v-if="canArrange" variant="text" color="primary" :aria-label="t('designer.hidden.showOne', { name: label(key) })" @click="showHidden(key)">{{ t('designer.action.show') }}</v-btn>
                  <v-btn variant="text" :data-hidden="key" :aria-label="t('designer.table.editOne', { name: label(key) })" @click="edit(key)">{{ t('designer.table.edit') }}</v-btn>
                </span>
              </li>
            </ul>
          </section>

          <details class="mt-6">
            <summary class="designer__summary">{{ t('designer.settings') }}</summary>
            <GridSettings :designer="designer" class="mt-3" />
          </details>
        </section>

        <section v-if="current && currentText && selected !== null && (!wide || showProperties)" aria-labelledby="designer-element" class="designer__element" :class="wide ? 'designer__side' : 'designer__below'">
          <h2 id="designer-element" class="mb-2">{{ wide ? currentText.kind : label(selected) }}</h2>
          <p class="text-body-2">{{ currentPlace }}</p>
          <div class="designer__bar my-3">
            <v-btn v-if="!wide" color="primary" variant="flat" @click="edit(selected)">{{ t('designer.table.edit') }}</v-btn>
            <template v-if="canArrange">
              <v-btn variant="outlined" @click="positionOpen = true">{{ t('designer.action.position') }}</v-btn>
              <v-btn variant="outlined" @click="duplicateCurrent">{{ t('designer.action.duplicate') }}</v-btn>
              <!-- one button for both, so it keeps the focus -->
              <v-btn variant="outlined" @click="shownHere ? designer.hideElements([selected]) : designer.showElement(selected)">{{ t(shownHere ? 'designer.action.hide' : 'designer.action.show') }}</v-btn>
              <v-btn variant="outlined" color="error" @click="removeCurrent">{{ t('designer.action.remove') }}</v-btn>
            </template>
          </div>
          <v-alert v-if="currentText.inactive" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('designer.form.inactive') }}</v-alert>
          <ElementForm v-if="wide" ref="form" :designer="designer" :element-key="selected" :label="label(selected)" :readonly="!canEdit" :classic-to="classicTo" @close="closeForm" />
        </section>
        <section v-else-if="wide && !large" class="designer__element">
          <p class="text-medium-emphasis">{{ t('designer.chooseElement') }}</p>
        </section>
      </div>

      <v-dialog v-if="!wide" v-model="formDialog" content-class="designer-dialog" :fullscreen="narrow" max-width="640" scrollable aria-labelledby="designer-form-title" @after-enter="form?.focusField(pendingField)">
        <v-card v-if="current && currentText && selected !== null">
          <v-card-title id="designer-form-title" tag="h2" class="text-wrap">{{ label(selected) }}</v-card-title>
          <v-card-text>
            <ElementForm ref="form" :designer="designer" :element-key="selected" :label="label(selected)" :readonly="!canEdit" :classic-to="classicTo" @close="closeForm" />
            <p v-if="canArrange" class="text-body-2 text-medium-emphasis mt-2 mb-0">{{ t('designer.form.elsewhere') }}</p>
            <v-btn v-if="!canEdit" class="mt-4" variant="outlined" @click="formOpen = false">{{ t('confirm.close') }}</v-btn>
          </v-card-text>
        </v-card>
      </v-dialog>
      <PositionDialog v-model:open="positionOpen" :designer="designer" :element-key="selected" :label="label" />
      <RowDialog v-model:open="rowOpen" :designer="designer" :action="rowAction" :start="startRow" />
      <KeyboardHelp v-model:open="helpOpen" />
      <SavePresetDialog v-model:open="presetOpen" :name="emotion.settings.name" :source="presetSource" @saved="(preset) => { notice = { type: 'success', text: t('emotionTransfer.save.saved', { name: preset.label }) }; }" />
      <ChoosePresetDialog v-model:open="chooseOpen" @chosen="insertPreset" />
      <ExportDialog v-model:open="exportOpen" :emotion-id="emotion.id" :name="emotion.settings.name" :dirty="dirty" />
    </template>
    <v-snackbar v-model="savedNoteOpen" :timeout="8000" location="bottom right">{{ savedNoteText }}</v-snackbar>
    <QuestionDialog :question="question" :open="questionOpen" @answer="answer" />
  </div>
</template>

<style scoped>
.designer__live {
  position: absolute;
  width: 1px;
  height: 1px;
  margin: 0;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}
.designer__messages:focus {
  outline: none;
}
.designer__messages {
  scroll-margin-top: calc(var(--v-layout-top, 56px) + var(--shell-tabs, 0px) + 84px);
}
/* the head of the page scrolls along there */
@media (max-width: 759.98px) {
  .designer__messages {
    scroll-margin-top: calc(var(--v-layout-top, 56px) + var(--shell-tabs, 0px) + 8px);
  }
}
.designer__skeleton {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 8px;
  margin-top: 16px;
}
.designer__skeleton span {
  height: 96px;
  border-radius: 4px;
  background: rgba(var(--v-theme-on-surface), 0.06);
}
.designer__bar,
.designer__pills {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
.designer__bar {
  margin-bottom: 8px;
}
.designer__bar > nav + nav,
.designer__view + nav {
  margin-inline-start: auto;
}
.designer__view {
  flex: 1 1 200px;
}
/* targets of at least 44 pixels */
.designer :deep(.v-btn:not(.v-btn--size-small)) {
  min-height: 44px;
}
@media (pointer: coarse) {
  .designer :deep(.v-btn) {
    min-height: 44px;
  }
}
/* large view: all tools in one line, as far as they fit */
.designer--large .designer__tools {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}
.designer--large .designer__tools nav + nav {
  margin-inline-start: 16px;
}
.designer--large .designer__pages {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
  margin-bottom: 8px;
}
.designer--large .designer__pages > * {
  margin-bottom: 0 !important;
}
.designer--large .designer__tools .designer__bar {
  margin-bottom: 0;
}
.designer--large .designer__line {
  flex: 1 0 100%;
  order: 1;
  margin-bottom: 0 !important;
}
.designer__panels {
  margin-inline-start: auto;
}
.designer--large .designer__below {
  grid-column: 1 / -1;
}
/* the columns beside a long grid stay in view and scroll on their own */
.designer--large .designer__side {
  --designer-top: calc(var(--v-layout-top, 56px) + var(--designer-head));
  position: sticky;
  top: var(--designer-top);
  max-height: calc(100vh - var(--designer-top) - 8px);
  padding: 4px;
  overflow-y: auto;
  scrollbar-width: thin;
}
.designer__columns {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 24px;
  align-items: start;
  margin-top: 16px;
}
.designer__columns--grid:has(> :nth-child(3)) {
  grid-template-columns: 232px minmax(0, 1fr) 340px;
}
.designer__columns--grid,
.designer__columns--table {
  grid-template-columns: minmax(0, 1fr) 340px;
}
.designer__summary {
  min-height: 44px;
  padding: 10px 0;
  font-weight: 500;
  cursor: pointer;
}
.designer__hidden {
  margin: 0;
  padding: 0;
  list-style: none;
}
.designer__hidden li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 4px 12px;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
</style>

<style>
/* not scoped: dialogs are outside the page */
@media (pointer: coarse) {
  .designer-dialog .v-btn {
    min-height: 44px;
  }
}
</style>
