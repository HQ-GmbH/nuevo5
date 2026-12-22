<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Rights of a role: every area with one choice (no access, only see, single rights, full access) and its single rights
// on demand. Rights that need others bring them along and say so; a preview sums up what the role may do.
import { mdiChevronDown, mdiChevronUp, mdiMagnify } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RolePrivilege, RolePrivileges, RoleResource } from '../../api/types/users-roles';
import { useRightNames } from './rightNames';
import { add, buildCatalog, type Choice, groupAreas, has, isPowerful, notGrantable, remove, setWhole, type Step } from './privileges';

type Level = 'none' | 'read' | 'custom' | 'whole';

const props = defineProps<{ data: RolePrivileges; readonly?: boolean }>();
const choice = defineModel<Choice>({ required: true });
const { t } = useI18n();
const { areaLabel, areaText, rightLabel, fullName } = useRightNames();

const search = ref('');
const onlyGranted = ref(false);
const opened = ref<ReadonlySet<number>>(new Set());
const notice = ref('');

const catalog = computed(() => buildCatalog(props.data.resources));
const owned = (resource: RoleResource): RolePrivilege[] => resource.privileges.filter((privilege) => has(catalog.value, choice.value, privilege.id));
const isWhole = (resource: RoleResource): boolean => resource.inherited || choice.value.resources.has(resource.id);
const readRight = (resource: RoleResource): RolePrivilege | undefined => resource.privileges.find((privilege) => privilege.name === 'read');

function matches(resource: RoleResource): boolean {
  if (onlyGranted.value && !isWhole(resource) && owned(resource).length === 0) {
    return false;
  }
  const words = search.value.trim().toLowerCase();

  return words === '' || [areaLabel(resource), areaText(resource), resource.name, resource.plugin ?? '', ...resource.privileges.map((privilege) => rightLabel(resource, privilege))]
    .some((text) => text.toLowerCase().includes(words));
}

const groups = computed(() => groupAreas(props.data.resources.filter(matches), areaLabel));

function level(resource: RoleResource): Level {
  if (isWhole(resource)) {
    return 'whole';
  }
  const rights = owned(resource);
  if (rights.length === 0) {
    return 'none';
  }

  return rights.length === 1 && rights[0]!.name === 'read' ? 'read' : 'custom';
}

function levelItems(resource: RoleResource): Array<{ title: string; value: Level; props: { disabled: boolean } }> {
  const read = readRight(resource);
  const inherited = resource.inherited || resource.privileges.some((privilege) => privilege.inherited);
  const items: Array<[Level, boolean]> = [
    ['none', !inherited],
    ...(read ? [['read', !resource.inherited && notGrantable(catalog.value, choice.value, [read.id]).length === 0] as [Level, boolean]] : []),
    ['custom', !resource.inherited && resource.privileges.length > 0],
    ['whole', choice.value.resources.has(resource.id) || (resource.grantable && notGrantable(catalog.value, choice.value, resource.privileges.map((privilege) => privilege.id)).length === 0)],
  ];

  return items.map(([value, possible]) => ({ title: t(`access.editor.levels.${value}`), value, props: { disabled: !possible } }));
}

function apply(step: Step, text: 'access.editor.addedToo' | 'access.editor.removedToo'): void {
  choice.value = { resources: step.resources, privileges: step.privileges };
  notice.value = step.also.length === 0 ? '' : t(text, { list: names(step.also) });
}

function names(ids: readonly number[]): string {
  return ids.map((id) => fullName(catalog.value, id)).join(', ');
}

function setLevel(resource: RoleResource, value: Level): void {
  const own = resource.privileges.filter((privilege) => !privilege.inherited).map((privilege) => privilege.id);
  if (value === 'whole') {
    apply(setWhole(catalog.value, choice.value, resource.id, true), 'access.editor.addedToo');
    return;
  }
  if (value === 'custom') {
    if (choice.value.resources.has(resource.id)) {
      apply(setWhole(catalog.value, choice.value, resource.id, false), 'access.editor.addedToo');
    }
    setOpen(resource.id, true);
    return;
  }
  const read = readRight(resource);
  const keep = value === 'read' && read ? read.id : null;
  const removed = remove(catalog.value, choice.value, own.filter((id) => id !== keep));
  // an area without single rights
  const resources = new Set([...removed.resources].filter((id) => id !== resource.id));
  const cleared = { ...removed, resources };
  if (keep === null) {
    apply(cleared, 'access.editor.removedToo');
    return;
  }
  const added = add(catalog.value, cleared, [keep]);
  if (cleared.also.length > 0) {
    apply({ ...added, also: cleared.also }, 'access.editor.removedToo');
  } else {
    apply(added, 'access.editor.addedToo');
  }
}

function toggle(privilege: RolePrivilege, on: boolean): void {
  if (on) {
    apply(add(catalog.value, choice.value, [privilege.id]), 'access.editor.addedToo');
  } else {
    apply(remove(catalog.value, choice.value, [privilege.id]), 'access.editor.removedToo');
  }
}

function locked(resource: RoleResource, privilege: RolePrivilege): boolean {
  return props.readonly === true || isWhole(resource) || privilege.inherited || exceeds(privilege);
}

function exceeds(privilege: RolePrivilege): boolean {
  return !has(catalog.value, choice.value, privilege.id) && notGrantable(catalog.value, choice.value, [privilege.id]).length > 0;
}

function setOpen(id: number, value: boolean): void {
  const next = new Set(opened.value);
  if (value) {
    next.add(id);
  } else {
    next.delete(id);
  }
  opened.value = next;
}

/** Without the area if it is the same one */
function neededName(resource: RoleResource, id: number): string {
  const same = resource.privileges.find((privilege) => privilege.id === id);

  return same ? rightLabel(resource, same) : fullName(catalog.value, id);
}

/** Short explanation behind a right */
function remark(resource: RoleResource, privilege: RolePrivilege): string {
  const needs = privilege.requires.filter((id) => catalog.value.privilegeById.has(id));

  return [
    ...(privilege.inherited || resource.inherited ? [t('access.editor.inherited')] : []),
    ...(!props.readonly && exceeds(privilege) ? [t('access.editor.notGrantable')] : []),
    ...(needs.length > 0 ? [t('access.editor.needs', { list: needs.map((id) => neededName(resource, id)).join(', ') })] : []),
  ].join(' · ');
}

const preview = computed(() => {
  const list = { whole: [] as string[], custom: [] as string[], read: [] as string[] };
  for (const { resources } of groupAreas(props.data.resources, areaLabel)) {
    for (const resource of resources) {
      const value = level(resource);
      if (value === 'custom') {
        list.custom.push(`${areaLabel(resource)} (${owned(resource).map((privilege) => rightLabel(resource, privilege)).join(', ')})`);
      } else if (value !== 'none') {
        list[value].push(areaLabel(resource));
      }
    }
  }

  return [
    { title: t('access.editor.previewWhole'), areas: list.whole },
    { title: t('access.editor.previewCustom'), areas: list.custom },
    { title: t('access.editor.previewRead'), areas: list.read },
  ].filter((entry) => entry.areas.length > 0);
});
</script>

<template>
  <p class="mb-3">{{ t('access.editor.intro') }}</p>
  <div class="editor__tools">
    <v-text-field v-model="search" :label="t('access.editor.search')" :prepend-inner-icon="mdiMagnify" density="compact" hide-details clearable @click:clear="search = ''" />
    <v-checkbox v-model="onlyGranted" :label="t('access.editor.onlyGranted')" density="compact" hide-details />
  </div>
  <div role="status" class="editor__notice">
    <v-alert v-if="notice" color="primary" variant="flat" density="compact" class="mb-3" closable @click:close="notice = ''">{{ notice }}</v-alert>
  </div>
  <p v-if="data.otherRules > 0" class="text-body-2 mb-3">{{ t('access.editor.other', data.otherRules) }}</p>

  <p v-if="groups.length === 0">{{ t('access.editor.nothing') }}</p>
  <section v-for="{ group, resources } in groups" :key="group" class="mb-5">
    <h3 class="text-subtitle-1 font-weight-medium mb-2">{{ t(`rights.group.${group}`) }}</h3>
    <ul class="editor__areas">
      <li v-for="resource in resources" :key="resource.id">
        <div class="editor__area">
          <div class="editor__name">
            <span class="font-weight-medium">{{ areaLabel(resource) }}</span>
            <v-chip v-if="resource.plugin" size="x-small" variant="tonal" label class="ml-2">{{ t('access.editor.plugin', { name: resource.plugin }) }}</v-chip>
            <span v-if="areaText(resource)" class="d-block text-body-2 text-medium-emphasis">{{ areaText(resource) }}</span>
          </div>
          <v-select
            :model-value="level(resource)"
            :items="levelItems(resource)"
            :readonly="readonly"
            :aria-label="t('access.editor.level', { area: areaLabel(resource) })"
            density="compact"
            variant="outlined"
            hide-details
            class="editor__level"
            @update:model-value="setLevel(resource, $event)"
          />
          <v-btn
            v-if="resource.privileges.length > 0"
            variant="text"
            size="small"
            :append-icon="opened.has(resource.id) ? mdiChevronUp : mdiChevronDown"
            :aria-expanded="opened.has(resource.id)"
            :aria-label="t('access.editor.detailsOf', { area: areaLabel(resource) })"
            class="editor__toggle"
            @click="setOpen(resource.id, !opened.has(resource.id))"
          >
            {{ t('access.editor.details') }} ({{ t('access.editor.count', { count: owned(resource).length, total: resource.privileges.length }) }})
          </v-btn>
        </div>
        <div v-if="opened.has(resource.id)" class="editor__rights" role="group" :aria-label="t('access.editor.detailsOf', { area: areaLabel(resource) })">
          <div v-for="privilege in resource.privileges" :key="privilege.id">
            <v-checkbox-btn
              :model-value="has(catalog, choice, privilege.id)"
              :disabled="locked(resource, privilege)"
              :label="rightLabel(resource, privilege)"
              density="compact"
              @update:model-value="toggle(privilege, $event === true)"
            />
            <v-chip v-if="isPowerful(resource.name, privilege.name)" size="x-small" color="warning" variant="tonal" label class="editor__remark">{{ t('access.editor.powerful') }}</v-chip>
            <span v-if="remark(resource, privilege)" class="editor__remark d-block text-caption text-medium-emphasis">{{ remark(resource, privilege) }}</span>
          </div>
          <p v-if="isWhole(resource)" class="editor__whole text-body-2">{{ t('access.editor.wholeHint') }}</p>
        </div>
      </li>
    </ul>
  </section>

  <v-card variant="tonal" class="mb-3">
    <v-card-title tag="h3" class="text-subtitle-1">{{ t('access.editor.preview') }}</v-card-title>
    <v-card-text>
      <p v-if="preview.length === 0">{{ t('access.editor.previewNone') }}</p>
      <dl v-else>
        <template v-for="entry in preview" :key="entry.title">
          <dt class="font-weight-medium">{{ entry.title }}</dt>
          <dd class="mb-2 ml-0">{{ entry.areas.join(', ') }}</dd>
        </template>
      </dl>
    </v-card-text>
  </v-card>
</template>

<style scoped>
/* always in view: a choice far down can bring along rights of other areas */
.editor__notice {
  position: sticky;
  top: calc(var(--v-layout-top, 48px) + 8px);
  z-index: 3;
}
.editor__tools {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: 8px 16px;
  align-items: center;
  margin-bottom: 12px;
}
.editor__areas {
  list-style: none;
  padding: 0;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.editor__areas > li {
  padding: 10px 12px;
}
.editor__areas > li + li {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.editor__area {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}
.editor__name {
  flex: 1 1 260px;
  min-width: 0;
}
.editor__level {
  flex: 0 1 200px;
  min-width: 180px;
}
.editor__toggle {
  min-width: 190px;
}
.editor__rights {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 6px 16px;
  margin-top: 10px;
  padding-top: 10px;
  border-top: 1px dashed rgba(var(--v-border-color), var(--v-border-opacity));
}
.editor__remark {
  margin-inline-start: 32px;
}
.editor__whole {
  grid-column: 1 / -1;
}
</style>
