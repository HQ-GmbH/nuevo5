// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts of ExtensionBoundary.vue; modules that use it list this file in "messages" of their module.ts.
import type { ModuleMessages } from '../modules';

export default {
  de: {
    extensions: {
      loading: 'Bereich wird geladen',
      failed: 'Dieser Bereich lässt sich gerade nicht anzeigen.',
      failedPlugin: '„{plugin}“ konnte diesen Bereich nicht anzeigen.',
      actionFailed: 'Das hat nicht geklappt: In diesem Bereich ist ein Fehler aufgetreten.',
      retry: 'Erneut versuchen',
      reload: 'Bereich neu laden',
    },
  },
  en: {
    extensions: {
      loading: 'Loading this area',
      failed: 'This area cannot be shown at the moment.',
      failedPlugin: '“{plugin}” could not show this area.',
      actionFailed: 'That did not work: an error occurred in this area.',
      retry: 'Try again',
      reload: 'Reload this area',
    },
  },
} satisfies ModuleMessages;
