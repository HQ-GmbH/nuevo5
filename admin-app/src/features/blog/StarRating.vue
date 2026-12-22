<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Rating of a visitor as stars; screen readers get the number.
import { mdiStar, mdiStarHalfFull, mdiStarOutline } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { formatNumber } from '../../format';
import { stars } from './blog';

const props = defineProps<{
  /** 0 to 10, two for each star */
  points: number;
}>();
const { t } = useI18n();
const ICONS = { full: mdiStar, half: mdiStarHalfFull, empty: mdiStarOutline };
const text = computed(() => t('blog.comments.stars', { stars: formatNumber(props.points / 2) }));
</script>

<template>
  <span class="d-inline-flex" :title="text">
    <v-icon v-for="(star, index) in stars(points)" :key="index" :icon="ICONS[star]" size="16" aria-hidden="true" />
    <span class="d-sr-only">{{ text }}</span>
  </span>
</template>
