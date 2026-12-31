// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts the designer and the settings page share: hints of the server, pages of a shopping world.
import type { ModuleMessages } from '../../../modules';

const de = {
  emotionHints: {
    title: 'Hinweise',
    forbidden: 'Dir fehlt das Recht, Einkaufswelten anzusehen.',
    pages: { label: 'Seiten dieser Einkaufswelt', designer: 'Gestaltung', autofill: 'Freie Flächen', settings: 'Einstellungen' },
    warning: {
      no_shop: 'Der Landingpage fehlt ein Shop.',
      parent_inactive: 'Die Hauptseite ist inaktiv oder fehlt.',
      replacement_without_streams: 'Andere Einkaufswelten werden nur ersetzt, wenn du auch Customer Streams wählst.',
      stream_list_empty: 'Der Shop zeigt diese Einkaufswelt niemandem.',
      stream_missing: 'Der gewählte Customer Stream fehlt, der Shop zeigt die Einkaufswelt niemandem.',
      same_category_device: 'Weitere aktive Einkaufswelten gelten für dieselbe Kategorie und Ansicht.',
      same_category_device_named: 'Für dieselbe Kategorie und Ansicht gelten auch: {names}. Der Shop zeigt sie nach ihrer Position untereinander.',
      outside_grid: 'Einige Elemente liegen außerhalb des Rasters.',
      outside_grid_named: 'Außerhalb des Rasters liegen: {names}.',
      value_missing: 'In älteren Elementen fehlen Pflichtangaben.',
      value_missing_named: 'Pflichtangaben fehlen in: {names}.',
      link_removed: 'Einige Links sind heute nicht mehr erlaubt. Sie sind geleert, trage sie neu ein.',
      link_removed_named: 'Diese Links sind heute nicht mehr erlaubt. Sie sind geleert, trage sie neu ein: {names}.',
      other: 'Der Shop hat dazu einen Hinweis gemeldet. Prüfe die Einkaufswelt im Shop.',
    },
    changed: {
      unknown: 'Jemand anderes hat diese Einkaufswelt geändert.',
      time: 'Jemand anderes hat diese Einkaufswelt geändert ({time}).',
      name: '{name} hat diese Einkaufswelt geändert ({time}).',
      self: 'Du hast diese Einkaufswelt an anderer Stelle geändert, zum Beispiel in einem zweiten Fenster ({time}).',
    },
    quoted: '„{name}“',
    more: 'und {n} weitere',
    everybody: {
      text: 'Es ist eine leere Auswahl von Customer Streams gespeichert. Deshalb sieht niemand diese Einkaufswelt.',
      action: 'Für alle sichtbar machen',
      question: 'Für alle Besucher sichtbar machen?',
      active: 'Die Einkaufswelt ist aktiv. Sie kann sofort im Shop erscheinen, sofern die Zeitsteuerung es zulässt.',
      inactive: 'Die Einkaufswelt ist inaktiv. Sie erscheint erst im Shop, wenn du sie einschaltest.',
      unsaved: 'Deine anderen Änderungen bleiben ungespeichert auf der Seite.',
      conflict: 'Jemand anderes hat diese Einkaufswelt inzwischen geändert. Lade die Seite neu und versuche es noch einmal.',
      done: 'Die Einkaufswelt ist nicht mehr auf Customer Streams beschränkt.',
    },
  },
};

const en: typeof de = {
  emotionHints: {
    title: 'Hints',
    forbidden: 'You are not allowed to see shopping worlds.',
    pages: { label: 'Pages of this shopping world', designer: 'Design', autofill: 'Free areas', settings: 'Settings' },
    warning: {
      no_shop: 'The landing page has no shop.',
      parent_inactive: 'The main page is inactive or missing.',
      replacement_without_streams: 'Other shopping worlds are only replaced if you also choose customer streams.',
      stream_list_empty: 'The shop shows this shopping world to nobody.',
      stream_missing: 'The chosen customer stream is missing, the shop shows the shopping world to nobody.',
      same_category_device: 'Other active shopping worlds apply to the same category and view.',
      same_category_device_named: 'These also apply to the same category and view: {names}. The shop shows them one below the other by their position.',
      outside_grid: 'Some elements are outside the grid.',
      outside_grid_named: 'Outside the grid: {names}.',
      value_missing: 'Older elements lack required entries.',
      value_missing_named: 'Required entries are missing in: {names}.',
      link_removed: 'Some links are no longer allowed today. They have been emptied, enter them again.',
      link_removed_named: 'These links are no longer allowed today. They have been emptied, enter them again: {names}.',
      other: 'The shop reported a hint. Check the shopping world in the shop.',
    },
    changed: {
      unknown: 'Someone else changed this shopping world.',
      time: 'Someone else changed this shopping world ({time}).',
      name: '{name} changed this shopping world ({time}).',
      self: 'You changed this shopping world elsewhere, for example in a second window ({time}).',
    },
    quoted: '"{name}"',
    more: 'and {n} more',
    everybody: {
      text: 'An empty selection of customer streams is stored. That is why nobody sees this shopping world.',
      action: 'Make visible to everybody',
      question: 'Make visible to all visitors?',
      active: 'The shopping world is active. It can appear in the shop at once if its period allows it.',
      inactive: 'The shopping world is inactive. It only appears in the shop once you switch it on.',
      unsaved: 'Your other changes stay unsaved on the page.',
      conflict: 'Someone else has changed this shopping world in the meantime. Reload the page and try again.',
      done: 'The shopping world is no longer limited to customer streams.',
    },
  },
};

export default { de, en } satisfies ModuleMessages;
