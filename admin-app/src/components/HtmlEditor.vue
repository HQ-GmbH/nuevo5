<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// HTML fields (C2e): visual editor (Tiptap) with a switch to the source code. The value is stored as it
// is, like TinyMCE in the old backend does; the visual editor itself only produces the markup in
// EDITOR_MARKUP (no scripts, styles or event attributes). A value with other markup opens in source
// mode, and the visual mode stays locked for it, because the editor would drop that markup.
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import {
  mdiCodeTags, mdiFormatBold, mdiFormatHeader2, mdiFormatHeader3, mdiFormatItalic, mdiFormatListBulleted,
  mdiFormatListNumbered, mdiFormatQuoteClose, mdiFormatStrikethrough, mdiFormatUnderline, mdiLink, mdiRedo, mdiUndo,
} from '@mdi/js';
import { allowedLink, unsupportedMarkup } from '../html';

const props = defineProps<{
  label: string;
  hint?: string;
  errorMessages?: string[];
  disabled?: boolean;
  maxlength?: number;
}>();
const value = defineModel<string>({ required: true });
const { t } = useI18n();

const lost = computed(() => unsupportedMarkup(value.value));
const source = ref(lost.value.length > 0);
/** Last value the visual editor reported, to tell its own updates from changes outside. */
let emitted: string | null = null;

const editor = useEditor({
  content: source.value ? '' : value.value,
  editable: !props.disabled,
  // the page's Content-Security-Policy allows no <style> without nonce; the rules are below
  injectCSS: false,
  extensions: [
    StarterKit.configure({
      // no empty paragraph appended after lists or quotes: it would end up in the stored value
      trailingNode: false,
      link: {
        openOnClick: false,
        autolink: false,
        linkOnPaste: false,
        // keep links as they are: no target, rel or class added
        HTMLAttributes: { target: null, rel: null, class: null },
        isAllowedUri: (url: string) => allowedLink(url),
      },
    }),
  ],
  editorProps: { attributes: { 'aria-label': props.label, 'aria-multiline': 'true', role: 'textbox' } },
  onUpdate: ({ editor: current }) => {
    emitted = current.isEmpty ? '' : current.getHTML();
    value.value = emitted;
  },
});

watch(value, (next) => {
  if (source.value || next === emitted || editor.value === undefined) {
    return;
  }
  emitted = null;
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
    { icon: mdiUndo, label: t('html.undo'), run: () => chain().undo().run() },
    { icon: mdiRedo, label: t('html.redo'), run: () => chain().redo().run() },
  ];
});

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
      <div class="html-editor__frame" :class="{ 'html-editor__frame--error': (errorMessages ?? []).length > 0 }">
        <div class="html-editor__toolbar d-flex flex-wrap ga-1 pa-1" role="toolbar" :aria-label="t('html.toolbar', { field: label })">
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
        <v-divider />
        <v-textarea
          v-if="source"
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

  <v-dialog v-model="linkDialog" max-width="480">
    <v-card :title="t('html.link')">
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
</template>

<style scoped>
.html-editor__frame {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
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
</style>
