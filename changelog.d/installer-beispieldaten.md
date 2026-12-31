# Beispielangaben, Beispieldaten und Updates von Hand

## CHANGELOG: Hinzugefügt
- **Installer: Beispielangaben auf Wunsch** (2026-12-31; neu `recovery/install/src/Service/ExampleValues.php`, `recovery/install/assets/javascript/example-values.js`, geändert `recovery/install/templates/configuration.php`, `recovery/install/src/Command/InstallCommand.php`, `recovery/install/data/lang/`): Die Felder bleiben leer. Für Testshops füllt das Häkchen „Beispielangaben eintragen“ leere Felder mit Beispielen, auf der Konsole die Option `--example-values`. Ein Passwort trägt der Installer nie ein.
  *Installer: example details for test shops on request (checkbox in the browser, `--example-values` on the console); never for the password.*

## HANDBUCH: Betreiberinnen und Betreiber
### Vorgaben für neue Shops
- Beispielangaben nur für Testshops: Häkchen „Beispielangaben eintragen“ in den Grundeinstellungen des Installers, auf der Konsole `--example-values`. Beides füllt nur, was leer ist, mit Adressen der reservierten Domain `example.com`; dort kommt keine E-Mail an. Das Passwort musst du immer selbst festlegen.
