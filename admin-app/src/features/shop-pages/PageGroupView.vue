<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One page group: name, whether and where the shop shows it, key for the templates.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { PageGroup } from '../../api/types/shop-pages';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { groupBody, type GroupEdit, groupForm, groupState, LIMITS, menuVariable, proposedKey, replaceableGroups } from './shopPages';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();

const data = ref<PageGroup | null>(null);
const groups = ref<PageGroup[]>([]);
const edit = ref<GroupEdit>(groupForm(null));
const stored = ref<GroupEdit>(groupForm(null));
const loading = ref(false);
const loadError = ref<string | null>(null);

const isNew = computed(() => props.id === undefined);
const readonly = computed(() => !session.can('site', isNew.value ? 'createGroup' : 'updateSite'));
const keyLocked = computed(() => !isNew.value && (data.value?.protected === true || !session.can('config', 'update')));
const body = computed(() => groupBody(stored.value, edit.value));
const dirty = computed(() => Object.keys(body.value).length > 0);
const targets = computed(() => replaceableGroups(groups.value, data.value?.id ?? null).map((group) => ({ value: group.id, title: group.name })));
const target = computed(() => groups.value.find((group) => group.id === edit.value.mappingId)?.name ?? '');
const state = computed(() => groupState(edit.value, groups.value));
const menuCode = computed(() => menuVariable(edit.value.key));

/** The key follows the name until someone types one */
const ownKey = ref(false);
watch(() => edit.value.name, (name) => {
  if (isNew.value && data.value === null && !ownKey.value) {
    edit.value.key = proposedKey(name ?? '');
  }
});

function apply(answer: PageGroup): void {
  data.value = answer;
  edit.value = groupForm(answer);
  stored.value = groupForm(answer);
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<Partial<GroupEdit>, PageGroup>({
  get method() {
    return isNew.value ? 'post' as const : 'put' as const;
  },
  path: () => (isNew.value ? '/page-groups' : `/page-groups/${props.id}`),
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    const created = isNew.value;
    apply(answer);
    if (created) {
      void router.replace({ name: 'page-group', params: { id: String(answer.id) } });
    }
  },
});
useUnsavedChanges(() => dirty.value);
const keyErrors = computed(() => (errors.value.some((error) => error.field === 'key' && error.code === 'invalid') ? [t('shopPages.groups.keyInvalid')] : fieldErrors('key')));

/** Templates name the key; the pages follow, a template does not. */
async function submit(force = false): Promise<void> {
  if (!isNew.value && body.value.key !== undefined && !(await ask({
    title: t('shopPages.groups.renameTitle'),
    text: t('shopPages.groups.renameText', { old: stored.value.key, next: body.value.key }),
    confirmLabel: t('shopPages.groups.renameConfirm'),
  }))) {
    return;
  }
  await save(body.value, force);
}

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  clear();
  data.value = null;
  ownKey.value = false;
  edit.value = groupForm(null);
  stored.value = groupForm(null);
  loading.value = true;
  try {
    groups.value = (await session.api().get<{ data: PageGroup[] }>('/page-groups')).data;
    if (id !== undefined && id === props.id) {
      const group = groups.value.find((item) => item.id === Number(id));
      if (group) {
        apply(group);
      } else {
        loadError.value = t('save.notFound');
      }
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  } finally {
    loading.value = false;
  }
}
// After creating, the address changes to the new group, which is there already
watch(() => props.id, (id) => {
  if (id === undefined || data.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });
</script>

<template>
  <PageHeader :title="isNew ? t('shopPages.groups.new') : (data?.name ?? t('shopPages.tab.groups'))">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'page-groups' }">{{ t('shopPages.groups.back') }}</v-btn>
      <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading || loadError !== null" @click="submit()">{{ t('shopPages.save') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('shopPages.tab.groups')" />

  <v-form v-if="isNew || data" :readonly="readonly" @submit.prevent>
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('shopPages.readOnly') }}</v-alert>
    <v-alert v-if="data?.protected" type="info" variant="tonal" density="compact" class="mb-4">{{ t('shopPages.group.draft') }}</v-alert>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('shopPages.groups.section.base') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="edit.name" :label="t('shopPages.groups.name')" :hint="t('shopPages.groups.nameHint')" persistent-hint required aria-required="true" :maxlength="LIMITS.name" class="mb-3" :error-messages="fieldErrors('name')" />
        <v-switch v-model="edit.active" color="primary" :label="t('shopPages.groups.active')" :hint="t('shopPages.groups.activeHint')" persistent-hint :error-messages="fieldErrors('active')" />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('shopPages.groups.section.shops') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('shopPages.groups.mappingIntro') }}</p>
        <v-select v-model="edit.mappingId" :items="[{ value: null, title: t('shopPages.groups.noMapping') }, ...targets]" :label="t('shopPages.groups.mapping')" :hint="t('shopPages.groups.mappingHint')" persistent-hint class="mb-3" :error-messages="fieldErrors('mappingId')" />
        <ShopSelect v-model="edit.shopIds" multiple :label="t('shopPages.groups.shops')" :hint="t(edit.mappingId === null ? 'shopPages.groups.shopsHint' : 'shopPages.groups.shopsHintMapping')" :readonly="readonly" class="mb-3" :error-messages="fieldErrors('shopIds')" />
        <v-alert :type="state === 'shown' ? 'info' : 'warning'" variant="tonal" density="compact" role="status">
          {{ state !== 'shown' ? t(`shopPages.group.${state}`) : edit.mappingId === null ? t('shopPages.group.shown') : t('shopPages.group.replaces', { name: target, count: edit.shopIds.length }) }}
        </v-alert>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('shopPages.groups.section.template') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="edit.key" :label="t('shopPages.groups.key')" :hint="t(keyLocked ? 'shopPages.groups.keyLocked' : 'shopPages.groups.keyHint')" persistent-hint required aria-required="true" :readonly="keyLocked || readonly" :maxlength="LIMITS.key" class="mb-3" :error-messages="keyErrors" @update:model-value="ownKey = true" />
        <p v-if="edit.key" class="text-body-2 mb-0">{{ t('shopPages.groups.keyCode') }} <code>{{ menuCode }}</code></p>
      </v-card-text>
    </v-card>
  </v-form>
</template>
