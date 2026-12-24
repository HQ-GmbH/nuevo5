<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Prüfung eines Testshops hinter Varnish

`check.py` prüft einen nuevo5-Testshop, vor dem Varnish mit [`varnish.vcl.dist`](../../varnish.vcl.dist) läuft. Einrichtung und Regeln: [`docs/handbuch/varnish.md`](../../docs/handbuch/varnish.md).

**Nur für Testshops mit Demodaten.** Das Skript meldet die Demo-Kunden an, füllt Warenkörbe, ändert kurz den Namen eines Artikels, stellt ihn wieder her und leert am Ende den Cache.

Es läuft nicht in der CI, weil dort kein Varnish installiert ist. Der Ordner `build/` ist nicht Teil des Release-Archivs.

## Voraussetzungen

- Python 3.9 oder neuer, nur die Standardbibliothek.
- Aufruf von einem Server aus der Zugriffsliste `purgers` direkt an Varnish.
- Im Backend: Produktivmodus an, Adresse von Varnish eingetragen, „Geänderte Seiten automatisch erneuern“ an.
- Ein Artikel mit Bestand und einem Preis, der in einer Kategorieliste auf der ersten Seite steht; zweite Währung und Sprachshop (oder die Prüfung mit `--currency-id 0` und `--language-path ''` auslassen).

## Aufruf

```bash
build/varnish/check.py http://127.0.0.1:6081 SW10009 --host testshop.example --user testuser < passwort-datei
```

- **Passwörter** kommen nur über die Standardeingabe: erste Zeile Backend-Benutzer, zweite Zeile Demo-Kunden (ohne Angabe das der Demodaten).
- Ohne `--user` entfällt die Prüfung des Leerens. `--help` zeigt alle Optionen.
- **Ergebnis** in der letzten Zeile:

| Zeile | Exit-Code |
|---|---|
| `ERGEBNIS OK` | 0 |
| `ERGEBNIS FEHLER` | 1 |
| `ERGEBNIS ÜBERSPRUNGEN` (kein Varnish) | 3, mit `--skip-without-varnish` 0 |

## Was geprüft wird

| Bereich | Schritte |
|---|---|
| Speichern | Treffer beim zweiten Aufruf, gleicher Inhalt, keine Cookies, keine internen Header, Kompression, Werbeparameter |
| Wiederbesuch | `ETag` und `304`, auch mit der Kennzeichnung komprimierter Seiten; nach einer Änderung wieder die ganze Seite |
| Nie aus dem Cache | Konto, Kasse, Merkzettel, Newsletter, Backends, Schnittstellen, Installer, Vorschau, Suche, POST, Basic Auth |
| ESI | Blöcke eingesetzt und einzeln gespeichert |
| Warenkorb | Formular mit Token auf gespeicherter Seite, falsches Token, eigener Warenkorb je Besucher |
| Kunden | eigene Seiten und Preise je Kundengruppe, Abmelden |
| Währung, Sprache | getrennte Seiten |
| Unzulässige Anfragen | Weiterleitungs-Header von außen, GET mit Inhalt, Leeren über einen Proxy, falsche Nummern |
| Leeren | Artikelseite und Kategorie nach dem Speichern sofort neu, andere Seiten bleiben; vollständiges Leeren |
