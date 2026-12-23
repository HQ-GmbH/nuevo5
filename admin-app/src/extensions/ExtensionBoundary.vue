<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Boundary around a part of a page that may fail, e.g. the form of a plugin: its errors never replace the page. Shows
// "component" or, without one or if it fails, the content of the slot (docs/backend/admin-app-components.md).
import { type Component, computed, h, nextTick, onBeforeUnmount, onBeforeUpdate, onErrorCaptured, ref, shallowRef, useAttrs, useTemplateRef, type VNode, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { stopsPage } from '../pageFailure';
import { isHalfDrawn, separateContent } from './separateContent';
import { checkPlugins, extensions, pluginsChanged, reloadBackend } from './state';

defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{
  /** Loads the component on demand; another function loads anew, so keep it outside of the template. The component gets all attributes and listeners that are no properties of the boundary. */
  component?: () => Promise<{ default: Component }>;
  /** Name of the plugin for the message; null: a part of the core */
  plugin?: string | null;
  /** "page": the whole page; "cell": content of a slot in a table or line, a failed one is only a dash */
  mode?: 'page' | 'block' | 'cell';
  /** With mode "page": title of the page as long as the component does not show its own heading */
  heading?: string;
  /** What follows from the error here, shown after the message */
  note?: string;
}>(), { component: undefined, plugin: null, mode: 'block', heading: '', note: '' });
/** What is there now; "none": the slot failed as well or there is none */
type Stage = 'loading' | 'component' | 'slot' | 'none';
const emit = defineEmits<{ stage: [stage: Stage] }>();
const slots = defineSlots<{ default?: () => VNode[] }>();
const attrs = useAttrs();
const { t } = useI18n();

/** Loading longer than this counts as an error (milliseconds) */
const LIMIT = 15_000;
/** Errors of parts that are taken away, e.g. of a form that never got ready: nothing to tell the user. The built version reports the short name. */
const LEAVING = /^(beforeUnmount|unmounted) hook$|runtime-b?um$/;

const stage = ref<Stage>('loading');
const loaded = shallowRef<Component | null>(null);
/** The component or the slot had to go */
const failed = ref(false);
/** An error that left everything in place, e.g. of a click */
const notice = ref(false);
const attempt = ref(0);
const root = useTemplateRef<HTMLElement>('root');
/** The files of the plugin may be gone or new: trying again does not help then, but loading the page anew does */
const outdated = computed(() => failed.value && props.plugin !== null && pluginsChanged.value);
/** The server is asked for the state of the plugins */
const checking = ref(false);
const message = computed(() => (!failed.value ? t('extensions.actionFailed')
  : outdated.value ? t('extensions.changed')
    : props.plugin ? t(props.mode === 'page' ? 'extensions.failedPage' : 'extensions.failedPlugin', { plugin: props.plugin }) : t('extensions.failed')));

async function open(): Promise<void> {
  attempt.value += 1;
  const current = attempt.value;
  failed.value = false;
  notice.value = false;
  loaded.value = null;
  if (props.component === undefined) {
    stage.value = 'slot';
    return;
  }
  stage.value = 'loading';
  let timer: ReturnType<typeof setTimeout> | undefined;
  try {
    const module = await Promise.race([props.component(), new Promise<never>((_resolve, reject) => {
      timer = setTimeout(() => reject(new Error(`Not loaded within ${LIMIT / 1000} seconds`)), LIMIT);
    })]);
    if (!['object', 'function'].includes(typeof (module as Partial<typeof module> | undefined)?.default) || module.default === null) {
      throw new Error('The module exports no component');
    }
    // an answer after the limit or for a former component is late: something else is there already
    if (current === attempt.value) {
      loaded.value = module.default;
      stage.value = 'component';
    }
  } catch (error) {
    if (current === attempt.value) {
      report(error);
      replace();
      void compare();
    }
  } finally {
    clearTimeout(timer);
  }
}

/** Whether the plugin was switched off or updated in the meantime, before the user is offered to try again. */
async function compare(): Promise<void> {
  if (props.plugin === null || extensions.refresh === null) {
    return;
  }
  checking.value = true;
  await checkPlugins();
  checking.value = false;
}

/** For developers, never on the page: the text of an error may contain anything */
function report(error: unknown): void {
  console.error(props.plugin ? `Error in a part of the plugin "${props.plugin}"` : 'Error in a part of the page', error);
}

/** Counts the updates of the boundary: new attributes and slots draw the content again */
const revision = ref(0);
const { content: Content, discard } = separateContent(() => (stage.value === 'component' && loaded.value !== null ? h(loaded.value, { ...attrs }) : slots.default?.() ?? []), revision);

/** The failed content is still being drawn; further errors in it say nothing about what replaces it */
let leaving = false;
onBeforeUpdate(() => {
  leaving = false;
  revision.value += 1;
});

function replace(focused = document.activeElement): void {
  stage.value = stage.value !== 'slot' && slots.default !== undefined ? 'slot' : 'none';
  failed.value = true;
  void nextTick(() => {
    // it had the focus and is gone, also in a dialog of the content
    if (focused !== null && !focused.isConnected) {
      focusArea();
    }
  });
}

function focusArea(): void {
  root.value?.focus({ preventScroll: true });
}

onErrorCaptured((error, _instance, info) => {
  report(error);
  if (LEAVING.test(info)) {
    return false;
  }
  const focused = document.activeElement;
  const halfDrawn = isHalfDrawn(info);
  if (halfDrawn) {
    discard();
  }
  if (!halfDrawn && !stopsPage(info)) {
    notice.value = true;
  } else if (!leaving) {
    leaving = true;
    replace(focused);
  }
  return false;
});

function retry(): void {
  // the button goes away
  focusArea();
  void open();
}

function dismiss(): void {
  focusArea();
  notice.value = false;
}

watch(() => props.component, () => void open(), { immediate: true });
watch(stage, (value) => emit('stage', value), { immediate: true, flush: 'sync' });
onBeforeUnmount(() => { attempt.value += 1; });
</script>

<template>
  <template v-if="mode === 'cell'">
    <span v-if="stage === 'slot'" class="extension-boundary__cell"><Content /></span>
    <template v-else><span aria-hidden="true">–</span><span class="d-sr-only">{{ message }}</span></template>
  </template>
  <div v-else ref="root" tabindex="-1" class="extension-boundary">
    <h1 v-if="mode === 'page' && stage !== 'component' && stage !== 'slot'" class="mb-4">{{ heading }}</h1>
    <v-alert v-if="failed || notice" type="warning" variant="tonal" density="compact" role="alert" class="mb-4" :closable="!failed" @click:close="dismiss">
      <p class="mb-2">{{ message }} {{ note }}</p>
      <v-btn v-if="outdated" size="small" variant="outlined" @click="reloadBackend">{{ t('extensions.reloadPage') }}</v-btn>
      <v-btn v-else size="small" variant="outlined" :loading="checking" @click="retry">{{ t(failed ? 'extensions.retry' : 'extensions.reload') }}</v-btn>
      <v-btn v-if="mode === 'page' && failed" size="small" variant="text" class="ms-2" :active="false" :to="{ name: 'home' }">{{ t('errorPage.home') }}</v-btn>
    </v-alert>
    <v-progress-linear v-if="stage === 'loading'" indeterminate :aria-label="t('extensions.loading')" />
    <div v-else-if="stage !== 'none'" :key="`${attempt}-${stage}`"><Content /></div>
  </div>
</template>

<style scoped>
.extension-boundary:focus {
  outline: none;
}
.extension-boundary__cell {
  display: contents;
}
</style>
