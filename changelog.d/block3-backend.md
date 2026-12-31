# Einkaufswelten und Startseite

## CHANGELOG: Hinzugefügt
- **Kachel „Gefragt und ausverkauft“ auf der Startseite** (2026-12-31; neu `engine/Nuevo5/AdminApi/Dashboard/Tile/DemandTile.php`, `admin-app/src/features/dashboard/tiles/DemandTile.vue`, `_sql/migrations/3370-notification-index.php`): zeigt die ausverkauften Artikel, für die die meisten Benachrichtigungen warten, ohne Kundendaten. Sie ist ausgeblendet, bis du sie über „Startseite anpassen“ einschaltest.
  *Dashboard tile with the sold-out items most customers wait for, without customer data; hidden until chosen.*

## CHANGELOG: Geändert
- **Einkaufswelten: Konflikt nennt, wer geändert hat** (2026-12-31; `engine/Nuevo5/AdminApi/Emotion/`, `engine/Shopware/Controllers/Backend/Emotion.php`, `admin-app/src/features/emotions/`, `admin-app/src/features/emotion-designer/`): sofern bekannt und nur, wenn du Benutzer oder das Protokoll sehen darfst.
  *Shopping worlds: the conflict names who made the other change, if known and if you may see users or the log.*
- **Einkaufswelten: „Meine Fassung als Kopie“ mit alten Links** (2026-12-31; neu `engine/Nuevo5/AdminApi/Emotion/EmotionOldLinks.php`): Links, die heute nicht mehr erlaubt sind, werden in der Kopie geleert und genannt. Die Prüfung der Links bleibt unverändert.
  *Shopping worlds: "My version as a copy" empties and names links that are no longer allowed; the check itself is unchanged.*
- **Fortschritt eines Imports von Einkaufswelten** (2026-12-31; neu `engine/Nuevo5/AdminApi/Runs/OwnedRunProgress.php`, geändert `engine/Nuevo5/AdminApi/Controller/BackgroundRunController.php`): sieht nur noch, wer ihn gestartet hat.
  *The progress of an import of shopping worlds is only visible to the user who started it.*

## CHANGELOG: Behoben
- **Bannerflächen ohne Link** (2026-12-31; `themes/Frontend/Bare/widgets/emotion/components/component_banner.tpl`): sind nicht mehr anklickbar; vorher lud ein Klick die Seite neu.
  *Banner areas without a link are no longer clickable; a click used to reload the page.*

## FEATURELISTE: Backend
| Startseite: Kachel „Gefragt und ausverkauft“ mit den am häufigsten nachgefragten ausverkauften Artikeln (abwählbar, ohne Kundendaten) | fertig (Vorabversion) | Betreiber | 2026-12-31 | [Startseite](docs/handbuch/STICHPUNKTE.md#startseite) |

## HANDBUCH: Betreiberinnen und Betreiber
### Startseite des neuen Backends
- „Gefragt und ausverkauft“: die fünf ausverkauften Artikel, auf die am meisten Kundschaft wartet, aus den Benachrichtigungen „wieder verfügbar“. Der Link führt zur vollständigen Liste. Die Kachel ist zunächst ausgeblendet; „Startseite anpassen“ schaltet sie ein. Sie braucht das Leserecht für Benachrichtigungen.

### Einkaufswelten im neuen Backend
- Hat jemand die Einkaufswelt inzwischen geändert, nennt die Meldung Zeit und Namen. Den Namen siehst du nur, wenn du Benutzer oder das Protokoll sehen darfst, sonst nur die Zeit.
- „Meine Fassung als Kopie“ übernimmt alte Links nicht, die heute nicht mehr erlaubt sind. Die Meldung nennt die Elemente und die Links; trage dort gültige ein.
