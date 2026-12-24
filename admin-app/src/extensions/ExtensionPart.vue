<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Content of a tab or card of a plugin. Gets the properties RecordProps of plugin-sdk/admin/index.d.ts and listens to the
// events named there. Every event names its part: it may end saving when another tab is shown already.
import ExtensionBoundary from './ExtensionBoundary.vue';
import type { ExtensionTab } from './types';

const props = defineProps<{
  part: Pick<ExtensionTab, 'key' | 'owner' | 'component'>;
  recordId: number;
  changed: string | null;
  readonly: boolean;
  /** ID of the tab this is the panel of */
  tabId?: string;
}>();
const emit = defineEmits<{
  dirty: [key: string, value: boolean];
  /** The plugin has saved something the page may show */
  refresh: [];
}>();

/** The component is gone or created anew, and its input with it */
function staged(stage: string): void {
  if (stage !== 'component') {
    emit('dirty', props.part.key, false);
  }
}
</script>

<template>
  <div :id="tabId && `${tabId}-panel`" :role="tabId && 'tabpanel'" :aria-labelledby="tabId">
    <ExtensionBoundary
      :component="part.component"
      :plugin="part.owner.label"
      :record-id="recordId"
      :changed="changed"
      :readonly="readonly"
      @stage="staged"
      @dirty="(value: unknown) => emit('dirty', part.key, value === true)"
      @saved="emit('refresh')"
      @reload="emit('refresh')"
    />
  </div>
</template>
