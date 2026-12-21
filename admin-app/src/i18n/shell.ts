// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts of lazily loaded modules that the menu and the start page need before the module is opened (i18n/index.ts).
// Copies of the same keys in datev.ts and articleImportExport.ts; tests/i18nLazy.test.ts keeps them equal.

const de = {
  "datev": {
    "nav": "DATEV-Export",
    "navSettings": "DATEV-Einstellungen",
    "toExport": "Zum Export",
    "oss": {
      "status": {
        "ok": "Unter der Warnstufe.",
        "warning": "Die Warnstufe ist erreicht: {percent} % der Lieferschwelle.",
        "reached": "Die Lieferschwelle ist überschritten. Ab jetzt gilt für Verkäufe an Privatkunden in andere EU-Länder die Steuer des Bestimmungslandes.",
        "previousYear": "Die Lieferschwelle wurde im Vorjahr überschritten. Für Verkäufe an Privatkunden in andere EU-Länder gilt die Steuer des Bestimmungslandes.",
        "voluntary": "OSS wird freiwillig angewendet."
      },
      "action": "Bitte mit der Steuerberatung sprechen. Der Shop stellt die Steuer nicht von selbst um: Steuerregeln je Land unter Einstellungen > Steuern.",
      "homeHint": "DATEV/OSS: {text}"
    }
  },
  "importExport": {
    "nav": "Artikel importieren"
  }
};

const en = {
  "datev": {
    "nav": "DATEV export",
    "navSettings": "DATEV settings",
    "toExport": "To the export",
    "oss": {
      "status": {
        "ok": "Below the warning level.",
        "warning": "The warning level is reached: {percent} % of the threshold.",
        "reached": "The threshold is exceeded. From now on, sales to consumers in other EU countries are taxed in the country of destination.",
        "previousYear": "The threshold was exceeded last year. Sales to consumers in other EU countries are taxed in the country of destination.",
        "voluntary": "OSS is applied voluntarily."
      },
      "action": "Please talk to your tax adviser. The shop does not switch the tax by itself: tax rules per country under Settings > Taxes.",
      "homeHint": "DATEV/OSS: {text}"
    }
  },
  "importExport": {
    "nav": "Import articles"
  }
};

export default { de, en };
