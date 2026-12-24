// SPDX-License-Identifier: MIT-0
// Place for the component in a template of the plugin: <div data-acme-example-box data-order-number="SW10001"></div>
import { createApp } from 'vue';
import ExampleBox from './ExampleBox.vue';

const apps = new Map();

const mount = (root) => {
  root.querySelectorAll('[data-acme-example-box]').forEach((host) => {
    if (!apps.has(host)) {
      const app = createApp(ExampleBox, { orderNumber: host.dataset.orderNumber ?? '' });
      app.mount(host);
      apps.set(host, app);
    }
  });
};

// Without this, timers and listeners of components that are gone would go on
const unmount = (root) => {
  apps.forEach((app, host) => {
    if (root.contains(host)) {
      app.unmount();
      apps.delete(host);
    }
  });
};

document.addEventListener('nuevo5:before-replace', (event) => unmount(event.detail.element));
document.addEventListener('nuevo5:after-replace', (event) => mount(event.detail.element));
document.addEventListener('nuevo5:listing-changed', (event) => mount(event.detail.element));

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', () => mount(document));
} else {
  mount(document);
}
