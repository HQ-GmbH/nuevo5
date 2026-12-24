// SPDX-License-Identifier: MIT-0
// Everything this plugin adds to the backend. Components load when they are first shown.
import type { ActionResult, AdminSdk, Right } from '@nuevo5/admin-sdk';
import { provideSdk } from './sdk';
import './style.css';
import { assignmentCleared } from './tabState';
import { de, en } from './texts';

const READ: Right[] = [['acme_size_advisor', 'read']];
const UPDATE: Right[] = [['acme_size_advisor', 'update']];

export default function register(sdk: AdminSdk): void {
  provideSdk(sdk);
  sdk.texts({ de, en });

  sdk.pages.add({ name: 'tables', path: '', title: 'title', rights: READ, menu: { area: 'articles', order: 200, label: 'title', hint: 'hint' }, component: () => import('./TablesPage.vue') });
  sdk.pages.add({ name: 'table-new', path: 'tables/new', title: 'add', rights: UPDATE, component: () => import('./TablePage.vue') });
  sdk.pages.add({ name: 'table', path: 'tables/:id(\\d+)', title: 'editTitle', rights: UPDATE, component: () => import('./TablePage.vue') });
  sdk.pages.add({ name: 'assign', path: 'assign', title: 'assign', rights: UPDATE, component: () => import('./AssignPage.vue') });

  sdk.tabs.add('article', { name: 'sizes', title: 'table', rights: READ, component: () => import('./ArticleTab.vue') });
  sdk.cards.add('order', { name: 'advice', title: 'adviceTitle', position: 'side', rights: READ, component: () => import('./OrderCard.vue') });

  const clear = async ({ id }: { id: number }): Promise<ActionResult> => {
    await sdk.api.post(`${sdk.apiBase}/assign`, { ids: [id], tableId: null });
    assignmentCleared.value += 1;
    return { message: 'cleared', reload: true };
  };
  const confirm = { title: 'clearTitle', confirmLabel: 'clear', danger: true };
  sdk.actions.add({ place: 'record', on: 'article', name: 'clear', label: 'clear', rights: UPDATE, confirm, run: clear });
  sdk.actions.add({ place: 'row', on: 'articles', name: 'clear', label: 'clear', rights: UPDATE, confirm, run: clear });
  sdk.actions.add({ place: 'selection', on: 'articles', name: 'assign', label: 'assign', rights: UPDATE, max: 200, run: ({ ids }) => sdk.router.push(sdk.pageLink('assign', {}, { ids: ids.join(',') })) });
  sdk.actions.add({ place: 'toolbar', on: 'articles', name: 'tables', label: 'title', rights: READ, run: () => sdk.router.push(sdk.pageLink('tables')) });

  // The column, the tile and the element come from the server; without these lines they appear in the standard way
  sdk.columns.cell('articles', 'table', () => import('./TableCell.vue'));
  sdk.tiles.component('acme-size-advisor-gaps', () => import('./GapsTile.vue'));
  sdk.emotion.addElement({
    xType: 'acme-size-table',
    icon: 'M3 5h18v2H3zM3 11h18v2H3zM3 17h18v2H3z',
    form: () => import('./SizeTableForm.vue'),
    summary: (values) => ({ text: String(values.headline ?? '') }),
    validate: (values): Record<string, string> => (values.table_id ? {} : { table_id: 'required' }),
  });
}
