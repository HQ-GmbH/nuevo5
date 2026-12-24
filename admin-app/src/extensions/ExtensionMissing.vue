<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Address of a page of a plugin that is not there: the plugin is off, the role may not use it, or it was not loaded in this window. The
// server does not say which plugins it withholds from a role.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import ErrorPage from '../components/ErrorPage.vue';
import { useSessionStore } from '../stores/session';
import { extensions } from './state';

const props = defineProps<{ /** Address below the path of the backend */ path: string }>();
const { t } = useI18n();
const session = useSessionStore();

const prefix = computed(() => props.path.split('/')[2] ?? '');
const notLoaded = computed(() => ['off', 'crashed', 'failed'].includes(extensions.mode)
  || extensions.failed.some((item) => extensions.entries.some((entry) => entry.plugin === item.plugin && entry.prefix === prefix.value)));
const mayManage = computed(() => session.can('pluginmanager', 'read'));
</script>

<template>
  <ErrorPage
    :status="404"
    :title="t(notLoaded ? 'extensions.notLoadedTitle' : 'extensions.missingTitle')"
    :text="notLoaded ? t('extensions.notLoadedText') : `${t('extensions.missingText')}${mayManage ? '' : ` ${t('extensions.missingAsk')}`}`"
  >
    <v-btn v-if="mayManage" variant="outlined" :to="{ name: 'plugins' }">{{ t('extensions.openPlugins') }}</v-btn>
  </ErrorPage>
</template>
