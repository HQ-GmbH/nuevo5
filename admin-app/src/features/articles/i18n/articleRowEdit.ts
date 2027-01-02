// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts of the row editing and the free text field columns of the article list ("rowEdit", C3c13).

const de = {
  rowEdit: {
    edit: 'Zeile bearbeiten',
    editRow: 'Zeile {number} bearbeiten',
    save: 'Zeile speichern',
    cancel: 'Änderungen verwerfen',
    hint: 'Zeile {number} wird bearbeitet. Enter speichert, Escape verwirft. Der Name ist der Name des Artikels, er gilt für alle Varianten.',
    saved: 'Gespeichert: {number}.',
    unchanged: 'Keine Änderung: {number}.',
    cancelled: 'Bearbeitung von {number} verworfen.',
    warnings: 'Hinweis: Staffelpreise sind nicht niedriger als die vorige Staffel.',
    invalid: 'Bitte prüfe die markierten Felder.',
    forbidden: 'Zum Bearbeiten fehlt das Recht (Artikelübersicht: Einzelnen Artikel bearbeiten, Artikel: Speichern).',
    failed: 'Die Zeile konnte nicht gespeichert werden.',
    conflict: 'Der Artikel wurde inzwischen gespeichert, z. B. in einer anderen Zeile oder auf der Artikelseite. Lade die Liste neu, um die aktuellen Werte zu sehen, oder speichere trotzdem.',
    reload: 'Liste neu laden',
    overwrite: 'Trotzdem speichern',
    notFound: 'Die Variante gibt es nicht mehr.',
    none: 'Keine Auswahl',
    attributeColumns: 'Freitextfelder',
    noAttributeColumns: 'Keine Freitextfelder im Backend sichtbar.',
    error: {
      required: 'Pflichtfeld.',
      type: 'Ungültiger Wert.',
      length: 'Zu lang.',
      characters: 'Emojis und ähnliche Sonderzeichen lassen sich hier nicht speichern.',
      min: 'Zu klein.',
      max: 'Zu groß.',
      option: 'Ungültige Auswahl.',
      taken: 'Diese Artikelnummer ist schon vergeben.',
      format: 'Artikelnummer mit unzulässigen Zeichen.',
      unknown: 'Nicht änderbar.',
      invalid: 'Ungültiger Wert.',
    },
  },
};

const en: typeof de = {
  rowEdit: {
    edit: 'Edit row',
    editRow: 'Edit row {number}',
    save: 'Save row',
    cancel: 'Discard changes',
    hint: 'Editing row {number}. Enter saves, Escape discards. The name is the name of the article and applies to all variants.',
    saved: 'Saved: {number}.',
    unchanged: 'No change: {number}.',
    cancelled: 'Editing of {number} discarded.',
    warnings: 'Note: graduated prices are not lower than the step before.',
    invalid: 'Please check the marked fields.',
    forbidden: 'Editing needs the privileges article overview: edit single article and article: save.',
    failed: 'The row could not be saved.',
    conflict: 'The article was saved in the meantime, e.g. in another row or on the article page. Reload the list to see the current values, or save anyway.',
    reload: 'Reload list',
    overwrite: 'Save anyway',
    notFound: 'The variant no longer exists.',
    none: 'No choice',
    attributeColumns: 'Free text fields',
    noAttributeColumns: 'No free text fields are shown in the backend.',
    error: {
      required: 'Required.',
      type: 'Invalid value.',
      length: 'Too long.',
      characters: 'Emojis and similar characters cannot be stored here.',
      min: 'Too small.',
      max: 'Too large.',
      option: 'Invalid choice.',
      taken: 'This article number is already in use.',
      format: 'The article number contains characters that are not allowed.',
      unknown: 'Cannot be changed.',
      invalid: 'Invalid value.',
    },
  },
};

export default { de, en };
