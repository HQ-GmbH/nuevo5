// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts of what plugins add to the pages of the records, and of their actions (actions.ts). Modules whose pages use them
// list this file and i18n.ts in "messages" of their module.ts.
import type { ModuleMessages } from '../modules';

export default {
  de: {
    extensions: {
      record: {
        tabs: 'Bereiche des Datensatzes',
        overview: 'Übersicht',
        unsaved: 'nicht gespeichert',
        actions: 'Weitere Aktionen',
      },
      action: {
        running: '„{action}“ wird ausgeführt',
        failed: 'Die Aktion „{action}“ von „{plugin}“ ist fehlgeschlagen.',
        someFailed: 'Die Aktion ist abgeschlossen, hat aber nicht überall geklappt.',
        tooMany: 'Du hast {count} Einträge gewählt. Diese Aktion geht mit höchstens {max} auf einmal.',
        entry: 'Eintrag {id}',
        more: 'und {count} weitere',
        dismiss: 'Meldung schließen',
      },
    },
  },
  en: {
    extensions: {
      record: {
        tabs: 'Areas of the record',
        overview: 'Overview',
        unsaved: 'not saved',
        actions: 'More actions',
      },
      action: {
        running: 'Running “{action}”',
        failed: 'The action “{action}” of “{plugin}” failed.',
        someFailed: 'The action is done, but did not work everywhere.',
        tooMany: 'You have selected {count} entries. This action works with at most {max} at once.',
        entry: 'Entry {id}',
        more: 'and {count} more',
        dismiss: 'Close message',
      },
    },
  },
} satisfies ModuleMessages;
