<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Name and content of a new view of a list (ResourceList.vue).
import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { returnFocus } from '../focus';

export interface NewView {
  name: string;
  columns: boolean;
  term: boolean;
  favorite: boolean;
}

const props = defineProps<{
  /** Active filters in words */
  filters: string[];
  search: string;
  /** The list of favourites has room for another entry */
  canFavorite: boolean;
}>();
const open = defineModel<boolean>('open', { required: true });
returnFocus(open);
const emit = defineEmits<{ save: [view: NewView] }>();
const { t } = useI18n();
const id = useId();

const name = ref('');
const columns = ref(true);
// off by default: a term can be the name of a customer
const term = ref(false);
const favorite = ref(false);
const tried = ref(false);
const nameError = computed(() => (tried.value && name.value.trim() === '' ? t('views.nameRequired') : ''));

function submit(): void {
  tried.value = true;
  if (name.value.trim() !== '') {
    emit('save', { name: name.value.trim(), columns: columns.value, term: props.search !== '' && term.value, favorite: favorite.value });
    open.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="480" scrollable :aria-labelledby="`${id}-title`">
    <v-card>
      <v-form @submit.prevent="submit">
        <v-card-title :id="`${id}-title`" tag="h2">{{ t('views.save') }}</v-card-title>
        <v-card-text>
          <v-text-field v-model="name" :label="t('views.name')" maxlength="60" autofocus required :error-messages="nameError" />
          <p>{{ filters.length > 0 ? t('views.filters', { filters: filters.join(', ') }) : t('views.noFilters') }}</p>
          <v-checkbox v-model="columns" :label="t('views.columns')" density="compact" color="primary" hide-details />
          <v-checkbox v-if="search !== ''" v-model="term" :label="t('views.term', { term: search })" :messages="t('views.termHint')" density="compact" color="primary" />
          <v-checkbox v-if="canFavorite" v-model="favorite" :label="t('views.favorite')" density="compact" color="primary" hide-details />
          <p class="mt-3">{{ t('views.private') }}</p>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="outlined" @click="open = false">{{ t('views.cancel') }}</v-btn>
          <v-btn type="submit" color="primary" variant="flat">{{ t('views.submit') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
