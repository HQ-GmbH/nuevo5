<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Tabs of plugins on the page of a record. The slot is the content of the page itself; it stays in place, so nothing typed
// is lost, and without a tab of a plugin it is all there is. The open tab is in the address ("?tab=<prefix>.<name>").
import { computed, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { useSessionStore } from '../stores/session';
import ExtensionPart from './ExtensionPart.vue';
import { type RecordOfPage, useDirtyExtensions } from './recordParts';
import { tabsFor } from './registry';

const props = defineProps<RecordOfPage>();
const emit = defineEmits<{ refresh: [] }>();
const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const id = useId();

/** Keys of plugins always have a dot */
const OVERVIEW = 'overview';
const tabs = computed(() => (props.recordId === null ? [] : tabsFor(props.kind, props.recordId, session.canAny)));
const current = computed(() => tabs.value.find((tab) => tab.key === route.query.tab) ?? null);
const { isDirty, setDirty } = useDirtyExtensions(() => props.recordId);

function select(key: unknown): void {
  const { tab: _tab, ...query } = route.query;
  void router.replace({ query: key === OVERVIEW ? query : { ...query, tab: String(key) }, hash: route.hash });
}

/** For errors at fields of the page */
function showOverview(): void {
  if (current.value !== null) {
    select(OVERVIEW);
  }
}
defineExpose({ showOverview });
</script>

<template>
  <v-tabs v-if="tabs.length > 0" :model-value="current?.key ?? OVERVIEW" class="mb-4" show-arrows :aria-label="t('extensions.record.tabs')" @update:model-value="select">
    <v-tab :id="`${id}-${OVERVIEW}`" :value="OVERVIEW" :aria-controls="`${id}-${OVERVIEW}-panel`">{{ t('extensions.record.overview') }}</v-tab>
    <v-tab v-for="tab in tabs" :id="`${id}-${tab.key}`" :key="tab.key" :value="tab.key" :aria-controls="`${id}-${tab.key}-panel`">
      {{ t(tab.title.key, tab.title.values) }}<template v-if="isDirty(tab.key)">&nbsp;({{ t('extensions.record.unsaved') }})</template>
    </v-tab>
  </v-tabs>
  <div v-show="current === null" :id="`${id}-${OVERVIEW}-panel`" :role="tabs.length > 0 ? 'tabpanel' : undefined" :aria-labelledby="tabs.length > 0 ? `${id}-${OVERVIEW}` : undefined">
    <slot />
  </div>
  <!-- Tabs stay in memory, so that changing the tab does not lose what is typed -->
  <KeepAlive v-if="recordId !== null" :key="recordId">
    <ExtensionPart
      v-if="current"
      :key="current.key"
      :part="current"
      :record-id="recordId"
      :changed="changed"
      :readonly="readonly"
      :tab-id="`${id}-${current.key}`"
      @dirty="setDirty"
      @refresh="emit('refresh')"
    />
  </KeepAlive>
</template>
