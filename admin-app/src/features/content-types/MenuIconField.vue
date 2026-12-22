<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Icon of the menu entry: the classes of the classic backend as symbols. A class of a plugin stays until another is chosen.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { isKnownIcon, MENU_ICONS, menuIcon } from './menuIcons';

const props = defineProps<{ readonly?: boolean; errorMessages?: string[] }>();
const value = defineModel<string>({ required: true });
const { t } = useI18n();

const items = computed(() => [
  ...(isKnownIcon(value.value) ? [] : [{ value: value.value, title: t('contentTypes.menu.iconOther', { name: value.value }), props: { prependIcon: menuIcon(value.value) } }]),
  ...Object.entries(MENU_ICONS).map(([name, icon]) => ({ value: name, title: t(`contentTypes.icon.${name}`), props: { prependIcon: icon } })),
]);
</script>

<template>
  <v-autocomplete
    v-model="value" :items="items" auto-select-first :label="t('contentTypes.menu.icon')" :hint="isKnownIcon(value) ? t('contentTypes.menu.iconHint') : t('contentTypes.menu.iconOtherHint')" persistent-hint
    :readonly="props.readonly" :error-messages="props.errorMessages" :prepend-inner-icon="menuIcon(value)"
  />
</template>
