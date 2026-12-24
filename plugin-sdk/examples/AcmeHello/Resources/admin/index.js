// SPDX-License-Identifier: MIT-0
export default function register(sdk) {
  sdk.texts({
    de: { title: 'Hallo Welt', text: 'Diese Seite kommt aus einem Plugin.', count: 'Geklickt: {number}' },
    en: { title: 'Hello world', text: 'This page comes from a plugin.', count: 'Clicked: {number}' },
  });

  sdk.pages.add({
    name: 'hello',
    path: '',
    title: 'title',
    menu: { area: 'content', label: 'title' },
    component: () => sdk.load('pages/hello.js'),
  });
}
