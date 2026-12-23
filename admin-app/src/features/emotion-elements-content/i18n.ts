// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception

export default {
  de: {
    elementForm: {
      group: { playback: 'Wiedergabe', overlay: 'Text über dem Video', zoom: 'Zoom und Ausgangspunkt' },
      format: {
        url: 'Die Adresse beginnt mit https://, http:// oder einem Schrägstrich.',
        youtubeId: 'Das ist keine Video-ID. Kopiere sie aus der Adresse des Videos oder füge die ganze Adresse ein.',
        color: 'Bitte eine Farbe angeben, zum Beispiel rgba(0, 0, 0, .2), #336699 oder black.',
      },
      hint: {
        consent: 'Der Browser der Besucher lädt schon beim Öffnen der Seite Daten von YouTube. Prüfe, ob eine Zustimmung nötig ist.',
        loop: 'Eine Schleife beginnt immer am Anfang des Videos. Start und Ende gelten dann nicht zuverlässig.',
        end: 'Das Ende liegt nicht nach dem Start.',
        sound: 'Mit Ton starten die meisten Browser ein Video nicht automatisch. Schalte es stumm, wenn es von selbst starten soll.',
        controls: 'Bei Füllen und Strecken kann die Steuerung abgeschnitten oder verzerrt sein. Ohne sie bleibt ein Knopf zum Starten und Anhalten.',
      },
      iframe: 'Die fremde Seite kann Daten der Besucher erhalten. Prüfe, ob eine Zustimmung nötig ist. Manche Seiten lassen sich nicht einbinden, dann bleibt die Fläche im Shop leer.',
      code: { title: 'Dieser Code läuft im Shop bei allen Besuchern.', text: 'Nur Code einfügen, den du kennst. Hier wird er nicht ausgeführt.' },
      color: 'So wirkt die Farbe über Hell und Dunkel.',
    },
    elementTranslation: {
      shops: 'Übersetzt für: {shops}',
      none: 'Noch nicht übersetzt.',
      saveFirst: 'Übersetzen kannst du dieses Element, sobald die Einkaufswelt gespeichert ist.',
      note: 'Übersetzungen werden sofort gespeichert, unabhängig von der Einkaufswelt. „Rückgängig“ in der Gestaltung nimmt sie nicht zurück. Als Original siehst du den zuletzt gespeicherten Text.',
      left: 'Diese Felder lassen sich hier nicht übersetzen: {fields}. Vorhandene Übersetzungen bleiben erhalten.',
    },
  },
  en: {
    elementForm: {
      group: { playback: 'Playback', overlay: 'Text over the video', zoom: 'Zoom and origin' },
      format: {
        url: 'The address starts with https://, http:// or a slash.',
        youtubeId: 'This is no video ID. Copy it from the address of the video or paste the whole address.',
        color: 'Enter a colour, for example rgba(0, 0, 0, .2), #336699 or black.',
      },
      hint: {
        consent: 'The browser of the visitors loads data from YouTube as soon as the page opens. Check whether consent is needed.',
        loop: 'A loop always starts at the beginning of the video. Start and end are not reliable then.',
        end: 'The end is not after the start.',
        sound: 'Most browsers do not start a video with sound automatically. Mute it if it should start by itself.',
        controls: 'With Fill and Stretch the controls may be cut off or distorted. Without them there is still a button to start and pause.',
      },
      iframe: 'The other site may receive data of the visitors. Check whether consent is needed. Some sites cannot be embedded, then the area stays empty in the shop.',
      code: { title: 'This code runs in the shop for every visitor.', text: 'Only insert code you know. It is not run here.' },
      color: 'How the colour looks over light and dark.',
    },
    elementTranslation: {
      shops: 'Translated for: {shops}',
      none: 'Not translated yet.',
      saveFirst: 'You can translate this element as soon as the shopping world is saved.',
      note: 'Translations are saved at once, independently of the shopping world. "Undo" under "Design" does not take them back. The original is the text saved last.',
      left: 'These fields cannot be translated here: {fields}. Existing translations stay.',
    },
  },
};
