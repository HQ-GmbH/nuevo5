// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Articles, listing, order by hand and duplicating of categories. The pages belong to the module "categories", this one
// adds tabs (categoryTabs.ts) and the duplicating (DuplicateCategory.vue).

export default {
  routes: [],
  messages: [() => import('./i18n'), () => import('../../i18n/shared')],
} satisfies AdminModule;
