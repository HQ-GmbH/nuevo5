<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// What a plugin has besides its form: its own pages, and the elements of config.xml the form cannot show. Whether a page
// does the same as such an element is only known if the plugin says so ("replacedSettings" in extension.json).
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { UnsupportedSetting } from '../../api/types/plugins';
import { pagesOf } from '../../extensions/registry';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import PluginPageLinks from './PluginPageLinks.vue';

const props = withDefaults(defineProps<{ plugin: string; unsupported?: UnsupportedSetting[] }>(), { unsupported: () => [] });
const { t } = useI18n();
const session = useSessionStore();

const pages = computed(() => pagesOf(props.plugin, session.canAny));
/** Without a page the role may open, an element stays one of the classic backend */
const settings = computed(() => props.unsupported.map((setting) => ({
  ...setting,
  // many plugins mark their buttons with ">>"
  label: setting.label.replace(/^[\s>»]+/, '') || setting.name,
  target: pages.value.find((page) => setting.page !== null && page.key === `${page.owner.prefix}.${setting.page}`) ?? null,
})));
const replaced = computed(() => settings.value.flatMap(({ name, label, target }) => (target === null ? [] : [{ name, label, target }])));
const others = computed(() => settings.value.filter((setting) => setting.target === null).map((setting) => setting.label).join(', '));
const classic = computed(() => {
  const entry = findMenuItemByController(session.menu, 'PluginManager');
  return entry ? { name: 'legacy', params: { id: String(entry.id) } } : null;
});
</script>

<template>
  <v-card v-if="pages.length > 0" tag="section" class="mb-4 more">
    <v-card-title tag="h2" class="text-wrap">{{ t('pluginConfig.more') }}</v-card-title>
    <v-card-text>
      <PluginPageLinks :plugin="plugin" />
      <template v-if="replaced.length > 0">
        <p class="mt-3">{{ t('pluginConfig.replaced') }}</p>
        <ul class="replaced">
          <li v-for="setting in replaced" :key="setting.name">
            <router-link :to="{ name: setting.target.route }">{{ setting.label }}</router-link> ({{ t(setting.target.title.key, setting.target.title.values) }})
          </li>
        </ul>
      </template>
      <p v-if="others !== ''" class="mt-3 text-body-2 text-medium-emphasis">
        {{ t('pluginConfig.maybeReplaced', { names: others }) }}
        <router-link v-if="classic" :to="classic">{{ t('pluginConfig.openClassic') }}</router-link>
      </p>
    </v-card-text>
  </v-card>
  <v-alert v-else-if="others !== ''" type="info" variant="tonal" class="mb-4">
    <p>{{ t('pluginConfig.unsupported') }} {{ others }}</p>
    <v-btn v-if="classic" variant="tonal" size="small" class="mt-2" :to="classic">{{ t('pluginConfig.openClassic') }}</v-btn>
  </v-alert>
</template>

<style scoped>
.more {
  max-width: 960px;
  overflow-wrap: anywhere;
}
.replaced {
  padding-inline-start: 20px;
}
</style>
