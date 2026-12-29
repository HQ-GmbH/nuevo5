# Plugin-Konfiguration

## CHANGELOG: Geändert
- **Plugin-Konfiguration mit Überschriften** (2026-12-29; `engine/Nuevo5/AdminApi/Form/ConfigFieldMapper.php`, `engine/Nuevo5/AdminApi/Controller/PluginConfigController.php`, `admin-app/src/features/plugins/PluginConfigView.vue`): Trennzeilen eines Plugins wie „--- Zugangsdaten ---“ sind im neuen Backend jetzt Überschriften, die Felder darunter lassen sich ein- und ausklappen. Bisher fehlten sie, und gleichnamige Felder waren nicht zu unterscheiden. Bei mehr als vier Gruppen sind nur die erste und die mit Pflichtfeldern oder eigenen Werten offen.
  *Plugin configuration: separator buttons of plugins are now headings of collapsible groups.*

## HANDBUCH: Entwicklung und Betrieb
### Überschriften in der Plugin-Konfiguration
- Eine `config.xml` kennt keine Überschriften. Plugins behelfen sich mit einem Element vom Typ `button` ohne Funktion, dessen Beschriftung eine Linie enthält, z. B. `--- Zugangsdaten ---`. Das neue Backend macht daraus eine Gruppe mit allen Feldern bis zur nächsten Überschrift.
- Erkannt werden mindestens zwei Linienzeichen (`-`, `–`, `—`, `=`, `_`, `*`, `#`, `~`) vor und hinter dem Text. Eine Linie ohne Text wird weggelassen.
- Bis zu vier Gruppen sind alle offen. Bei mehr sind nur die erste und die offen, die ein Pflichtfeld oder einen eigenen Wert des Shops enthalten.
- Schaltflächen mit eigener Funktion gibt es weiter nur im klassischen Backend.
