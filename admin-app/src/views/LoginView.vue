<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../api/client';
import BrandSignet from '../components/BrandSignet.vue';
import LegalNotice from '../components/LegalNotice.vue';
import { useSessionStore } from '../stores/session';

const { t } = useI18n();
const session = useSessionStore();
const router = useRouter();
const route = useRoute();

const username = ref('');
const password = ref('');
const busy = ref(false);
const error = ref('');

async function submit(): Promise<void> {
  if (busy.value || username.value === '' || password.value === '') {
    return;
  }
  busy.value = true;
  error.value = '';
  try {
    await session.login(username.value, password.value);
    password.value = '';
    const redirect = typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/') && !route.query.redirect.startsWith('//')
      ? route.query.redirect
      : '/';
    await router.replace(redirect);
  } catch (e) {
    error.value = e instanceof ApiError && e.status === 0 ? t('login.network') : t('login.failed');
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <v-main id="main" class="login">
    <v-container class="d-flex flex-column justify-center align-center fill-height">
      <div class="login-brand d-flex align-center mb-6">
        <BrandSignet :size="56" />
        <div class="ml-3">
          <div class="login-wordmark">nuevo<span class="login-five">5</span></div>
          <div class="text-body-2 text-medium-emphasis">{{ t('login.subtitle') }}</div>
        </div>
      </div>
      <v-card width="400" max-width="100%" elevation="2" class="login-card">
        <v-card-title tag="h1">{{ t('login.title') }}</v-card-title>
        <v-form @submit.prevent="submit">
          <v-card-text>
            <v-alert v-if="error" type="error" variant="tonal" class="mb-4" role="alert">{{ error }}</v-alert>
            <v-text-field
              v-model="username"
              :label="t('login.username')"
              autocomplete="username"
              autofocus
              required
              maxlength="255"
            />
            <v-text-field
              v-model="password"
              :label="t('login.password')"
              type="password"
              autocomplete="current-password"
              required
              maxlength="4096"
            />
          </v-card-text>
          <v-card-actions>
            <v-spacer />
            <v-btn type="submit" color="primary" variant="flat" :loading="busy">{{ t('login.submit') }}</v-btn>
          </v-card-actions>
        </v-form>
        <v-card-text class="pt-0 text-center">
          <LegalNotice variant="plain" />
        </v-card-text>
      </v-card>
    </v-container>
  </v-main>
</template>

<style scoped>
.login {
  background: rgb(var(--v-theme-surface-light));
}

.login-card {
  border-top: 4px solid rgb(var(--v-theme-primary));
}

.login-wordmark {
  font-size: 2rem;
  font-weight: 700;
  letter-spacing: -0.02em;
  line-height: 1.1;
  color: rgb(var(--v-theme-primary));
  font-family: var(--v-font-heading);
}
.login-five {
  color: #c4400e;
}
.v-theme--dark .login-five {
  color: #ff8a5b;
}
</style>
