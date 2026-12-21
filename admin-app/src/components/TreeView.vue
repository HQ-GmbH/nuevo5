<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts" generic="T extends TreeNode">
// Tree whose levels are loaded when they are opened (categories, albums, shop pages). A nested list with buttons, no
// role="tree": every button works with keyboard and screen reader without rules of its own. Moving: up, down and
// "move to" for every node, dragging as a shortcut for the mouse. The tree shows the move at once and saves nothing:
// the page handles "move" and calls reload() if saving fails. Texts: i18n/shared.ts.
import { computed, nextTick, ref, shallowRef, triggerRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { returnFocus } from '../focus';
import {
  addChildren, applyMove, findEntry, isSamePlace, isWithin, moveBeside, moveStep, pathIds,
  type TreeEntry, type TreeHit, type TreeLoader, type TreeMove, type TreeNode, type TreeState,
} from '../trees';
import TreeViewLevel, { type TreeContext } from './TreeViewLevel.vue';

const props = withDefaults(defineProps<{
  /** Loads one level, e.g. loadCategories() of trees.ts */
  load: TreeLoader<T>;
  /** Name of the tree for screen readers */
  label: string;
  selection?: 'none' | 'single' | 'multiple';
  /** Nodes opened at the start, from the top, e.g. the path of the selected node */
  openPath?: number[];
  movable?: boolean;
  /** Whether a node may be moved into another one; parent null is the top level */
  canDrop?: (node: T, parent: T | null) => boolean;
  /** Search for "move to"; without it only the tree is offered as target */
  search?: (text: string) => Promise<TreeHit[]>;
}>(), { selection: 'none' });
const selected = defineModel<number[]>('selected', { default: () => [] });
const emit = defineEmits<{
  /** The name of a node was pressed; path: IDs of the nodes above it, from the top */
  open: [node: T, path: number[]];
  move: [move: TreeMove<T>];
}>();
defineSlots<{ label(props: { node: T }): unknown; actions(props: { node: T }): unknown }>();
const { t } = useI18n();

const tree = shallowRef<TreeState<T>>({ entries: [], total: 0 });
const loading = ref(false);
const failed = ref(false);
const announcement = ref('');
const root = ref<HTMLElement | null>(null);

/** The state is changed in place; this redraws the tree. */
function redraw(): void {
  triggerRef(tree);
}

async function loadLevel(entry: TreeEntry<T> | null, more = false): Promise<void> {
  const state = tree.value;
  const present = entry === null ? state.entries : entry.children;
  if (entry === null) {
    loading.value = true;
  } else {
    entry.loading = true;
    redraw();
  }
  failed.value = false;
  try {
    const level = await props.load(entry?.node.id ?? null, more ? present.length : 0);
    if (entry === null) {
      state.entries = addChildren(more ? state.entries : [], level.items, null);
      state.total = level.total;
    } else {
      entry.children = addChildren(more ? entry.children : [], level.items, entry);
      entry.total = level.total;
      entry.loaded = true;
      entry.node = { ...entry.node, childCount: level.total };
    }
  } catch {
    failed.value = true;
  } finally {
    if (entry === null) {
      loading.value = false;
    } else {
      entry.loading = false;
    }
    redraw();
  }
}

async function toggle(entry: TreeEntry<T>): Promise<void> {
  if (!entry.open && !entry.loaded) {
    await loadLevel(entry);
  }
  entry.open = !entry.open && entry.loaded && entry.total > 0;
  redraw();
}

/** Opens the nodes of a path from the top, so the last one is visible. */
async function reveal(ids: number[]): Promise<void> {
  let level: TreeEntry<T> | null = null;
  for (const id of ids) {
    const items: Array<TreeEntry<T>> = level === null ? tree.value.entries : level.children;
    let entry = items.find((item) => item.node.id === id);
    while (!entry && (level === null ? tree.value.entries.length < tree.value.total : level.children.length < level.total)) {
      const before: number = level === null ? tree.value.entries.length : level.children.length;
      await loadLevel(level, true);
      const now: Array<TreeEntry<T>> = level === null ? tree.value.entries : level.children;
      entry = now.find((item) => item.node.id === id);
      if (now.length === before) {
        break;
      }
    }
    if (!entry) {
      return;
    }
    if (!entry.loaded) {
      await loadLevel(entry);
    }
    entry.open = entry.loaded && entry.total > 0;
    level = entry;
  }
  redraw();
}

function openIds(entries: ReadonlyArray<TreeEntry<T>>): number[] {
  return entries.flatMap((entry) => (entry.open ? [entry.node.id, ...openIds(entry.children)] : []));
}

/** Loads a level again, without argument the whole tree; open nodes are opened again. */
async function reload(parentId: number | null = null): Promise<void> {
  const entry = parentId === null ? null : findEntry(tree.value.entries, parentId);
  if (parentId !== null && entry === null) {
    return;
  }
  const open = openIds(entry === null ? tree.value.entries : entry.children);
  await loadLevel(entry);
  // parents come before their children in the list
  for (const id of open) {
    const again = findEntry(tree.value.entries, id);
    if (again !== null && again.node.childCount > 0) {
      await loadLevel(again);
      again.open = again.loaded && again.total > 0;
    }
  }
  if (entry !== null) {
    entry.open = entry.total > 0;
  }
  redraw();
}
defineExpose({ reload, reveal });

watch(() => props.load, async () => {
  tree.value = { entries: [], total: 0 };
  await loadLevel(null);
  if (props.openPath && props.openPath.length > 0) {
    await reveal(props.openPath);
  }
}, { immediate: true });

function select(entry: TreeEntry<T>): void {
  const { id } = entry.node;
  if (props.selection === 'multiple') {
    selected.value = selected.value.includes(id) ? selected.value.filter((item) => item !== id) : [...selected.value, id];
  } else if (props.selection === 'single') {
    selected.value = [id];
  }
  emit('open', entry.node, pathIds(entry));
}

// Moving

function siblings(entry: TreeEntry<T>): Array<TreeEntry<T>> {
  return entry.parent === null ? tree.value.entries : entry.parent.children;
}

function allowed(entry: TreeEntry<T>, parent: TreeEntry<T> | null): boolean {
  // the order within the own level can always be changed
  return parent === entry.parent || (!isWithin(parent, entry) && (props.canDrop?.(entry.node, parent?.node ?? null) ?? true));
}

function carryOut(move: TreeMove<T>, parentName: string | null): void {
  applyMove(tree.value, move);
  redraw();
  const entry = findEntry(tree.value.entries, move.node.id);
  const level = entry === null ? [] : siblings(entry);
  announcement.value = entry === null
    ? t('tree.movedInto', { name: move.node.name, parent: parentName ?? t('tree.top') })
    : t('tree.moved', { name: move.node.name, parent: entry.parent?.node.name ?? t('tree.top'), position: level.indexOf(entry) + 1 });
  emit('move', move);
}

async function step(entry: TreeEntry<T>, direction: -1 | 1): Promise<void> {
  const move = moveStep(siblings(entry), entry, direction);
  if (move === null) {
    return;
  }
  carryOut(move, null);
  await focusNode(entry.node.id, direction === -1 ? 'up' : 'down');
}

/** Focuses a button of a node; false if the node is not shown (its parent is closed). */
async function focusNode(id: number, button: string): Promise<boolean> {
  await nextTick();
  const element = root.value?.querySelector<HTMLElement>(`[data-node="${id}"] [data-action="${button}"]`);
  element?.focus();

  return element !== null && element !== undefined;
}

const dragged = shallowRef<TreeEntry<T> | null>(null);
const over = shallowRef<{ entry: TreeEntry<T>; place: 'before' | 'into' | 'after' } | null>(null);

function dragOver(entry: TreeEntry<T>, place: 'before' | 'into' | 'after'): boolean {
  const from = dragged.value;
  const target = place === 'into' ? entry : entry.parent;
  const possible = from !== null && !isWithin(entry, from) && allowed(from, target);
  over.value = possible ? { entry, place } : null;

  return possible;
}

async function drop(): Promise<void> {
  const from = dragged.value;
  const target = over.value;
  dragged.value = null;
  over.value = null;
  if (from === null || target === null) {
    return;
  }
  if (target.place === 'into') {
    await moveInto(from, target.entry.node.id, target.entry.node.name);
    return;
  }
  const move = moveBeside(siblings(target.entry), from, target.entry, target.place);
  if (move !== null && !isSamePlace(siblings(from), from, move)) {
    carryOut(move, null);
  }
}

/** Moves a node to the end of another one; the last child is asked for, as maybe not all children are loaded. */
async function moveInto(entry: TreeEntry<T>, parentId: number | null, parentName: string | null): Promise<void> {
  const target = parentId === null ? null : findEntry(tree.value.entries, parentId);
  const loaded = parentId === null ? tree.value.entries : target?.loaded ? target.children : null;
  const total = parentId === null ? tree.value.total : target?.total ?? null;
  let children: ReadonlyArray<{ id: number }> = (loaded ?? []).map((item) => item.node);
  if (loaded === null || children.length < (total ?? 0)) {
    try {
      let level = await props.load(parentId, Math.max(0, (total ?? 1) - 1));
      if (level.items.length === 0 && level.total > 0) {
        level = await props.load(parentId, level.total - 1);
      } else if (level.items.length < level.total && total === null) {
        // the target is not in the loaded part of the tree, so its number of children was unknown
        level = await props.load(parentId, level.total - 1);
      }
      children = level.items;
    } catch {
      failed.value = true;
      return;
    }
  }
  const last = children.filter((item) => item.id !== entry.node.id).at(-1);
  const move: TreeMove<T> = { node: entry.node, parentId, previousId: last?.id ?? null };
  if (!isSamePlace(siblings(entry), entry, move)) {
    carryOut(move, parentName);
  }
}

// "Move to": search or tree in a dialog

const moving = shallowRef<TreeEntry<T> | null>(null);
const moveOpen = ref(false);
returnFocus(moveOpen);
const target = ref<{ id: number | null; name: string } | null>(null);
const moveSearch = ref('');
const hits = shallowRef<TreeHit[] | null>(null);
const searchFailed = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

function openMove(entry: TreeEntry<T>): void {
  moving.value = entry;
  target.value = null;
  moveSearch.value = '';
  hits.value = null;
  moveOpen.value = true;
}

watch(moveSearch, (text) => {
  clearTimeout(timer);
  const search = (text ?? '').trim();
  if (search === '' || !props.search) {
    hits.value = null;
    return;
  }
  timer = setTimeout(async () => {
    searchFailed.value = false;
    try {
      const found = await props.search!(search);
      if (search === moveSearch.value?.trim()) {
        hits.value = found.filter((hit) => possibleTarget(hit.id, hit.pathIds));
      }
    } catch {
      searchFailed.value = true;
    }
  }, 300);
});

/** Not below itself; canDrop is asked if the node is loaded, else the server decides. */
function possibleTarget(id: number | null, path: readonly number[]): boolean {
  const entry = moving.value;
  if (entry === null || id === entry.node.id || path.includes(entry.node.id)) {
    return false;
  }
  const loaded = id === null ? null : findEntry(tree.value.entries, id);

  return id === null || loaded !== null ? allowed(entry, loaded) : true;
}

/** Node chosen in the tree of the dialog, which has its own state. */
const targetError = ref(false);
function chooseTarget(node: T, path: readonly number[]): void {
  const entry = moving.value;
  targetError.value = entry === null || node.id === entry.node.id || path.includes(entry.node.id)
    || (node.id !== entry.parent?.node.id && props.canDrop?.(entry.node, node) === false);
  target.value = targetError.value ? null : { id: node.id, name: node.name };
}

const topAllowed = computed(() => possibleTarget(null, []));

async function applyTarget(): Promise<void> {
  const entry = moving.value;
  const chosen = target.value;
  if (entry === null || chosen === null) {
    return;
  }
  moveOpen.value = false;
  await moveInto(entry, chosen.id, chosen.name);
  // a closed target does not show the node; then the target itself takes the focus
  if (!(await focusNode(entry.node.id, 'to')) && chosen.id !== null) {
    await focusNode(chosen.id, 'to');
  }
}

const context: TreeContext = {
  t,
  selection: computed(() => props.selection),
  movable: computed(() => props.movable === true),
  selected,
  dragged,
  over,
  toggle,
  select,
  step,
  openMove,
  more: (entry: TreeEntry<T> | null) => loadLevel(entry, true),
  dragStart: (entry: TreeEntry<T>) => {
    dragged.value = entry;
  },
  dragOver,
  drop,
  dragEnd: () => {
    dragged.value = null;
    over.value = null;
  },
};
</script>

<template>
  <div ref="root" class="tree-view">
    <v-alert v-if="failed" type="warning" variant="tonal" density="compact" role="alert" class="mb-2">
      {{ t('tree.loadFailed') }}
      <v-btn size="small" variant="text" @click="reload()">{{ t('tree.retry') }}</v-btn>
    </v-alert>
    <v-progress-linear v-if="loading" indeterminate :aria-label="t('tree.loading')" />
    <p v-else-if="!failed && tree.entries.length === 0" class="text-body-2">{{ t('tree.empty') }}</p>
    <TreeViewLevel :entries="tree.entries" :total="tree.total" :parent="null" :context="context" :label="label">
      <template #label="{ entry }"><slot name="label" :node="(entry as TreeEntry<T>).node">{{ entry.node.name }}</slot></template>
      <template v-if="$slots.actions" #actions="{ entry }"><slot name="actions" :node="(entry as TreeEntry<T>).node" /></template>
    </TreeViewLevel>
    <div class="d-sr-only" aria-live="polite">{{ announcement }}</div>

    <v-dialog v-if="movable" v-model="moveOpen" max-width="560" scrollable :aria-label="t('tree.moveTitle', { name: moving?.node.name ?? '' })">
      <v-card v-if="moving">
        <v-card-title tag="h2" class="text-wrap">{{ t('tree.moveTitle', { name: moving.node.name }) }}</v-card-title>
        <v-card-text>
          <p class="text-body-2 mb-3">{{ t('tree.moveText') }}</p>
          <v-text-field v-if="search" v-model="moveSearch" type="search" :label="t('tree.search')" maxlength="100" density="compact" hide-details clearable class="mb-3" />
          <v-btn v-if="topAllowed" block variant="text" class="justify-start" :active="target?.id === null" :aria-pressed="target?.id === null" @click="target = { id: null, name: t('tree.top') }; targetError = false">{{ t('tree.top') }}</v-btn>
          <v-alert v-if="searchFailed" type="warning" variant="tonal" density="compact" role="alert">{{ t('tree.searchFailed') }}</v-alert>
          <ul v-if="hits !== null" class="tree-view__hits" :aria-label="t('tree.hits')">
            <li v-for="hit in hits" :key="hit.id">
              <v-btn block variant="text" class="justify-start" :active="target?.id === hit.id" :aria-pressed="target?.id === hit.id" @click="target = { id: hit.id, name: hit.name }">{{ [...hit.path, hit.name].join(' › ') }}</v-btn>
            </li>
            <li v-if="hits.length === 0">{{ t('tree.noHits') }}</li>
          </ul>
          <TreeView v-else :load="load" :label="t('tree.targets')" selection="single" :selected="target === null || target.id === null ? [] : [target.id]" @open="chooseTarget" />
          <p v-if="targetError" class="text-error text-body-2" role="alert">{{ t('tree.notAllowed') }}</p>
          <p class="mt-3" aria-live="polite">{{ target ? t('tree.target', { parent: target.name }) : t('tree.noTarget') }}</p>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="moveOpen = false">{{ t('tree.cancel') }}</v-btn>
          <v-btn color="primary" variant="flat" :disabled="target === null" @click="applyTarget">{{ t('tree.move') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.tree-view__hits {
  list-style: none;
  padding: 0;
}
</style>
