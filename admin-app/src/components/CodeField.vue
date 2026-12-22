<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Input for code (Smarty, HTML, CSS, JSON) with line numbers, indenting and variables to insert. A plain text area, so
// browser functions (search, undo, spelling off) and screen readers work as usual. Tab indents; after Esc, Tab leaves
// the field, so nobody is trapped with the keyboard. Texts: i18n/shared.ts.
import { mdiCodeBraces } from '@mdi/js';
import { computed, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { type CodeVariable, indent, insertText, lineCount, newLine, offsetOfLine, outdent, positionOf, type TextEdit, variableGroups } from '../code';

const props = withDefaults(defineProps<{
  label: string;
  hint?: string;
  errorMessages?: string[];
  disabled?: boolean;
  readonly?: boolean;
  maxlength?: number;
  /** Visible lines; the field can be made higher with the mouse */
  rows?: number;
  /** Offered in "insert variable" */
  variables?: CodeVariable[];
}>(), { rows: 14 });
const value = defineModel<string>({ required: true });
const { t } = useI18n();
const id = useId();

const area = ref<HTMLTextAreaElement | null>(null);
const gutter = ref<HTMLElement | null>(null);
const lines = computed(() => lineCount(value.value));
const cursor = ref({ line: 1, column: 1 });
/** Esc was pressed: the next Tab moves on instead of indenting */
const leaving = ref(false);
const editable = computed(() => !props.disabled && !props.readonly);

function track(): void {
  if (area.value) {
    cursor.value = positionOf(area.value.value, area.value.selectionStart);
  }
}

function syncScroll(): void {
  if (gutter.value && area.value) {
    gutter.value.scrollTop = area.value.scrollTop;
  }
}

/** Carries out a change like typed input, so the browser can undo it. */
function apply(edit: TextEdit): void {
  const element = area.value;
  if (element === null || !editable.value) {
    return;
  }
  if (props.maxlength !== undefined && element.value.length - (edit.end - edit.start) + edit.text.length > props.maxlength) {
    return;
  }
  element.focus();
  element.setSelectionRange(edit.start, edit.end);
  // execCommand is deprecated, but the only way that keeps "undo"; setRangeText is the fallback
  const done = edit.text === '' ? document.execCommand('delete') : document.execCommand('insertText', false, edit.text);
  if (!done) {
    element.setRangeText(edit.text, edit.start, edit.end, 'end');
  }
  element.setSelectionRange(edit.selectionStart, edit.selectionEnd);
  value.value = element.value;
  track();
}

function onKeydown(event: KeyboardEvent): void {
  const element = area.value;
  if (element === null || event.isComposing || event.ctrlKey || event.metaKey || event.altKey) {
    return;
  }
  const { value: text, selectionStart: start, selectionEnd: end } = element;
  if (event.key === 'Escape') {
    // inside a dialog the first Esc only frees the Tab key, the second one closes the dialog
    if (!leaving.value && editable.value) {
      event.stopPropagation();
      leaving.value = true;
    }
    return;
  }
  if (event.key === 'Tab') {
    if (leaving.value || !editable.value) {
      return;
    }
    event.preventDefault();
    const edit = event.shiftKey ? outdent(text, start, end) : indent(text, start, end);
    if (edit !== null) {
      apply(edit);
    }
    return;
  }
  if (event.key !== 'Shift') {
    leaving.value = false;
  }
  if (event.key === 'Enter' && editable.value) {
    event.preventDefault();
    apply(newLine(text, start, end));
  }
}

const menu = ref(false);
const search = ref('');
const groups = computed(() => variableGroups(props.variables ?? [], search.value));

async function insert(variable: CodeVariable): Promise<void> {
  menu.value = false;
  search.value = '';
  await nextTick();
  if (area.value) {
    apply(insertText(area.value.selectionStart, area.value.selectionEnd, variable.value));
  }
}

/** Shows a line, e.g. the one a message of the server names. */
function goToLine(line: number): void {
  const element = area.value;
  if (element === null) {
    return;
  }
  const start = offsetOfLine(element.value, line);
  const end = element.value.indexOf('\n', start);
  element.focus();
  element.setSelectionRange(start, end === -1 ? element.value.length : end);
  element.scrollTop = Math.max(0, (line - 3) * parseFloat(getComputedStyle(element).lineHeight));
  track();
}
defineExpose({ goToLine });
</script>

<template>
  <v-input :hint="hint" :error-messages="errorMessages" :disabled="disabled" persistent-hint class="code-field">
    <div class="w-100">
      <div class="d-flex flex-wrap align-center ga-2 mb-1">
        <label :for="id" class="text-body-2 text-medium-emphasis flex-grow-1">{{ label }}</label>
        <v-menu v-if="(variables ?? []).length > 0 && editable" v-model="menu" :close-on-content-click="false" max-width="420">
          <template #activator="{ props: activator }">
            <v-btn v-bind="activator" size="small" variant="tonal" :prepend-icon="mdiCodeBraces">{{ t('code.insert') }}</v-btn>
          </template>
          <v-card>
            <v-card-text class="pa-3">
              <v-text-field v-model="search" type="search" :label="t('code.search')" density="compact" hide-details autofocus clearable @click:clear="search = ''" />
              <p v-if="groups.length === 0" class="mt-3">{{ t('code.none') }}</p>
              <div class="code-field__variables">
                <template v-for="{ group, items } in groups" :key="group">
                  <h4 v-if="group" class="text-caption mt-2">{{ group }}</h4>
                  <ul>
                    <li v-for="item in items" :key="item.value">
                      <button type="button" class="code-field__variable" @click="insert(item)">{{ item.label }}<code>{{ item.value }}</code></button>
                    </li>
                  </ul>
                </template>
              </div>
            </v-card-text>
          </v-card>
        </v-menu>
      </div>
      <div class="code-field__frame" :style="{ '--gutter': `calc(${Math.max(3, String(lines).length)}ch + 16px)` }" :class="{ 'code-field__frame--error': (errorMessages ?? []).length > 0 }">
        <div ref="gutter" class="code-field__gutter" aria-hidden="true"><div v-for="line in lines" :key="line" :class="{ 'code-field__current': line === cursor.line }">{{ line }}</div></div>
        <textarea
          :id="id"
          ref="area"
          v-model="value"
          class="code-field__area"
          :rows="rows"
          :disabled="disabled"
          :readonly="readonly"
          :maxlength="maxlength"
          :aria-describedby="`${id}-keys`"
          :aria-invalid="(errorMessages ?? []).length > 0 || undefined"
          wrap="off"
          spellcheck="false"
          autocapitalize="off"
          autocomplete="off"
          @keydown="onKeydown"
          @keyup="track"
          @click="track"
          @select="track"
          @scroll="syncScroll"
          @blur="leaving = false"
        />
      </div>
      <div class="d-flex flex-wrap justify-space-between ga-2 text-caption text-medium-emphasis">
        <span :id="`${id}-keys`">{{ readonly || disabled ? '' : t('code.keys') }}</span>
        <span>{{ t('code.position', cursor) }}</span>
      </div>
      <span class="d-sr-only" role="status">{{ leaving ? t('code.leaving') : '' }}</span>
    </div>
  </v-input>
</template>

<style scoped>
.code-field__frame {
  position: relative;
  display: flex;
  border: 1px solid rgba(var(--v-border-color), 0.38);
  border-radius: 4px;
  overflow: hidden;
}
.code-field__frame:focus-within {
  border-color: rgb(var(--v-theme-primary));
  box-shadow: 0 0 0 1px rgb(var(--v-theme-primary));
}
.code-field__frame--error {
  border-color: rgb(var(--v-theme-error));
}
.code-field__gutter,
.code-field__area {
  padding-block: 8px;
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 0.8125rem;
  line-height: 1.25rem;
}
.code-field__gutter {
  /* the area gives the height; the gutter only follows its scrolling */
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: var(--gutter);
  overflow: hidden;
  padding-inline: 8px;
  background: rgba(var(--v-theme-on-surface), 0.05);
  color: rgba(var(--v-theme-on-surface), 0.7);
  text-align: end;
  user-select: none;
}
.code-field__current {
  color: rgb(var(--v-theme-on-surface));
  font-weight: 700;
}
.code-field__area {
  flex: 1 1 auto;
  margin-inline-start: var(--gutter);
  min-width: 0;
  padding-inline: 8px;
  border: 0;
  outline: none;
  background: none;
  color: inherit;
  white-space: pre;
  overflow: auto;
  resize: vertical;
  tab-size: 2;
}
.code-field__variables {
  max-height: 320px;
  overflow: auto;
}
.code-field__variables ul {
  list-style: none;
  padding: 0;
}
.code-field__variable {
  display: block;
  width: 100%;
  padding: 6px 4px;
  border: 0;
  border-radius: 4px;
  background: none;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;
}
.code-field__variable:hover,
.code-field__variable:focus-visible {
  background: rgba(var(--v-theme-primary), 0.12);
}
.code-field__variable code {
  display: block;
  font-size: 0.75rem;
  overflow-wrap: anywhere;
}
</style>
