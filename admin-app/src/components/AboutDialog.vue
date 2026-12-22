<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Appropriate legal notices (AGPLv3 section 5 d) and the source code offer (section 13), worded as in the
// "About" window of the Ext JS backend (themes/Backend/ExtJs/backend/index/controller/main.js).
import { inject, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { thirdPartyLicensesUrl, type AdminConfig } from '../config';
import { returnFocus } from '../focus';

const open = defineModel<boolean>('open', { required: true });
returnFocus(open);
const { t } = useI18n();
const config = inject<AdminConfig>('config')!;
const id = useId();
</script>

<template>
  <v-dialog v-model="open" max-width="720" scrollable :aria-labelledby="`${id}-title`">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2">{{ t('about.title') }}</v-card-title>
      <v-card-text class="legal-notice" lang="en">
        <p><strong>nuevo5</strong> – Modified version of Shopware 5.</p>
        <p>
          <strong>License:</strong> GNU Affero General Public License, version 3 (AGPL-3.0-only), with an additional
          permission for plugins under section 7. See the file license.txt or
          <a href="https://www.gnu.org/licenses/agpl-3.0.html" target="_blank" rel="noopener">gnu.org/licenses/agpl-3.0</a>.
        </p>
        <p>
          <strong>No warranty:</strong> This program is distributed WITHOUT ANY WARRANTY, to the extent permitted by
          applicable law; see sections 15 and 16 of the license. No support is included.
        </p>
        <p>
          <strong>Copyright:</strong> Shopware 5: &copy; shopware AG and contributors. Modifications: &copy; HQ GmbH and
          contributors, documented in CHANGELOG.md.
        </p>
        <p>
          <strong>Source code:</strong>{{ ' ' }}
          <a href="https://github.com/HQ-GmbH/nuevo5" target="_blank" rel="noopener">github.com/HQ-GmbH/nuevo5</a>
          (AGPLv3 section 13). If you modify this program, offer the source code of your version to its users.
        </p>
        <p>
          <strong>Trademark:</strong> &quot;Shopware&quot; is a registered trademark of shopware AG. This project is an
          independent open-source development based on Shopware 5 and not an official product of shopware AG.
        </p>
        <p>
          <strong>Third-party components:</strong> THIRD-PARTY-NOTICES.md; licences of the components of this backend:
          <a :href="thirdPartyLicensesUrl(config)" target="_blank" rel="noopener">THIRD-PARTY-LICENSES.txt</a>.
        </p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="outlined" @click="open = false">{{ t('about.close') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.legal-notice p {
  margin-bottom: 0.75em;
}
</style>
