// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
const de = {
  missingImages: {
    title: 'Fehlende Bilder',
    intro: 'Varianten ohne eigenes Bild und Bilder, deren Datei verschwunden ist.',
    retry: 'Erneut versuchen',
    tab: { variants: 'Varianten ohne Bild', originals: 'Bilder ohne Datei' },
    variantsText: 'Diesen Varianten ist kein Bild zugeordnet. Oft ist das in Ordnung, z. B. bei Größen. Mit dem Filter „Andere Varianten haben ein Bild“ findest du die, bei denen es wahrscheinlich vergessen wurde.',
    originalsText: 'Diese Bilder stehen beim Artikel, aber die Datei fehlt auf dem Server. Im Shop bleibt die Stelle leer. Öffne den Artikel und lade das Bild neu hoch.',
    search: 'Artikel oder Artikelnummer',
    searchOriginals: 'Artikel, Artikelnummer oder Datei',
    emptyVariants: 'Alle Varianten haben ein Bild.',
    emptyOriginals: 'Zu allen Bildern gibt es eine Datei.',
    neverSearched: 'Der Shop hat noch nicht nach fehlenden Dateien gesucht. Hier stehen bisher nur Bilder, die aus der Medienverwaltung gelöscht wurden.',
    searched: 'Zuletzt gesucht: {date}',
    column: {
      article: 'Artikel', variant: 'Variante', number: 'Artikelnummer', manufacturer: 'Hersteller', articleImage: 'Im Shop zu sehen', othersHaveImage: 'Andere Varianten haben ein Bild',
      path: 'Datei', reason: 'Was fehlt', cover: 'Vorschaubild', active: 'Artikel aktiv',
    },
    filter: { articleImage: 'Bild des Artikels ist zu sehen' },
    shown: { article: 'Bild des Artikels', none: 'gar kein Bild' },
    reason: { no_record: 'Bild aus der Medienverwaltung gelöscht', no_file: 'Datei fehlt auf dem Server' },
    noPath: 'nicht bekannt',
    yes: 'ja',
    no: 'nein',
  },
};

const en: typeof de = {
  missingImages: {
    title: 'Missing pictures',
    intro: 'Variants without a picture of their own, and pictures whose file has disappeared.',
    retry: 'Try again',
    tab: { variants: 'Variants without a picture', originals: 'Pictures without a file' },
    variantsText: 'No picture is assigned to these variants. That is often fine, e.g. for sizes. The filter "Other variants have a picture" finds those where it was probably forgotten.',
    originalsText: 'These pictures belong to a product, but the file is missing on the server. The place in the shop stays empty. Open the product and upload the picture again.',
    search: 'Product or product number',
    searchOriginals: 'Product, product number or file',
    emptyVariants: 'All variants have a picture.',
    emptyOriginals: 'There is a file for every picture.',
    neverSearched: 'The shop has not looked for missing files yet. So far, only pictures deleted from the media manager are listed here.',
    searched: 'Last search: {date}',
    column: {
      article: 'Product', variant: 'Variant', number: 'Product number', manufacturer: 'Manufacturer', articleImage: 'Shown in the shop', othersHaveImage: 'Other variants have a picture',
      path: 'File', reason: 'What is missing', cover: 'Preview picture', active: 'Product active',
    },
    filter: { articleImage: 'Picture of the product is shown' },
    shown: { article: 'picture of the product', none: 'no picture at all' },
    reason: { no_record: 'picture deleted from the media manager', no_file: 'file missing on the server' },
    noPath: 'not known',
    yes: 'yes',
    no: 'no',
  },
};

export default { de, en };
