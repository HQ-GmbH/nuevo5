// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { ref } from '../../../../plugin-sdk/admin/shims/vue.js';

globalThis.extensionRuns = [...globalThis.extensionRuns ?? [], 'main'];
let current;
const count = ref(1);
export const useSdk = () => {
  if (!current) throw new Error('The entry was executed a second time');
  return current;
};
export { count };
export default function register(sdk) {
  current = sdk;
  sdk.texts({ de: { title: 'Tabellen' }, en: { title: 'Tables' } });
  sdk.pages.add({ name: 'tables', path: '', title: 'title', component: () => import('./part-3c4d.js') });
}
