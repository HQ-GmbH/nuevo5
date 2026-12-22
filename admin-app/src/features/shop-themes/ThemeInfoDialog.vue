<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Details of a theme for developers and support: author, license, directory, use
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ShopTheme } from '../../api/types/shop-themes';
import { returnFocus } from '../../focus';

const props = defineProps<{ theme: ShopTheme | null }>();
const open = defineModel<boolean>('open', { required: true });
const { t } = useI18n();
returnFocus(open);

const rows = computed<Array<[string, string]>>(() => {
  const { theme } = props;
  if (theme === null) {
    return [];
  }
  const uses = theme.usedBy.map((use) => (use.kind === 'documents' ? t('themes.usedForDocuments', { shop: use.shopName }) : use.shopName));

  return ([
    [t('themes.info.author'), theme.author],
    [t('themes.info.license'), theme.license],
    [t('themes.info.key'), theme.key],
    [t('themes.info.directory'), theme.directory ?? t('themes.info.noDirectory')],
    [t('themes.info.plugin'), theme.plugin ?? ''],
    [t('themes.info.parent'), theme.parentName ?? ''],
    [t('themes.info.children'), theme.childNames.join(', ')],
    [t('themes.info.usedBy'), uses.join(', ') || t('themes.info.unused')],
  ] satisfies Array<[string, string]>).filter(([, value]) => value !== '');
});
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable aria-labelledby="theme-info-title">
    <v-card v-if="theme">
      <v-card-title id="theme-info-title" tag="h2" class="text-wrap">{{ theme.name }}</v-card-title>
      <v-card-text>
        <p v-if="theme.description" class="mb-4">{{ theme.description }}</p>
        <dl class="details">
          <template v-for="[label, value] in rows" :key="label">
            <dt>{{ label }}</dt>
            <dd>{{ value }}</dd>
          </template>
        </dl>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('themes.close') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.details {
  display: grid;
  grid-template-columns: minmax(100px, auto) 1fr;
  gap: 8px 16px;
}
.details dt {
  font-weight: 500;
}
.details dd {
  margin: 0;
  overflow-wrap: anywhere;
}
</style>
