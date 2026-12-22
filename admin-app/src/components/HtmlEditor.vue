<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// HTML fields (C2e): visual editor (Tiptap) with a switch to the source code. The value is stored as it
// is, like TinyMCE in the old backend does; the visual editor itself only produces the markup in
// EDITOR_MARKUP (no scripts or event attributes). A value the editor would change opens in source
// mode, and the visual mode stays locked for it. Pictures come from the media manager and are stored like in the
// classic backend ({media path='…'}).
import { computed, inject, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { generateHTML, generateJSON } from '@tiptap/core';
import {
  addColumnAfter, addColumnBefore, addRowAfter, addRowBefore, deleteColumn, deleteRow, deleteTable, toggleHeaderRow,
} from '@tiptap/pm/tables';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import {
  mdiCodeTags, mdiFormatAlignCenter, mdiFormatAlignLeft, mdiFormatAlignRight, mdiFormatBold, mdiFormatHeader2, mdiFormatHeader3, mdiFormatItalic,
  mdiFormatListBulleted, mdiFormatListNumbered, mdiFormatQuoteClose, mdiFormatStrikethrough, mdiFormatUnderline, mdiImagePlusOutline, mdiLink, mdiRedo, mdiTable, mdiUndo,
} from '@mdi/js';
import type { Medium } from '../api/types/common';
import type { AdminConfig } from '../config';
import { allowedLink, mediaImage, mediaTagPath, sameMarkup, unsupportedMarkup, withStyle } from '../html';
import { editorExtensions, editorHtml, tableContent, tidyHtml } from '../htmlExtensions';
import { mediaSrc, resolveMedia } from '../media';
import { sharedComponent } from '../sharedComponent';
import { useSessionStore } from '../stores/session';

const MediaPicker = sharedComponent(() => import('./MediaPicker.vue'));

const props = defineProps<{
  label: string;
  hint?: string;
  errorMessages?: string[];
  disabled?: boolean;
  maxlength?: number;
}>();
const value = defineModel<string>({ required: true });
const { t } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig | null>('config', null);

const extensions = editorExtensions(resolveImage);

/** Address of a stored picture on the own origin; pictures of other hosts are not shown (Content-Security-Policy). */
async function resolveImage(src: string): Promise<string | null> {
  const path = mediaTagPath(src) ?? (src.startsWith('media/') ? src : null);
  if (path === null || config === null) {
    return src.startsWith('/') && !src.startsWith('//') ? src : null;
  }
  try {
    const medium = (await resolveMedia(session.api(), [path], 'path')).get(path);
    return mediaSrc(config.baseUrl, medium?.path ?? path);
  } catch {
    return mediaSrc(config.baseUrl, path);
  }
}

/** Markup the visual editor would lose; "structure" if the elements are known, but nested in another way. */
function losses(html: string): string[] {
  const markup = unsupportedMarkup(html);
  if (markup.length > 0 || html.trim() === '') {
    return markup;
  }
  const parse = (text: string): HTMLElement => new DOMParser().parseFromString(text, 'text/html').body;
  try {
    return sameMarkup(parse(html), parse(tidyHtml(generateHTML(generateJSON(html, extensions), extensions)))) ? [] : [t('html.structure')];
  } catch {
    return [t('html.structure')];
  }
}

const source = ref(losses(value.value).length > 0);
/** Only needed in source mode: what the visual editor writes, it can read. */
const lost = computed(() => (source.value ? losses(value.value) : []));
/** Last value the visual editor reported, to tell its own updates from changes outside. */
let emitted: string | null = null;

const editor = useEditor({
  content: source.value ? '' : value.value,
  editable: !props.disabled,
  // the page's Content-Security-Policy allows no <style> without nonce; the rules are below
  injectCSS: false,
  extensions,
  editorProps: { attributes: { 'aria-label': props.label, 'aria-multiline': 'true', role: 'textbox' } },
  onUpdate: ({ editor: current }) => {
    emitted = editorHtml(current);
    value.value = emitted;
  },
});

watch(value, (next) => {
  if (source.value || next === emitted || editor.value === undefined) {
    return;
  }
  emitted = null;
  // a value from outside, e.g. a record loaded later, may have markup the editor would drop
  if (losses(next).length > 0) {
    source.value = true;
    return;
  }
  editor.value.commands.setContent(next, { emitUpdate: false });
});

watch(() => props.disabled, (disabled) => editor.value?.setEditable(!disabled, false));

onBeforeUnmount(() => editor.value?.destroy());

function toggleSource(): void {
  if (source.value) {
    if (lost.value.length > 0) {
      return;
    }
    emitted = null;
    editor.value?.commands.setContent(value.value, { emitUpdate: false });
  }
  source.value = !source.value;
}

const sourceField = ref<{ $el: HTMLElement } | null>(null);

/** Puts a text, e.g. a placeholder, at the cursor. */
function insert(text: string): void {
  if (!source.value) {
    editor.value?.chain().focus().insertContent({ type: 'text', text }).run();
    return;
  }
  const field = sourceField.value?.$el.querySelector('textarea');
  const at = field?.selectionStart ?? value.value.length;
  value.value = value.value.slice(0, at) + text + value.value.slice(field?.selectionEnd ?? at);
}
defineExpose({ insert });

type Action = { icon: string; label: string; active?: () => boolean; run: () => void };
const actions = computed<Action[]>(() => {
  const chain = () => editor.value!.chain().focus();
  return [
    { icon: mdiFormatBold, label: t('html.bold'), active: () => editor.value!.isActive('bold'), run: () => chain().toggleBold().run() },
    { icon: mdiFormatItalic, label: t('html.italic'), active: () => editor.value!.isActive('italic'), run: () => chain().toggleItalic().run() },
    { icon: mdiFormatUnderline, label: t('html.underline'), active: () => editor.value!.isActive('underline'), run: () => chain().toggleUnderline().run() },
    { icon: mdiFormatStrikethrough, label: t('html.strike'), active: () => editor.value!.isActive('strike'), run: () => chain().toggleStrike().run() },
    { icon: mdiFormatHeader2, label: t('html.heading', { level: 2 }), active: () => editor.value!.isActive('heading', { level: 2 }), run: () => chain().toggleHeading({ level: 2 }).run() },
    { icon: mdiFormatHeader3, label: t('html.heading', { level: 3 }), active: () => editor.value!.isActive('heading', { level: 3 }), run: () => chain().toggleHeading({ level: 3 }).run() },
    { icon: mdiFormatListBulleted, label: t('html.bulletList'), active: () => editor.value!.isActive('bulletList'), run: () => chain().toggleBulletList().run() },
    { icon: mdiFormatListNumbered, label: t('html.orderedList'), active: () => editor.value!.isActive('orderedList'), run: () => chain().toggleOrderedList().run() },
    { icon: mdiFormatQuoteClose, label: t('html.blockquote'), active: () => editor.value!.isActive('blockquote'), run: () => chain().toggleBlockquote().run() },
    { icon: mdiLink, label: t('html.link'), active: () => editor.value!.isActive('link'), run: openLink },
    ...ALIGNMENTS.map(({ align, icon, label }) => ({ icon, label: t(label), active: () => alignment() === align, run: () => setAlignment(align) })),
    { icon: mdiUndo, label: t('html.undo'), run: () => chain().undo().run() },
    { icon: mdiRedo, label: t('html.redo'), run: () => chain().redo().run() },
  ];
});

// Alignment, as style of the paragraph or heading

const ALIGNMENTS = [
  { align: 'left', icon: mdiFormatAlignLeft, label: 'html.alignLeft' },
  { align: 'center', icon: mdiFormatAlignCenter, label: 'html.alignCenter' },
  { align: 'right', icon: mdiFormatAlignRight, label: 'html.alignRight' },
] as const;

function textBlock(): { name: 'heading' | 'paragraph'; style: string | null } {
  const name = editor.value!.isActive('heading') ? 'heading' : 'paragraph';
  return { name, style: (editor.value!.getAttributes(name).style as string | null | undefined) ?? null };
}

function alignment(): string | null {
  return /text-align:\s*(\w+)/.exec(textBlock().style ?? '')?.[1] ?? null;
}

function setAlignment(align: string): void {
  const { name, style } = textBlock();
  // a second click takes the alignment away
  editor.value!.chain().focus().updateAttributes(name, { style: withStyle(style, 'text-align', alignment() === align ? null : align) }).run();
}

// Pictures of the media manager

/** Only with the right and a server that has the endpoints of the picker (both sent since the same version). */
const canPickImage = computed(() => session.session?.privileges !== undefined && session.can('mediamanager', 'read'));
const picker = ref(false);
const pickerUsed = ref(false);
const imageDialog = ref(false);
const imagePath = ref<string | null>(null);
const imageAlt = ref('');
const imageWidth = ref('');
const imageHeight = ref('');

function openImage(): void {
  if (editor.value!.isActive('image')) {
    const attributes = editor.value!.getAttributes('image');
    imagePath.value = null;
    imageAlt.value = String(attributes.alt ?? '');
    imageWidth.value = String(attributes.width ?? '');
    imageHeight.value = String(attributes.height ?? '');
    imageDialog.value = true;
    return;
  }
  pickerUsed.value = true;
  picker.value = true;
}

function chooseImage([medium]: Medium[]): void {
  if (medium?.file) {
    imagePath.value = medium.file;
    imageAlt.value = medium.description;
    imageWidth.value = '';
    imageHeight.value = '';
    imageDialog.value = true;
  }
}

function sizeOf(text: string): string | null {
  return /^[1-9]\d{0,4}$/.test(text.trim()) ? text.trim() : null;
}

function randomId(): string {
  return Array.from(crypto.getRandomValues(new Uint8Array(8)), (byte) => byte.toString(16).padStart(2, '0')).join('');
}

function saveImage(): void {
  const attributes = { alt: imageAlt.value.trim(), width: sizeOf(String(imageWidth.value)), height: sizeOf(String(imageHeight.value)) };
  const chain = editor.value!.chain().focus();
  if (imagePath.value === null) {
    chain.updateAttributes('image', attributes).run();
  } else {
    chain.insertContent({ type: 'image', attrs: { ...mediaImage(imagePath.value, randomId()), ...attributes } }).run();
  }
  imageDialog.value = false;
}

function removeImage(): void {
  editor.value!.chain().focus().deleteSelection().run();
  imageDialog.value = false;
}

// Tables

const tableDialog = ref(false);
const tableMenu = ref(false);
const tableRows = ref(3);
const tableColumns = ref(3);
const tableHeader = ref(true);

/** One button for both: the menu inside a table, else the dialog for a new one. */
function openTable(): void {
  if (editor.value!.isActive('table')) {
    tableMenu.value = true;
  } else {
    tableDialog.value = true;
  }
}

function insertTable(): void {
  const size = (number: unknown, max: number): number => Math.min(max, Math.max(1, Math.trunc(Number(number)) || 1));
  editor.value!.chain().focus().insertContent(tableContent(size(tableRows.value, 50), size(tableColumns.value, 20), tableHeader.value)).run();
  tableDialog.value = false;
}

const TABLE_ACTIONS = [
  { label: 'html.rowBefore', command: addRowBefore },
  { label: 'html.rowAfter', command: addRowAfter },
  { label: 'html.rowDelete', command: deleteRow },
  { label: 'html.columnBefore', command: addColumnBefore },
  { label: 'html.columnAfter', command: addColumnAfter },
  { label: 'html.columnDelete', command: deleteColumn },
  { label: 'html.headerRow', command: toggleHeaderRow },
  { label: 'html.tableDelete', command: deleteTable },
];

function runTable(command: (typeof TABLE_ACTIONS)[number]['command']): void {
  const { state, view } = editor.value!;
  command(state, view.dispatch);
  view.focus();
}

const linkDialog = ref(false);
const linkHref = ref('');
const linkError = computed(() => (linkHref.value.trim() === '' || allowedLink(linkHref.value) ? [] : [t('html.linkInvalid')]));

function openLink(): void {
  linkHref.value = (editor.value?.getAttributes('link').href as string | undefined) ?? '';
  linkDialog.value = true;
}

function saveLink(): void {
  const href = linkHref.value.trim();
  if (href !== '' && !allowedLink(href)) {
    return;
  }
  const chain = editor.value!.chain().focus().extendMarkRange('link');
  (href === '' ? chain.unsetLink() : chain.setLink({ href })).run();
  linkDialog.value = false;
}

// a closed dialog leaves the focus nowhere: back to the text, also after "cancel"
watch([linkDialog, imageDialog, tableDialog, picker], (now, before) => {
  if (before.includes(true) && !now.includes(true)) {
    editor.value?.commands.focus();
  }
});

const messages = computed(() => {
  const parts = [props.hint];
  if (lost.value.length > 0) {
    parts.unshift(t('html.sourceOnly', { markup: lost.value.slice(0, 5).join(', ') }));
  }
  return parts.filter(Boolean).join(' · ');
});
</script>

<template>
  <v-input :hint="messages" :error-messages="errorMessages" :disabled="disabled" persistent-hint class="html-editor">
    <div class="w-100">
      <div class="text-body-2 text-medium-emphasis mb-1">{{ label }}</div>
      <div class="html-editor__frame" :class="{ 'html-editor__frame--error': (errorMessages ?? []).length > 0, 'html-editor__frame--readonly': disabled }">
        <div v-if="!disabled" class="html-editor__toolbar d-flex flex-wrap ga-1 pa-1" role="toolbar" :aria-label="t('html.toolbar', { field: label })">
          <template v-if="!source && editor">
            <v-btn
              v-for="action in actions"
              :key="action.label"
              :icon="action.icon"
              :aria-label="action.label"
              :title="action.label"
              :aria-pressed="action.active ? action.active() : undefined"
              :active="action.active ? action.active() : false"
              :disabled="disabled"
              size="small"
              variant="text"
              density="comfortable"
              @click="action.run"
            />
            <v-btn
              v-if="canPickImage || editor.isActive('image')"
              :icon="mdiImagePlusOutline"
              :aria-label="editor.isActive('image') ? t('html.imageEdit') : t('html.image')"
              :title="editor.isActive('image') ? t('html.imageEdit') : t('html.image')"
              :active="editor.isActive('image')"
              :disabled="disabled"
              size="small"
              variant="text"
              density="comfortable"
              @click="openImage"
            />
            <v-btn
              :icon="mdiTable"
              :aria-label="editor.isActive('table') ? t('html.table') : t('html.tableInsert')"
              :title="editor.isActive('table') ? t('html.table') : t('html.tableInsert')"
              :active="editor.isActive('table')"
              :disabled="disabled"
              :aria-haspopup="editor.isActive('table') ? 'menu' : 'dialog'"
              size="small"
              variant="text"
              density="comfortable"
              @click="openTable"
            >
              <v-icon :icon="mdiTable" />
              <v-menu v-model="tableMenu" activator="parent" :open-on-click="false">
                <v-list density="compact">
                  <v-list-item v-for="action in TABLE_ACTIONS" :key="action.label" :title="t(action.label)" @click="runTable(action.command)" />
                </v-list>
              </v-menu>
            </v-btn>
            <v-divider vertical class="mx-1" />
          </template>
          <v-btn
            :prepend-icon="mdiCodeTags"
            :active="source"
            :aria-pressed="source"
            :disabled="disabled || (source && lost.length > 0)"
            size="small"
            variant="text"
            @click="toggleSource"
          >
            {{ t('form.htmlSource') }}
          </v-btn>
        </div>
        <v-divider v-if="!disabled" />
        <v-textarea
          v-if="source"
          ref="sourceField"
          v-model="value"
          :aria-label="label"
          :maxlength="maxlength"
          :disabled="disabled"
          class="source-code"
          variant="plain"
          auto-grow
          rows="4"
          hide-details
        />
        <EditorContent v-else :editor="editor" class="html-editor__content pa-3" />
      </div>
    </div>
  </v-input>

  <v-dialog v-model="linkDialog" max-width="480" :aria-label="t('html.link')">
    <v-card>
      <v-card-title tag="h2">{{ t('html.link') }}</v-card-title>
      <v-card-text>
        <v-text-field
          v-model="linkHref"
          :label="t('html.linkTarget')"
          :hint="t('html.linkHint')"
          :error-messages="linkError"
          persistent-hint
          autofocus
          @keydown.enter.prevent="saveLink"
        />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn @click="linkDialog = false">{{ t('html.cancel') }}</v-btn>
        <v-btn color="primary" :disabled="linkError.length > 0" @click="saveLink">{{ t('html.apply') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <MediaPicker v-if="pickerUsed" v-model:open="picker" accept="image" @chosen="chooseImage" />
  <v-dialog v-model="imageDialog" max-width="480" :aria-label="imagePath === null ? t('html.imageEdit') : t('html.image')">
    <v-card>
      <v-card-title tag="h2">{{ imagePath === null ? t('html.imageEdit') : t('html.image') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="imageAlt" :label="t('html.imageAlt')" :hint="t('html.imageAltHint')" maxlength="250" persistent-hint autofocus class="mb-4" @keydown.enter.prevent="saveImage" />
        <div class="d-flex ga-2">
          <v-text-field v-model="imageWidth" type="number" min="1" :label="t('html.imageWidth')" hide-details @keydown.enter.prevent="saveImage" />
          <v-text-field v-model="imageHeight" type="number" min="1" :label="t('html.imageHeight')" hide-details @keydown.enter.prevent="saveImage" />
        </div>
        <p class="text-caption mt-1">{{ t('html.imageSizeHint') }}</p>
      </v-card-text>
      <v-card-actions>
        <v-btn v-if="imagePath === null" color="error" @click="removeImage">{{ t('html.imageRemove') }}</v-btn>
        <v-spacer />
        <v-btn @click="imageDialog = false">{{ t('html.cancel') }}</v-btn>
        <v-btn color="primary" @click="saveImage">{{ t('html.apply') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <v-dialog v-model="tableDialog" max-width="420" :aria-label="t('html.tableInsert')">
    <v-card>
      <v-card-title tag="h2">{{ t('html.tableInsert') }}</v-card-title>
      <v-card-text>
        <div class="d-flex ga-2">
          <v-text-field v-model="tableRows" type="number" min="1" max="50" :label="t('html.tableRows')" hide-details autofocus @keydown.enter.prevent="insertTable" />
          <v-text-field v-model="tableColumns" type="number" min="1" max="20" :label="t('html.tableColumns')" hide-details @keydown.enter.prevent="insertTable" />
        </div>
        <v-checkbox v-model="tableHeader" :label="t('html.tableHeader')" hide-details />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn @click="tableDialog = false">{{ t('html.cancel') }}</v-btn>
        <v-btn color="primary" @click="insertTable">{{ t('html.apply') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.html-editor__frame {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.html-editor__frame--readonly {
  background: rgb(var(--v-theme-surface-light));
}
.html-editor__frame--error {
  border-color: rgb(var(--v-theme-error));
}
.source-code :deep(textarea) {
  font-family: monospace;
  padding-inline: 12px;
}
.html-editor__content :deep(.ProseMirror) {
  min-height: 6rem;
  outline: none;
  white-space: pre-wrap;
  word-wrap: break-word;
}
.html-editor__content :deep(.ProseMirror:focus-visible) {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: 4px;
}
.html-editor__content :deep(.ProseMirror > * + *) {
  margin-top: 0.75em;
}
.html-editor__content :deep(.ProseMirror ul),
.html-editor__content :deep(.ProseMirror ol) {
  padding-left: 1.5rem;
}
.html-editor__content :deep(.ProseMirror blockquote) {
  border-left: 3px solid rgba(var(--v-border-color), var(--v-border-opacity));
  padding-left: 1rem;
}
.html-editor__content :deep(.ProseMirror pre) {
  font-family: monospace;
  white-space: pre;
  overflow-x: auto;
}
.html-editor__content :deep(.ProseMirror table) {
  width: 100%;
  border-collapse: collapse;
}
.html-editor__content :deep(.ProseMirror td),
.html-editor__content :deep(.ProseMirror th) {
  position: relative;
  min-width: 2rem;
  padding: 4px 8px;
  /* only in the editor, so tables without border can be seen */
  border: 1px dashed rgba(var(--v-theme-on-surface), 0.4);
  text-align: start;
  vertical-align: top;
}
.html-editor__content :deep(.ProseMirror .selectedCell) {
  background: rgba(var(--v-theme-primary), 0.15);
}
.html-editor__content :deep(.html-editor__image) {
  display: inline-block;
  max-width: 100%;
}
.html-editor__content :deep(.html-editor__image img) {
  max-width: 100%;
  vertical-align: bottom;
}
.html-editor__content :deep(.html-editor__image--missing) {
  padding: 4px 8px;
  border: 1px dashed currentcolor;
  font-size: 0.875rem;
}
.html-editor__content :deep(.html-editor__image.ProseMirror-selectednode) {
  outline: 3px solid rgb(var(--v-theme-primary));
}
</style>
