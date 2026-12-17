// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
export default {
  app: { title: 'nuevo5 – Administration', skipToContent: 'Skip to content' },
  login: {
    title: 'Sign in',
    username: 'User name',
    password: 'Password',
    submit: 'Sign in',
    failed: 'Sign-in failed. Check user name and password or try again later.',
    network: 'The server cannot be reached. Please try again later.',
  },
  shell: {
    menu: 'Main menu',
    toggleMenu: 'Show or hide menu',
    logout: 'Sign out',
    language: 'Language',
    classicBackend: 'Open classic backend',
    signedInAs: 'Signed in as {name}',
  },
  home: {
    title: 'Welcome',
    intro: 'The new backend is under construction. Modules without a new interface open from the menu in the classic backend, embedded in this page; you are already signed in there.',
    openClassic: 'Open classic backend',
  },
  menu: { loadFailed: 'The menu could not be loaded.' },
  legacy: { module: 'Module', badge: 'Classic backend', openInTab: 'Open in new tab' },
  about: { open: 'About nuevo5', title: 'About nuevo5', close: 'Close' },
  error: { generic: 'An error occurred.' },
};
