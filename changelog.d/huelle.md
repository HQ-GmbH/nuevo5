# Rahmen des neuen Backends

## CHANGELOG: Hinzugefügt
- **Persönliche Einstellungen im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/UserSettings/`, `engine/Nuevo5/AdminApi/Controller/UserSettingsController.php`, `admin-app/src/stores/userSettings.ts`, `docs/backend/user-settings.md`): Darstellung, Favoriten, Spalten und Ansichten von Listen liegen je Benutzer auf dem Server (`GET` und `PUT /v1/user-settings/{name}`, Tabelle `s_core_auth_config`). Bisherige Werte aus dem Browser werden einmal übernommen.
  *New backend: personal settings (theme, favourites, columns and saved views) are stored on the server for each user.*
- **Ansichten für Listen** (2026-12-22; neu `admin-app/src/listViews.ts`, `admin-app/src/components/SaveViewDialog.vue`; geändert `admin-app/src/components/ResourceList.vue`): Filter, Spalten und Sortierung unter einem Namen speichern und unter „Heute“ als Favorit zeigen.
  *New backend: save the filters, columns and sorting of a list as a view.*

## CHANGELOG: Geändert
- **Neuer Rahmen des neuen Backends** (2026-12-22; `admin-app/src/layouts/ShellLayout.vue`, `admin-app/src/navigation.ts`, `admin-app/src/theme.ts`, neu `admin-app/src/components/shell/`, `docs/backend/shell.md`, alle `admin-app/src/features/*/module.ts`): Hauptmenü mit eigenen Bereichen für Bestellungen und Auswertungen, Suche über alle Seiten (Strg+K), offene Vorgänge als Reiter, helle und dunkle Darstellung, Ansicht für Tablet und Handy, Seiten für fehlende Rechte und unbekannte Adressen, Tastenkürzel des klassischen Backends. Adressen der Seiten und klassische Module im eingebetteten Rahmen bleiben unverändert.
  *New backend: new frame with a regrouped main menu, search, open records, dark mode and layouts for tablets and phones. Addresses do not change.*
- **Listen, Detailseiten und Rückfragen einheitlich** (2026-12-22; `admin-app/src/components/ResourceList.vue`, `PageHeader.vue`, `ConfirmDialog.vue`, `admin-app/src/composables/useUnsavedChanges.ts` und die Seiten unter `admin-app/src/features/`): Filter als Chips, Karten statt Tabellen auf dem Handy, stehender Seitenkopf mit Hinweis auf ungespeicherte Änderungen, durchgehend richtige Überschriftenebenen.
  *New backend: lists, record pages, questions and headings follow one pattern.*
- **Suchindex** (2026-12-22; `admin-app/src/features/search-settings/components/SearchIndexCard.vue`): Der Neuaufbau startet nur noch unter „Wartungsläufe“.
  *The search index is rebuilt from the maintenance runs only.*

## CHANGELOG: Behoben
- **Persönliche Einstellungen gelöschter Benutzer** (2026-12-22; `engine/Shopware/Controllers/Backend/UserManager.php`): Beim Löschen eines Benutzers im klassischen Backend blieben seine Zeilen in `s_core_auth_config` stehen.
  *Deleting a user in the classic backend now also removes their personal settings.*

## FEATURELISTE: Backend
| Rahmen des neuen Backends: Hauptmenü nach Aufgaben, Suche über alle Seiten, offene Vorgänge, helle und dunkle Darstellung, Handy und Tablet | in Arbeit | Betreiber | 2026-12-22 | [Oberfläche](docs/handbuch/STICHPUNKTE.md#backend-oberflaeche) |
| Persönliche Einstellungen je Benutzer: Favoriten, Spalten, gespeicherte Ansichten | in Arbeit | Betreiber | 2026-12-22 | [Oberfläche](docs/handbuch/STICHPUNKTE.md#backend-oberflaeche) |

## HANDBUCH: Betreiberinnen und Betreiber
### Oberfläche des neuen Backends
<a id="backend-oberflaeche"></a>

- Hauptmenü: Heute, Bestellungen, Artikel, Kunden, Inhalte, Marketing, Auswertungen, Einstellungen. Du siehst nur, was Deine Rolle darf. Unter jedem Eintrag steht, wozu er da ist und wo er bisher war; „Erklärungen anzeigen“ schaltet diese Zeilen ab.
- Wo etwas geblieben ist: [Umstiegsanleitung, Abschnitt 11](umstieg-von-shopware-5.md#11-neues-backend-wo-alles-steht).
- Suche: Strg+K öffnet sie von überall. Bisherige Namen wie „Riskmanagement“ funktionieren.
- Heute: Startseite und Deine Favoriten, auch gespeicherte Ansichten. „Favoriten auswählen“ ändert die Auswahl.
- Offene Vorgänge: Geöffnete Bestellungen, Artikel und Kunden bleiben als Reiter unter der Kopfzeile, bis Du sie schließt oder Dich abmeldest. Ungespeicherte Eingaben merkt sich der Reiter nicht; das Backend fragt vorher nach.
- Konto (Knopf mit Deinen Initialen): Profil, Sprache, Darstellung (System, Hell, Dunkel), Abmelden.
- Listen: „Filter“ öffnen, dann „Ansicht speichern“. Ansichten, Spalten und Darstellung gehören zu Deinem Konto und gelten in jedem Browser. Suchbegriffe speichert eine Ansicht nur, wenn Du das ankreuzt.
- Handy: unten die wichtigsten Bereiche und „Menü“ für alles. Listen erscheinen als Karten.
- Plugins: Ihre Einträge stehen dort, wo ihr bisheriger Oberpunkt steht. Plugins mit eigenem Hauptpunkt folgen nach „Einstellungen“, ab drei gemeinsam unter „Weitere“.
- Tastenkürzel: Die bisherigen (Strg+Alt+Buchstabe) gelten weiter. Übersicht: „Hilfe“ > „Tastenkürzel“ oder Strg+Alt+H.

### Suche, Filter und Sortierungen
- Den Suchindex baust Du unter „Einstellungen“ > „Wartungsläufe“ neu auf. Die Seite „Suche“ zeigt, von wann er ist.

### Gutscheine im neuen Backend
- Individuelle Codes stehen im eigenen Reiter „Codes“ des Gutscheins.

## HANDBUCH: Entwicklung und Betrieb
### Neues Backend
- Menü, Suche und Rahmen erweitern: `docs/backend/shell.md`. Module nennen ihren Platz im Hauptmenü in `module.ts` (`navPages`); Einträge in `s_core_menu` bleiben, wie sie sind.
- Persönliche Einstellungen eines Moduls: `docs/backend/user-settings.md`. Sie liegen in `s_core_auth_config` unter Namen mit `nuevo5.`.
