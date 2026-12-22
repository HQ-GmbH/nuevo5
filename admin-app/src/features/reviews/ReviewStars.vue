<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Stars of a review; screen readers read "4 of 5 stars".
import { mdiStar, mdiStarHalfFull, mdiStarOutline } from '@mdi/js';
import { useI18n } from 'vue-i18n';
import { formatNumber } from '../../format';
import { stars } from './reviews';

defineProps<{ points: number }>();
const { t, locale } = useI18n();
const ICONS = { full: mdiStar, half: mdiStarHalfFull, empty: mdiStarOutline };
</script>

<template>
  <span role="img" class="text-no-wrap" :aria-label="t('reviews.stars', { points: formatNumber(points, points % 1 === 0 ? 0 : 1, locale) })">
    <v-icon v-for="(star, index) in stars(points)" :key="index" :icon="ICONS[star]" size="18" color="warning" aria-hidden="true" />
  </span>
</template>
