// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Background processing of the runs (mass editing, import, export, batch processing of orders)
export default {
  de: {
    backgroundRuns: {
      running: 'Läuft im Hintergrund weiter, auch wenn du diese Seite schließt.',
      paused: 'Angehalten. Mit „Fortsetzen“ geht es im Hintergrund weiter.',
      staleTitle: 'Die Hintergrundverarbeitung arbeitet gerade nicht',
      staleNever: 'Bisher hat noch kein Cronjob und kein Worker gearbeitet.',
      staleSince: 'Zuletzt gearbeitet: {time} ({via}).',
      staleHelp: 'Damit Massenbearbeitungen, Importe, Exporte und Stapelläufe weiterlaufen, muss der Cronjob „Hintergrundverarbeitung“ jede Minute laufen (Server-Cron mit „bin/console sw:cron:run“) oder der Worker „bin/console nuevo5:runs:work“. Bitte wende dich an die Betreuung des Servers; Anleitung im Handbuch unter „Hintergrundverarbeitung“.',
      via: { cron: 'Cronjob', console: 'Worker' },
      stopped: 'Die Hintergrundverarbeitung hat diesen Lauf angehalten: {reason}',
      errors: {
        operations_invalid: 'Die Änderungen sind nicht mehr gültig (z. B. wurde ein Hersteller oder Freitextfeld gelöscht).',
        closed: 'Der Lauf ist bereits abgeschlossen.',
        restored: 'Der Lauf ist bereits zurückgesetzt.',
        not_checked: 'Der Testlauf ist noch nicht fertig.',
        user_locked: 'Der Benutzer, der den Lauf gestartet hat, ist gesperrt oder gelöscht. Wer Bestellungen bearbeiten darf, kann ihn mit „Fortsetzen“ übernehmen.',
        privilege_missing: 'Der Benutzer, der den Lauf gestartet hat, darf keine Bestellungen mehr bearbeiten. Wer das darf, kann ihn mit „Fortsetzen“ übernehmen.',
        order_batch_invalid: 'Ein gewählter Status oder die Dokumentart wurde inzwischen gelöscht. Bitte brich den Lauf ab und starte einen neuen.',
        mail_server: 'Mehrere E-Mails hintereinander ließen sich nicht senden. Bitte prüfe die E-Mail-Einstellungen des Shops und setze den Lauf danach fort.',
        stalled: 'Es ging nicht weiter. Mit „Fortsetzen“ erneut versuchen.',
        forbidden: 'Der Benutzer oder Zugangsschlüssel hat das nötige Recht nicht mehr.',
        list_unknown: 'Diese Liste gibt es nicht mehr.',
        error: 'Unerwarteter Fehler, Einzelheiten im Log des Shops. Mit „Fortsetzen“ erneut versuchen.',
      },
    },
  },
  en: {
    backgroundRuns: {
      running: 'Keeps running in the background, even if you close this page.',
      paused: 'Paused. "Continue" goes on in the background.',
      staleTitle: 'The background processing is not working at the moment',
      staleNever: 'No cron job and no worker has worked so far.',
      staleSince: 'Last worked: {time} ({via}).',
      staleHelp: 'For mass editing, imports, exports and batch runs to go on, the cron job "Background processing" must run every minute (server cron with "bin/console sw:cron:run") or the worker "bin/console nuevo5:runs:work". Please contact whoever runs the server; see "Background processing" in the manual.',
      via: { cron: 'cron job', console: 'worker' },
      stopped: 'The background processing stopped this run: {reason}',
      errors: {
        operations_invalid: 'The changes are no longer valid (e.g. a manufacturer or free text field was deleted).',
        closed: 'The run is finished already.',
        restored: 'The run is restored already.',
        not_checked: 'The test run is not finished yet.',
        user_locked: 'The user who started the run is locked or deleted. Anyone who may edit orders can take it over with "Continue".',
        privilege_missing: 'The user who started the run may no longer edit orders. Anyone who may can take it over with "Continue".',
        order_batch_invalid: 'A chosen status or the document type was deleted in the meantime. Please cancel the run and start a new one.',
        mail_server: 'Several e-mails in a row could not be sent. Please check the e-mail settings of the shop and continue the run afterwards.',
        stalled: 'It did not go on. Try again with "Continue".',
        forbidden: 'The user or access token no longer has the necessary privilege.',
        list_unknown: 'This list no longer exists.',
        error: 'Unexpected error, details in the log of the shop. Try again with "Continue".',
      },
    },
  },
};
