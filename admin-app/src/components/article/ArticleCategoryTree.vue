<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One level of the category tree of the article page (C3c4), nested for open nodes. A plain nested list with
// buttons (expand with aria-expanded, assign), so it works with keyboard and screen readers without a tree widget.
import { mdiChevronDown, mdiChevronRight } from '@mdi/js';
import { useI18n } from 'vue-i18n';
import { categoryLabel, type ArticleCategory, type TreeEntry } from '../../articleCategories';

defineProps<{ entries: TreeEntry[]; total: number; parent: TreeEntry | null; assigned: Set<number>; canAssign: boolean }>();
const emit = defineEmits<{ toggle: [entry: TreeEntry]; assign: [category: ArticleCategory]; more: [parent: TreeEntry | null] }>();
const { t } = useI18n();
</script>

<template>
  <ul class="category-tree">
    <li v-for="node in entries" :key="node.category.id">
      <div class="d-flex align-center ga-1">
        <v-btn
          v-if="node.childCount > 0"
          :icon="node.open ? mdiChevronDown : mdiChevronRight"
          variant="text"
          size="x-small"
          :loading="node.loading"
          :aria-expanded="node.open ? 'true' : 'false'"
          :aria-label="t(node.open ? 'articleCategories.collapse' : 'articleCategories.expand', { name: node.category.name })"
          @click="emit('toggle', node)"
        />
        <span v-else class="tree-spacer" />
        <span class="flex-grow-1">
          {{ node.category.name }}
          <span v-if="!node.category.active" class="text-caption">({{ t('articleCategories.inactive') }})</span>
          <span v-if="node.category.blog" class="text-caption">({{ t('articleCategories.blog') }})</span>
        </span>
        <span v-if="assigned.has(node.category.id)" class="text-caption">{{ t('articleCategories.isAssigned') }}</span>
        <v-btn
          v-else-if="canAssign"
          variant="text"
          size="small"
          :aria-label="t('articleCategories.assignNamed', { name: categoryLabel(node.category) })"
          @click="emit('assign', node.category)"
        >
          {{ t('articleCategories.assign') }}
        </v-btn>
      </div>
      <ArticleCategoryTree
        v-if="node.open && node.children.length > 0"
        :entries="node.children"
        :total="node.total"
        :parent="node"
        :assigned="assigned"
        :can-assign="canAssign"
        @toggle="emit('toggle', $event)"
        @assign="emit('assign', $event)"
        @more="emit('more', $event)"
      />
    </li>
  </ul>
  <v-btn v-if="entries.length < total" variant="text" size="small" class="ms-6" @click="emit('more', parent)">
    {{ t('articleCategories.more', { shown: entries.length, total }) }}
  </v-btn>
</template>

<style scoped>
.category-tree {
  list-style: none;
  padding-left: 0;
}
.category-tree .category-tree {
  padding-left: 1.5rem;
}
.tree-spacer {
  display: inline-block;
  width: 28px;
  flex: none;
}
</style>
