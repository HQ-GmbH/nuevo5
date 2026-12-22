// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AdminModule } from '../../modules';

// Users of the backend, roles with their rights, own profile

export default {
  routes: [
    { path: '/users', name: 'users', component: () => import('./UsersView.vue') },
    { path: '/users/new', name: 'user-new', component: () => import('./UserView.vue') },
    { path: '/users/:id(\\d+)', name: 'user', component: () => import('./UserView.vue'), props: true },
    { path: '/roles', name: 'roles', component: () => import('./RolesView.vue') },
    { path: '/roles/new', name: 'role-new', component: () => import('./RoleView.vue') },
    { path: '/roles/:id(\\d+)', name: 'role', component: () => import('./RoleView.vue'), props: true },
    { path: '/profile', name: 'profile', component: () => import('./ProfileView.vue') },
  ],
  classicPages: [
    { controller: 'UserManager', action: 'Index', route: 'users' },
  ],
  navPages: [
    { route: 'users', area: 'settings', group: 'system', overview: 'access', order: 20 },
    { route: 'roles', area: 'settings', group: 'access', order: 22, rights: [['usermanager', 'read']], listed: false },
  ],
  navTexts: {
    de: {
      nav: {
        pages: {
          users: { label: 'Benutzerverwaltung', hint: 'Zugänge und Rechte' },
          roles: { label: 'Rollen und Rechte', hint: 'Was eine Rolle sehen und ändern darf', was: 'Benutzerverwaltung' },
        },
      },
    },
    en: {
      nav: {
        pages: {
          users: { label: 'User administration', hint: 'Accounts and permissions' },
          roles: { label: 'Roles and rights', hint: 'What a role can see and change', was: 'User administration' },
        },
      },
    },
  },
  messages: [() => import('./i18n'), () => import('./i18nPrivileges'), () => import('../../i18n/shared')],
} satisfies AdminModule;
