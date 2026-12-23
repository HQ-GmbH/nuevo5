// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { h } from '../../../../plugin-sdk/admin/shims/vue.js';
import { count, useSdk } from './main-1a2b.js';

globalThis.extensionRuns.push('part');
export default { render: () => h('p', `${useSdk().t('title')} ${count.value}`) };
