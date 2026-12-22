<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One check: what it found, what that means for the shop and what to do.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CheckEntry } from '../../api/types/system-check';
import { formatDateTime, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { pageOf, statusOf } from './checks';
import StatusChip from './StatusChip.vue';
import { useCheckTexts } from './texts';

const props = defineProps<{ entry: CheckEntry; busy: boolean; disabled: boolean }>();
const emit = defineEmits<{ check: []; open: [] }>();
const { t } = useI18n();
const session = useSessionStore();
const { title, meaning, advice, finding } = useCheckTexts();

const status = computed(() => statusOf(props.entry));
const quiet = computed(() => status.value === 'ok' || status.value === 'unchecked');
const link = computed(() => {
  const page = pageOf(props.entry.key);

  return page && !quiet.value && session.can(...page.right) ? page.to : null;
});
const hasFindings = computed(() => !props.entry.restricted && props.entry.count > 0 && (props.entry.listed || (props.entry.acknowledgeable && session.can('systeminfo', 'update'))));
const isOpen = computed(() => hasFindings.value || props.entry.acknowledged > 0);
const restrictedText = computed(() => {
  if (status.value === 'ok') {
    return 'systemChecks.restrictedFine';
  }
  if (status.value === 'unchecked' || status.value === 'unknown') {
    return 'systemChecks.restrictedUnknown';
  }

  return props.entry.key === 'security' ? 'systemChecks.restrictedSecurity' : 'systemChecks.restricted';
});
const checkLabel = computed(() => t(props.entry.checkedAt === null ? 'systemChecks.check1' : 'systemChecks.checkAgain'));
const openLabel = computed(() => {
  if (!hasFindings.value) {
    return t('systemChecks.showIntended', { count: formatNumber(props.entry.acknowledged, 0) });
  }

  return props.entry.listed ? t('systemChecks.showFindings', { count: formatNumber(props.entry.count, 0) }) : t('systemChecks.markIntended');
});
</script>

<template>
  <v-card variant="outlined" class="mb-3">
    <v-card-title tag="h3" class="text-wrap d-flex flex-wrap align-center ga-2">
      <span class="name">{{ title(entry.key) }}</span>
      <StatusChip :status="status" />
    </v-card-title>
    <v-card-text>
      <p v-if="entry.restricted" class="mb-2">{{ t(restrictedText) }}</p>
      <template v-else>
        <ul v-if="entry.details.length > 0" class="details mb-2">
          <li v-for="detail in entry.details" :key="`${detail.severity} ${detail.code}`">{{ finding(entry.key, detail) }}</li>
        </ul>
        <p class="mb-2">{{ meaning(entry.key) }}</p>
        <p v-if="!quiet && status !== 'unknown'" class="mb-2"><strong>{{ t('systemChecks.advice') }}</strong> {{ advice(entry.key) }}</p>
        <p v-if="entry.onDemand" class="text-body-2 text-medium-emphasis mb-2">{{ t(entry.nightly ? 'systemChecks.slow' : 'systemChecks.slowOnRequest') }}</p>
      </template>
      <div class="d-flex flex-wrap align-center ga-2">
        <v-btn v-if="link" size="small" variant="tonal" color="primary" :to="link">{{ t('systemChecks.repair') }}</v-btn>
        <v-btn v-if="isOpen" size="small" variant="tonal" @click="emit('open')">
          {{ openLabel }}
        </v-btn>
        <v-btn v-if="!entry.restricted && !entry.live" size="small" variant="text" :loading="busy" :disabled="disabled" :aria-label="`${checkLabel}: ${title(entry.key)}`" @click="emit('check')">
          {{ checkLabel }}
        </v-btn>
        <span v-if="entry.checkedAt && !entry.live" class="text-body-2 text-medium-emphasis">{{ t('systemChecks.checkedAt', { time: formatDateTime(entry.checkedAt) }) }}</span>
        <span v-if="entry.acknowledged > 0 && hasFindings" class="text-body-2 text-medium-emphasis">{{ t('systemChecks.intended', { count: formatNumber(entry.acknowledged, 0) }) }}</span>
      </div>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.name,
.details {
  overflow-wrap: anywhere;
}
.details {
  padding-inline-start: 1.25rem;
}
</style>
