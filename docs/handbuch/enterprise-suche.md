<!-- nuevo5 – Copyright (c) HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# HQ Enterprise Suche

Stand: 22.12.2026 · Diese Anleitung beschreibt das mitgelieferte Plugin „HQ Enterprise Suche“ (`HQGmbHEnterpriseSearch`, Version 1.8.0) für Betreiberinnen und Betreiber.

*English summary at the end.*

> [!WARNING]
> **Entwicklungsstand (18.12.2026):** Die Seiten im neuen Backend sind eine Vorschau. Das Plugin ist an nuevo5 angepasst und durch automatische Tests geprüft, aber noch nicht gegen einen echten Elasticsearch-Server in der CI. Vor dem Einsatz im Live-Shop bitte in einem Testshop prüfen.

## Inhalt

1. [Was das Plugin kann](#1-was-das-plugin-kann)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Installieren und aktivieren](#3-installieren-und-aktivieren)
4. [Index aufbauen und aktuell halten](#4-index-aufbauen-und-aktuell-halten)
5. [Einstellungen](#5-einstellungen)
6. [Synonyme](#6-synonyme)
7. [Relevanz](#7-relevanz)
8. [Vorschau](#8-vorschau)
9. [Statistik](#9-statistik)
10. [Einkaufswelten, Product Streams und Ajax-Filter](#10-einkaufswelten-product-streams-und-ajax-filter)
11. [Bedienung im Shop und Barrierefreiheit](#11-bedienung-im-shop-und-barrierefreiheit)
12. [Fehler finden](#12-fehler-finden)
13. [Deaktivieren und deinstallieren](#13-deaktivieren-und-deinstallieren)

## 1. Was das Plugin kann

- Suche über Elasticsearch mit unscharfer Suche (Tippfehler), Präfix-Suche und phonetischer Suche (Kölner Phonetik, Soundex oder Metaphone).
- Ajax-Suche im Kopf des Shops mit Artikeln, Suchvorschlägen, Kategorien, Herstellern, Inhaltsseiten, Blogartikeln und Einkaufswelten, auf Wunsch mit Filtern.
- Synonymgruppen mit Gültigkeitszeitraum, Weiterleitung, Banner, Einkaufswelt oder Product Stream auf der Ergebnisseite.
- Gewichtung der Suchfelder (Relevanz) und Boost für Topseller und Neuheiten.
- Statistik der Suchbegriffe mit Trefferzahl und Score, auch Suchen ohne Treffer.

Das Plugin liegt in `custom/project/HQGmbHEnterpriseSearch` und wird mit nuevo5 ausgeliefert. Es kostet nichts, ist aber nach der Installation von nuevo5 nicht aktiv. Lizenz: wie nuevo5 (`LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception`).

## 2. Voraussetzungen

- Elasticsearch 7 mit dem Plugin `analysis-phonetic` (`bin/elasticsearch-plugin install analysis-phonetic`, danach den Server neu starten).
- Elasticsearch in der `config.php` von nuevo5 eingeschaltet:

  *MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

  ```php
  'es' => [
      'enabled' => true,
      'client' => ['hosts' => ['localhost:9200']],
  ],
  ```

- Für die Pflege im neuen Backend: eine Rolle mit Rechten auf die Ressource `hq_enterprise_search` (Abschnitt 3).

> [!NOTE]
> Bitte keine echten Zugangsdaten des Elasticsearch-Servers in Tickets, Issues oder Logauszüge kopieren.

## 3. Installieren und aktivieren

1. Im Backend **Einstellungen → Plugin-Manager** öffnen (im neuen Backend: **Plugins**).
2. „HQ Enterprise Suche“ installieren. Dabei werden die Tabellen `s_plugin_hq_enterprise_search_*` angelegt, Standardwerte für Einstellungen und Relevanz gesetzt und vorhandene Suchstatistiken des Shops übernommen. War das Vorgänger-Plugin `HQGmbHEnhancedElastic` installiert, übernimmt die Installation dessen Einstellungen, Relevanz, Synonyme und Statistik.
3. Aktivieren. Die Aktivierung prüft, ob Elasticsearch eingeschaltet und erreichbar ist und ob `analysis-phonetic` installiert ist. Fehlt etwas, bleibt das Plugin inaktiv und der Plugin-Manager zeigt den Grund, zum Beispiel „Elasticsearch ist nicht eingeschaltet …“.
4. Rechte vergeben: Unter **Einstellungen → Benutzerverwaltung** der Rolle die Ressource `hq_enterprise_search` mit den passenden Rechten geben (`read` ansehen, `create`, `update`, `delete` pflegen, `index` Index neu aufbauen). Administratoren haben alle Rechte.
5. Cache leeren und den Index aufbauen (Abschnitt 4).

Bestehende Installationen der Version 1.6.2 bekommen die Rechte-Ressource über ein Update des Plugins im Plugin-Manager.

### Update auf 1.8.0

Nach dem Update von nuevo5 bietet der Plugin-Manager das Update des Plugins an. Vorher zählte die Statistik jeden Suchbegriff nur einmal für alle Shops zusammen und ordnete ihn dem Shop zu, in dem er zuerst gesucht wurde; in Installationen mit Version 1.7.0 konnte jede Suche eine eigene Zeile bekommen. Das Update fasst Zeilen desselben Shops zusammen und trennt die Zahlen der Shops:

- Suchen, die noch im Suchprotokoll des Shops stehen (bei aktivem Aufräum-Cronjob die letzten 30 Tage), kommen zu ihrem Shop. Begriffe, die bisher fehlten, werden ergänzt.
- Ältere Suchen lassen sich keinem anderen Shop mehr zuordnen und bleiben beim bisherigen Shop. Es geht keine Suche verloren.
- „Treffer“ und „Letzte Suche“ gelten danach je Shop, sobald der Begriff dort im Protokoll steht oder wieder gesucht wird. Scores und Vorschläge neuer Zeilen füllen sich mit der nächsten Suche.
- Statistik gelöschter Shops bleibt erhalten und ist als „Gelöschter Shop“ gekennzeichnet.

Vor dem Update bitte die Datenbank sichern und bei einem großen Suchprotokoll eine ruhige Zeit wählen. Bis zum Update des Plugins zählt die Statistik weiter wie bisher. Mit nur einem Shop bleibt die Summe der Suchen gleich; fehlende Suchen aus dem Protokoll können dazukommen.

## 4. Index aufbauen und aktuell halten

Im neuen Backend unter **Enterprise Suche → Index**:

- **Status** zeigt, ob Elasticsearch eingeschaltet und erreichbar ist, ob `analysis-phonetic` installiert ist, welche Indizes fehlen und wie viele Änderungen im Backlog offen sind.
- **Index neu aufbauen** baut für jeden Shop alle Indizes neu (Artikel, Kategorien, Eigenschaften, Hersteller, Einkaufswelten, Inhaltsseiten, Blog) und schaltet danach um. Die Seite zeigt den Fortschritt; „Anhalten“ bricht nach dem laufenden Schritt ab.
- **Backlog abgleichen** übernimmt Änderungen, die seit dem letzten Aufbau im Backend gemacht wurden.

Bei großen Katalogen kann ein Schritt länger dauern als die PHP-Laufzeit einer Anfrage erlaubt. Dann auf der Kommandozeile:

```bash
bin/console sw:es:index:populate
bin/console sw:es:index:cleanup
```

Damit Änderungen an Artikeln, Kategorien, Herstellern, Einkaufswelten, Inhaltsseiten und Blogartikeln regelmäßig in den Index kommen, den Backlog per Cronjob abgleichen, zum Beispiel alle fünf Minuten:

```bash
*/5 * * * * cd /pfad/zum/shop && bin/console sw:es:backlog:sync
```

Synonyme, Relevanz und die phonetische Einstellung wirken erst nach einem Neuaufbau des Index.

## 5. Einstellungen

**Enterprise Suche → Einstellungen**, je Shop gespeichert.

> [!IMPORTANT]
> Die Suche verwendet wie in Version 1.6.2 für alle Shops die Einstellungen des ersten Shops (ID 1). Einstellungen weiterer Shops werden gespeichert, wirken aber noch nicht.

| Gruppe | Einstellung | Wirkung |
|---|---|---|
| Allgemein | Standard-Relevanzen ersetzen | Ersetzt die Suchlogik des Shops vollständig durch die Relevanz-Einträge (Abschnitt 7). Kann je nach Ladereihenfolge andere Such-Plugins beeinflussen. |
| | Phonetische Suche | Kölner Phonetik (Deutsch), Soundex oder Metaphone (Englisch). |
| | Verknüpfung der Suchbegriffe | „Oder“: ein Begriff reicht; „Und“: alle Begriffe müssen vorkommen. |
| | Ajax-Suche protokollieren | Speichert die Suchbegriffe für die Statistik (Abschnitt 9). |
| | Boost für Topseller, Boost für Neuheiten | Hebt meistverkaufte bzw. neue Artikel an. |
| Anzeige in der Ajax-Suche | Hersteller, Inhalte, Kategorien, Blogs, Einkaufswelten, Artikelpreise, Filter, Suchvorschläge | Bereiche im Suchfenster ein- oder ausblenden; dazu die Höchstzahl je Bereich. |
| | Anzahl möglicher Ergebnisse verbergen | Blendet die Trefferzahl im Suchfenster aus. |
| | Grundeinheit und Inhalt | Zeigt Grundpreis und Inhalt in den Ergebnissen. |
| Unscharfe Suche | Distanz | Wie viele Zeichen abweichen dürfen: 0 = automatisch, 1 oder 2. |
| | Präfix-Länge | So viele Anfangszeichen müssen genau stimmen. |
| | Maximale Erweiterungen | Höchstzahl der erzeugten ähnlichen Begriffe. |
| Präfix-Suche | Maximale Erweiterungen | Wie viele Wortendungen für den letzten Begriff gesucht werden. |
| Suchvorschläge | Anzahl, minimale Wortlänge | Vorschläge „Meinten Sie …“ aus dem Index und der Statistik desselben Shops. |

Die Eingaben werden auf dem Server geprüft; fehlerhafte Felder sind markiert.

## 6. Synonyme

**Enterprise Suche → Synonyme** zeigt die Synonymgruppen des gewählten Shops mit Suche, Filtern und Sortierung. „Kopieren“ legt eine Kopie einer Gruppe an.

Eine Gruppe enthält:

- **Name**, **Aktiv** und **Synonyme** (ein Synonym pro Zeile, höchstens 1000; Kommas und „=>“ sind nicht erlaubt, weil sie im Synonymfilter von Elasticsearch eine eigene Bedeutung haben).
- **Suchergebnisseite:** Weiterleitung auf eine Adresse (`https://…` oder ein Pfad im Shop wie `/sale/`), mit **Gültig ab** und **Gültig bis**; dazu Einkaufswelt, Product Stream, Banner (Bildpfad und Link), Überschrift und Beschreibung.
- **Ajax-Suche:** Banner, Link, Überschrift und Beschreibung im Suchfenster.

Überschrift und Beschreibung dürfen HTML enthalten. Bitte nur eigenes, geprüftes HTML eintragen.

## 7. Relevanz

**Enterprise Suche → Relevanz** legt fest, welche Felder des Artikelindex mit welchem Gewicht durchsucht werden. Jeder Eintrag hat:

- **Feld**: ein Feld des Index, etwa `name`, `keywords`, `number`, `shortDescription`, `longDescription` oder `hq_es_categories` (Namen der Kategorien des Artikels). Die Auswahl kommt aus dem Index; ist Elasticsearch nicht erreichbar, lässt sich das Feld von Hand eintragen.
- **Abfrageart**: Genau (match), Unscharf (fuzzy) oder Präfix (prefix).
- **Gewichtung (Boost)**: höhere Werte heben Treffer in diesem Feld nach oben; 0 schaltet das Feld praktisch ab.
- **Aktiv**.

Die Installation legt sinnvolle Standardwerte an, zum Beispiel „Artikel-Name-Exakt“ mit Boost 40 und „Artikel-Bestellnummer-Exakt“ mit Boost 30.

## 8. Vorschau

**Enterprise Suche → Vorschau** sucht einen Begriff im gewählten Shop wie der Shop selbst und zeigt Artikelnummer, Name, Score und auf Wunsch die Erklärung von Elasticsearch, warum ein Artikel diesen Score hat. So lässt sich die Wirkung von Relevanz und Synonymen prüfen, ohne den Shop zu öffnen.

## 9. Statistik

**Enterprise Suche → Statistik** listet die Suchbegriffe der Besucher je Shop mit erster und letzter Suche, Anzahl der Suchen, Treffern, minimalem, durchschnittlichem und maximalem Score und Zahl der Vorschläge. Derselbe Begriff steht für jeden Shop, in dem er gesucht wurde, in einer eigenen Zeile. Der Filter „Ohne Treffer“ zeigt Begriffe, deren letzte Suche in diesem Shop nichts gefunden hat, für die es also Synonyme oder neue Artikel braucht. Die Filter „Shop“ und „Letzte Suche“ grenzen auf einen Shop und einen Zeitraum ein; „Suchen“ zählt dabei weiter alle Suchen seit der ersten. Die Liste lässt sich als CSV oder XLSX exportieren; der Export wird protokolliert. Sortieren, Filtern und Blättern wie in den übrigen Listen des neuen Backends.

Die Statistik füllt sich nur, wenn „Ajax-Suche protokollieren“ eingeschaltet ist. Sie speichert Suchbegriffe, keine Kundendaten; Besucher können trotzdem personenbezogene Angaben ins Suchfeld tippen. Bitte die Statistik nicht ungeprüft weitergeben.

Im klassischen Backend erscheint die Statistik zusätzlich unter **Marketing → Auswertungen**.

## 10. Einkaufswelten, Product Streams und Ajax-Filter

- **Einkaufswelten** werden mit indiziert und erscheinen in der Ajax-Suche, wenn „Einkaufswelten anzeigen“ eingeschaltet ist. Eine Synonymgruppe kann auf der Ergebnisseite eine Einkaufswelt zeigen.
- **Product Streams**: Eine Synonymgruppe kann statt der normalen Ergebnisse die Artikel eines Product Streams zeigen; Filter und Blättern funktionieren dort wie im Listing.
- **Ajax-Filter**: Mit „Filter anzeigen“ zeigt das Suchfenster die Filter (Kategorie, Hersteller, Preis) und aktualisiert die Treffer ohne Neuladen.

## 11. Bedienung im Shop und Barrierefreiheit

Das Suchfeld folgt dem Muster „Combobox“ aus WAI-ARIA 1.2:

- Pfeiltasten wählen einen Vorschlag, Enter öffnet ihn, ohne Auswahl wird normal gesucht.
- Escape schließt die Liste, der Fokus bleibt im Suchfeld; Tab verlässt die Suche.
- Bildschirmleser hören die Trefferzahl bzw. „Keine Treffer für …“ und den Ladezustand.
- Ohne Treffer zeigen Suchfenster und Ergebnisseite einen Hinweis und Vorschläge.
- Auf Smartphones nutzt das Suchfenster die volle Breite; Einträge sind mindestens 44 Pixel hoch.
- Farben kommen aus dem Theme. Wer eigene Theme-Farben verwendet, sollte den Kontrast (mindestens 4,5 : 1) selbst prüfen.

Alle Texte sind Textbausteine in Deutsch und Englisch und lassen sich unter **Einstellungen → Textbausteine** anpassen (Namensräume `frontend/hq_enterprise_search/…` und `frontend/search/fuzzy`).

## 12. Fehler finden

| Meldung oder Verhalten | Ursache und Abhilfe |
|---|---|
| Aktivierung bricht ab: „Elasticsearch ist nicht eingeschaltet“ | In der `config.php` unter `es` den Wert `enabled` auf `true` setzen, Cache leeren. |
| „Der Elasticsearch-Server antwortet nicht“ | Adresse unter `es` → `client` → `hosts` und Firewall prüfen. |
| „Auf dem Elasticsearch-Server fehlt das Plugin analysis-phonetic“ | Plugin auf dem Server installieren und den Server neu starten. |
| „Es fehlen Elasticsearch-Indizes“ | Index neu aufbauen (Abschnitt 4). |
| Änderungen an Artikeln erscheinen nicht in der Suche | Backlog abgleichen oder den Cronjob einrichten. |
| Synonyme wirken nicht | Gruppe aktiv? Index neu aufgebaut? |
| Seite im neuen Backend meldet „nicht installiert oder nicht aktiv“ | Plugin installieren und aktivieren, Cache leeren. |
| „Dafür fehlt die Berechtigung“ | Der Rolle Rechte auf `hq_enterprise_search` geben. |

Einzelheiten stehen im Plugin-Log (`var/log/plugin_*.log`) mit dem Präfix „HQ Enterprise Suche“ bzw. „HQ Enterprise Search“.

## 13. Deaktivieren und deinstallieren

- **Deaktivieren**: Der Shop sucht wieder mit der Standardsuche. Einstellungen, Synonyme und Statistik bleiben.
- **Deinstallieren**: Der Plugin-Manager fragt, ob die Daten behalten werden sollen. Ohne „Daten behalten“ werden die Tabellen `s_plugin_hq_enterprise_search_*` gelöscht; das lässt sich nicht rückgängig machen. Die Rechte-Ressource `hq_enterprise_search` wird entfernt.
- Ist das Zusatz-Plugin `HQGmbHExtendEnterpriseSearch` installiert, muss es vorher deinstalliert werden.

Das klassische Ext-JS-Modul der Suche bleibt im Kompatibilitätsmodus erreichbar (Link „Klassisches Modul öffnen“ auf der Seite im neuen Backend). Neue Funktionen kommen nur noch ins neue Backend.

## English summary

“HQ Enterprise Search” is a free Elasticsearch search plugin bundled with nuevo5 in `custom/project`, inactive until the operator installs and activates it in the plugin manager. It needs Elasticsearch 7 with `analysis-phonetic` and `es.enabled` in `config.php`; activation reports a clear reason otherwise. Settings, synonym groups, field relevance, a search preview with score explanation, search statistics and index rebuild/backlog sync are maintained in the new backend (page “Enterprise search”, ACL resource `hq_enterprise_search`). Search terms are counted per shop since 1.8.0; the plugin update separates existing numbers. Keep the index current with `bin/console sw:es:backlog:sync` via cron. The storefront search box follows the WAI-ARIA combobox pattern with live result counts; all texts are snippets in German and English.
