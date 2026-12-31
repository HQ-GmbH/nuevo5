<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Icon of the menu entry: the classes of the classic backend as symbols, or any other CSS class, e.g. of a plugin.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { MENU_ICONS, menuIcon, OTHER_ICON, useIconChoice } from './menuIcons';

/** Longest class the server takes (TypeInput) */
const MAX_LENGTH = 255;

const props = defineProps<{ readonly?: boolean; errorMessages?: string[] }>();
const value = defineModel<string>({ required: true });
const { t } = useI18n();

const { isOther, choice, type } = useIconChoice(value);

const items = computed(() => [
  ...Object.entries(MENU_ICONS).map(([name, icon]) => ({ value: name, title: t(`contentTypes.icon.${name}`), props: { prependIcon: icon } })),
  { value: OTHER_ICON, title: t('contentTypes.menu.iconOther'), props: { prependIcon: menuIcon('') } },
]);
</script>

<template>
  <v-autocomplete
    v-model="choice" :items="items" auto-select-first :label="t('contentTypes.menu.icon')" :hint="t('contentTypes.menu.iconHint')" persistent-hint
    :readonly="props.readonly" :error-messages="isOther ? undefined : props.errorMessages" :prepend-inner-icon="menuIcon(value)"
  />
  <v-text-field
    v-if="isOther" :model-value="value" :label="t('contentTypes.menu.iconClass')" :hint="t('contentTypes.menu.iconClassHint')" persistent-hint :maxlength="MAX_LENGTH"
    :readonly="props.readonly" :error-messages="props.errorMessages" autocapitalize="off" autocomplete="off" spellcheck="false" class="mt-2" @update:model-value="type"
  />
</template>
