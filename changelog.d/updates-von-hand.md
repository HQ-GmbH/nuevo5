# Updates von Hand

## CHANGELOG: Geändert
- **Seite „Updates“: Anleitung für Updates von Hand** (2026-12-31; neu `admin-app/src/features/software-updates/ManualUpdate.vue`, geändert `admin-app/src/features/software-updates/SoftwareUpdatesView.vue`, `docs/backend/software-updates.md`): Solange das Projekt keinen Schlüssel für signierte Pakete hat, zeigt die Seite die Schritte (sichern, Kopie, dort einspielen, prüfen, dann im Shop) statt Sperrgründen und Schaltern. Die Technik dahinter ist unverändert.
  *Page "Updates": steps for updates by hand, first in a copy of the shop, as long as there is no key for signed packages.*

## FEATURELISTE: Backend
<!-- ersetzt: Updates von nuevo5 aus dem Backend: -->
| Updates von nuevo5: Anleitung für Updates von Hand, zuerst in einer Kopie des Shops; signierte Pakete aus dem Backend sind vorbereitet und gesperrt, bis der Schlüssel des Projekts feststeht | in Arbeit | Betreiber | 2026-12-23, erweitert 2026-12-31 | [Updates aus dem Backend](docs/handbuch/STICHPUNKTE.md#updates-aus-dem-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Updates aus dem Backend
<!-- ersetzt -->
<a id="updates-aus-dem-backend"></a>
- Wo: Einstellungen → „Updates“. Die Seite nennt die installierte Version.
- Stand: Updates spielst du von Hand ein, zuerst in einer Kopie des Shops. Die Seite zeigt dafür die Schritte.

So geht es von Hand:

1. Sichern: Dateien und Datenbank vom selben Zeitpunkt, außerhalb des Shops. Nur damit geht es zurück.
2. Kopie anlegen: eigene Adresse mit Passwortschutz, eigene Datenbank, in der `config.php` der Kopie eingetragen. Keine Cronjobs, E-Mail-Versandart „Datei“. Einzelheiten: [Zuerst mit einer Testkopie üben](./umstieg-von-shopware-5.md#3-zuerst-mit-einer-testkopie-üben).
3. In der Kopie einspielen: Paket ohne `-installation` im Namen über die Dateien hochladen, `/recovery/update/` aufrufen. Der Zugangscode steht in `update-assets/access-code.php`. Danach `update-assets` löschen.
4. Prüfen: Startseite, Kategorien, Artikel, Suche, Testbestellung, Backend, Plugins, Systemprüfung.
5. Im Shop: frisch sichern und genauso vorgehen. Kunden sehen dabei eine Wartungsseite.

- Plugins aktualisierst du auf der Seite „Plugins“.

Später, sobald es signierte Pakete gibt (vorbereitet, noch gesperrt):

- Voraussetzung: Der Server braucht die PHP-Erweiterung „sodium“. Kann der Shop keine Updates installieren, nennt die Seite jeden Grund.
- Einschalten: „Updates über das Backend erlauben“, dann Passwort eingeben. Vorher fragt der Shop keinen anderen Server. Auf Wunsch sucht er einmal täglich und zeigt ein Update auf der Startseite.
- So geht es: „Jetzt nach Updates suchen“, herunterladen, Voraussetzungen prüfen, Sicherung bestätigen, installieren. Danach führt der Updater durch die restlichen Schritte.
- Sicherung: Der Shop legt sie nicht an. Sichere vorher Dateien und Datenbank vom selben Zeitpunkt, außerhalb des Shops.
- Während des Updates sehen Kunden eine Wartungsseite. Schließe den Browser nicht. Ist er doch zu, öffne im selben Browser `/recovery/update/`. Geht das nicht mehr, beendet `php recovery/update/index.php` auf der Konsole das Update und öffnet den Shop wieder.
- Der Updater meldet ein Problem und hat noch nichts ersetzt: Datei `files/update/update.json` löschen, dann ist der Shop mit der alten Version wieder da.
- Abbruch beim Herunterladen oder Entpacken: noch einmal klicken, es geht an derselben Stelle weiter.
- „Die Unterschrift stimmt nicht“ oder „nicht das angekündigte Paket“: Installiere dieses Paket auch nicht von Hand und melde es beim Projekt.
- Updates sperren, z. B. weil der Hoster sie einspielt: `'nuevo5_update' => ['enabled' => false]` in `config.php`.
- Rechte: `swagupdate` mit `read`, `update` und `notification` (Hinweis auf der Startseite).
