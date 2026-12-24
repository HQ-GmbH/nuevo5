// SPDX-License-Identifier: MIT-0
import type { AdminSdk } from '@nuevo5/admin-sdk';
import { provideSdk } from './sdk';
import './style.css';

export default function register(sdk: AdminSdk): void {
  provideSdk(sdk);
  sdk.texts({
    de: { title: 'Beispiel', hello: 'Antwort des Servers: {text}' },
    en: { title: 'Example', hello: 'Answer of the server: {text}' },
  });

  sdk.pages.add({
    name: 'example',
    path: '',
    title: 'title',
    rights: [['acme_example', 'read']],
    menu: { area: 'content', label: 'title' },
    component: () => import('./ExamplePage.vue'),
  });
}
