# Referenz-Testset für Kompatibilität

Das Referenz-Testset ist das Abnahmekriterium für Änderungen am Kern. Es prüft einen frisch installierten Shop als Ganzes, also über die Unit- und Functional-Tests hinaus.

## Teil 1: Bestandteile des Repositorys (in der CI)

Ausgeführt im CI-Job „Referenz-Testset“ über [`.github/scripts/reference-smoke.sh`](../.github/scripts/reference-smoke.sh). Ausgangspunkt ist ein Shop mit Demodaten (`make init`).

| Bereich | Prüfung |
|---|---|
| Default-Plugins | Alle Plugins unter `engine/Shopware/Plugins/Default` (in 5.7.20: 27) lassen sich installieren und aktivieren und sind danach installiert und aktiv. |
| Theme des Standard-Shops (`nuevo5`, erbt von `Responsive`; seit 2026-12-13) | `sw:theme:cache:generate` erzeugt CSS und JavaScript. Keine Datei ist leer, jede JavaScript-Datei besteht `node --check`. |
| Storefront | Startseite, Suche und Warenkorb antworten mit HTTP 200 und vollständigem HTML. |
| Bestellprozess | Der Demo-Kunde meldet sich über HTTP an, legt einen Artikel in den Warenkorb, öffnet die Bestellbestätigung und schickt die Bestellung ab. Danach muss eine neue Bestellung in `s_order` stehen. |
| Server-Log | Keine „Fatal error“- oder „Uncaught“-Meldungen. |
| Caching-Header (Bericht, seit 2026-12-21) | Startseite, eine Kategorie, ein Artikel und die Suche je zweimal ohne Cookies, erst wie installiert, dann mit aktivem Plugin „HttpCache“ (HTTP-Cache von Shopware, am Ende des Tests eingeschaltet): HTTP-Status, Antwortzeit, `Cache-Control`, die Namen gesetzter Cookies (keine Werte; leere Werte markiert) und die Header des Reverse Proxy (`X-Symfony-Cache`, `Age`), dazu die Zahl der Einträge im HTTP-Cache. Tabelle in der Zusammenfassung des Laufs; nie ein Fehler. Grundlage für die Prüfung, ob öffentliche Seiten von einem gemeinsamen HTTP-Cache gehalten werden können (Roadmap, „SEO und Performance vor dem Release“). |

Der Test nutzt nur den Demo-Kunden aus den Demodaten und läuft gegen den PHP-Entwicklungsserver (`php -S`). Er sendet nichts nach außen.

### Barrierefreiheit der Storefront (seit 2026-12-18)

Eigener CI-Job „Barrierefreiheit Storefront und Backend (axe-core)“ mit derselben Ausgangslage (`make init`, Theme `nuevo5`), ausgeführt über [`.github/scripts/accessibility-storefront.sh`](../.github/scripts/accessibility-storefront.sh) und [`tests/accessibility/storefront-axe.mjs`](../tests/accessibility/storefront-axe.mjs) (Roadmap R5, Stufe 2).

| Bereich | Prüfung |
|---|---|
| Regeln | axe-core, Regeln mit den Tags `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa` (WCAG 2.1, Stufen A und AA) |
| Seiten | Startseite, Kategorie, Produkt mit Varianten, Suche, Kontaktformular, Erklärung zur Barrierefreiheit, Anmeldung und Registrierung, Offcanvas-Warenkorb, Warenkorb, Checkout als Gast (Anmeldung, Bestellung prüfen, Zahlung und Versand), Konto des Demo-Kunden, Startseite mobil mit geöffnetem Menü |
| Tastatur, Formulare, Reflow (seit 2026-12-19) | Fokus sichtbar; Produktfilter mit Tab/Enter/Leertaste/Escape; Preisregler mit Pfeiltasten; Off-Canvas-Warenkorb und mobiles Menü als Dialog (Fokus hinein, Fokusfalle, Escape, Fokus zurück); Ansage „in den Warenkorb gelegt“; sichtbare Beschriftungen; Fehlertexte am Feld nach leerem Absenden (Registrierung, Kontaktformular); 320 px ohne waagerechtes Scrollen |
| Ergebnis | Fehlschlag bei Befunden der Schwere „critical“ und „serious“, bei jeder fehlgeschlagenen Tastatur-, Formular- oder Reflow-Prüfung und wenn eine Seite nicht geprüft werden kann; übrige Befunde als Bericht (Artefakt `accessibility-report`, Zusammenfassung des Laufs). Teil von „CI-Ergebnis“ seit 2026-12-23. |

Der Test nutzt den Demo-Kunden und legt einen Gastkunden mit einer `example.org`-Adresse an, schickt aber keine Bestellung ab. Er läuft gegen `php -S` und das Google Chrome des Runners und sendet nichts nach außen.

Derselbe Job öffnet danach jede Modulseite des neuen Backends im Browser ([`.github/scripts/accessibility-backend.sh`](../.github/scripts/accessibility-backend.sh), seit 2026-12-22). Was er prüft: [`backend/README.md`](./backend/README.md#so-testet-ein-modul).

## Teil 2: Drittanbieter-Plugins und Kundenthemes (offen)

Geplant ist eine Auswahl verbreiteter Drittanbieter-Plugins und Kundenthemes mit demselben Ablauf: Installation, Aktivierung, Bestellprozess. Dafür ist vorher zu klären:

- **Auswahl:** welche Plugins und Themes, und mit welcher Begründung (Verbreitung, Nutzung kritischer Kern-APIs).
- **Lizenz und Weitergabe:** Fremde Plugins dürfen nur ins Repository oder in die CI, wenn ihre Lizenz das erlaubt. Kommerzielle Plugins und Kundenthemes gehören nicht in dieses Repository. Sie können nur in einer nicht öffentlichen Umgebung geprüft werden.
- **Download:** Jede neue Quelle nur nach Freigabe.

Bis dahin besteht das Referenz-Testset aus Teil 1.
