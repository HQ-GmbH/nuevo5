<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Choice of one category in the tree, beside the search of EntityField.
import { useI18n } from 'vue-i18n';
import TreeView from '../../components/TreeView.vue';
import { useSessionStore } from '../../stores/session';
import { loadCategories } from '../../trees';

const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ picked: [id: number] }>();
const { t } = useI18n();
const session = useSessionStore();
const load = loadCategories(() => session.api());

function pick(id: number): void {
  open.value = false;
  emit('picked', id);
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable :aria-label="t('banners.tree.title')">
    <v-card>
      <v-card-title tag="h2">{{ t('banners.tree.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('banners.tree.text') }}</p>
        <TreeView v-if="open" :load="load" :label="t('banners.tree.title')" @open="(node) => pick(node.id)">
          <template #label="{ node }">
            <span :class="{ 'text-medium-emphasis': !node.active }">{{ node.name }}</span>
            <v-chip v-if="!node.active" size="x-small" label class="ms-2">{{ t('banners.tree.inactive') }}</v-chip>
            <v-chip v-if="node.blog" size="x-small" label color="primary" variant="tonal" class="ms-2">{{ t('banners.tree.blog') }}</v-chip>
          </template>
        </TreeView>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('banners.tree.cancel') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
