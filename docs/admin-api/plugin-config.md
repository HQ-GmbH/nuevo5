# Admin-API: Plugins und Plugin-Konfiguration

Modul `plugin-config` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/plugin-config.yaml`](./openapi/plugin-config.yaml).

## `GET /v1/plugins` – Plugins

Angemeldet, Recht `pluginmanager` / `read` (wie der Plugin-Manager im Ext-JS-Backend). Liste nach dem Listen-Schema mit `name`, `label` (in der Sprache des Benutzers; sortiert wird nach der Grundbezeichnung), `version`, `author`, `source`, `core` (gehört zum Shop), `managed` (verwaltbar; die übrigen braucht der Shop selbst), `active`, `installed`, `updateVersion`, `updateAvailable`, `inSafeMode`, `installedAt`, `updatedAt`, `hasConfig`, `extension`. `extension` ist `null` oder nennt `status`, `sdk`, `servicesLeftOut` (Zahl der Dienste des Plugins, die der Shop weglässt) und `message`, siehe [`plugin-sdk-server.md`](./plugin-sdk-server.md). Installieren, Aktualisieren und Entfernen: [`plugin-management.md`](./plugin-management.md). Suche in Name, Bezeichnung und Hersteller. Standardsortierung `label`.

## `GET /v1/plugins/schema` – Spalten der Plugin-Liste

Angemeldet, Recht `pluginmanager` / `read`. Spalten mit Sortierung, Filtern und Suche (siehe „Listen“).

## `GET /v1/plugins/configurable` – Plugins mit Konfiguration

Angemeldet, Recht `config` / `read` (wie das Laden der Plugin-Konfiguration im Ext-JS-Backend). Installierte Plugins mit einem Konfigurationsformular (`config.xml`): `name`, `label` in der Sprache des Benutzers, `active`. Sortiert nach `label`.

## `GET /v1/plugins/{name}/config` – Konfiguration eines Plugins

Angemeldet, Recht `config` / `read`. Optional `?shopId=` (Standard 1). Antwort:

- `plugin` (`name`, `label`, `description` als reiner Text), `shopId`, `shops` (alle Shops mit `id`, `name`, `default`, `mainId`).
- `fields`: Feldbeschreibungen mit `name`, `type` (`text`, `textarea`, `password`, `html`, `color`, `boolean`, `integer`, `float`, `select`, `date`, `datetime`, `time`, `interval`), `label`, `help` (reiner Text), `required`, `scope` (`shop` oder `global`), `default`, `value` (der für diesen Shop geltende Wert), `inherited` (der Shop hat keinen eigenen Wert), `readOnly` (globales Feld bei einem anderen Shop als 1, oder `forbidden`), `forbidden` (nur wenn `true`: Zugangsdaten, für die dieser Rolle ein Recht fehlt), je nach Typ `maxLength`, `min`, `max`, `options` (`value`, `label`) und `multiple`.
- Datum, Uhrzeit, Intervall (seit 17.12.2026): `date` als `JJJJ-MM-TT`, `datetime` als `JJJJ-MM-TT hh:mm:ss`, `time` als `hh:mm:ss`, `interval` in ganzen Sekunden (0 oder mehr). Gespeichert wird im Format des klassischen Backends (`JJJJ-MM-TTThh:mm:ss` ohne Zeitzone, Uhrzeit auf den 1.1.2008), damit beide Backends und die Plugins dieselben Werte lesen. Nicht lesbare gespeicherte Werte erscheinen als `null`.
- Passwortfelder (Typ `password` oder Option `secret`, siehe [Sicherheit](../plugins/sicherheit.md#geheime-und-versteckte-einstellungen)): `isSet` sagt, ob ein Wert gespeichert ist. `value` ist dann `"********"`, sonst `null`. `multiline: true` steht bei mehrzeiligen Werten. Gespeicherte Passwörter verlassen den Server nicht.
- Versteckte Einstellungen (Option `hidden`) fehlen in der Antwort und lassen sich nicht ändern (`unsupported`).
- Seit 21.12.2026: Die Medienauswahl kommt als `media` (der Wert ist der Pfad der Datei, z. B. `media/image/logo.png`), die Auswahllisten des Ext-JS-Backends für Datensätze des Shops (z. B. `Shopware.apps.Base.store.Category`) als `entity` mit `type` aus [`GET /v1/entities`](./shared-records.md) und `key`, dem gespeicherten Wert. Fehlercodes beim Speichern: `not_found`, `forbidden`, `invalid`, `duplicate`, `too_many`; ein unveränderter gespeicherter Wert bleibt gültig.
- Seit 28.12.2026: Auswahllisten mit festen Werten des Shops, z. B. `Shopware.apps.Base.store.OrderStatus` und `Shopware.apps.Base.store.PaymentStatus`, kommen als `select` mit `options`. Der Wert ist die ID des Status. Mit einem anderen `valueField` als `id` bleibt das Feld in `unsupported`.
- Seit 26.12.2026 kommt jeder Wert in der Form seines Typs, auch wenn er anders gespeichert ist: Ja/Nein immer als `true` oder `false` (alte Plugins speichern `1`, `"0"` oder leer), Zahlen als Zahl, Texte als Text, bei Auswahllisten der Wert der passenden Option (`config.xml` macht aus `<value>200</value>` eine Zahl, die Optionen bleiben Text). Eine gespeicherte Auswahl, die es nicht mehr gibt, bleibt als Option erhalten. Eine unveränderte Antwort lässt sich so zurückschicken; was der Vorgabe entspricht, wird dabei nicht als eigener Wert gespeichert. Achtung bei `null`: Eine leer oder unlesbar gespeicherte Zahl kommt als `null`, und zurückgeschickt entfernt `null` wie immer den eigenen Wert; nur geänderte Felder zu senden vermeidet das.
- Seit 29.12.2026: `groups` nennt die Überschriften des Formulars (`name`, `label`, `help`, `collapsed`), `group` am Feld die Gruppe, zu der es gehört. Sie entstehen aus Schaltflächen ohne Funktion, deren Beschriftung eine Linie enthält (`--- Bestellungen ---`). Diese stehen nicht in `unsupported`. Felder vor der ersten Überschrift haben keine Gruppe.
- `unsupported`: Elemente, die nur das Ext-JS-Backend darstellen kann, mit `name`, `label` und `reason` (`type`: Baum, Schaltfläche oder unbekannter Typ; `extjs`: eigener Ext-JS-Code oder eine unbekannte in Ext JS definierte Auswahlliste). `page` ist der Name der Seite des Plugins, die das Element ersetzt (`replacedSettings` in der [`extension.json`](./plugins.md#6-manifest-resourcesadminextensionjson)), sonst `null`. Werte dieser Elemente werden nicht ausgegeben. Bearbeiten im klassischen Backend (Kompatibilitätsmodus).

## `PUT /v1/plugins/{name}/config` – Konfiguration speichern

Angemeldet, Recht `config` / `update`, mit `X-CSRF-Token` (bei Sitzung). Optional `?shopId=` (Standard 1). Inhalt: `values` mit den Feldern, die sich ändern sollen; nicht genannte Felder bleiben unverändert. `null` entfernt den eigenen Wert des Shops, dann gilt wieder der geerbte Wert bzw. die Vorgabe. Pflichtfelder werden nur für Shop 1 geprüft. `"********"` bei einem Passwortfeld ändert nichts, eine gelesene Antwort lässt sich also zurückschicken. Der Server prüft alle Werte; ist einer ungültig, wird nichts gespeichert (`422`). Verlangt das Plugin für seine Zugangsdaten ein [eigenes Recht](../plugins/sicherheit.md#eigenes-recht-für-zugangsdaten), antwortet der Versuch ohne dieses Recht mit `422` und dem Code `forbidden` am Feld; die Antwort verrät nicht, ob der Wert der gespeicherte ist. Danach wird der zwischengespeicherte Konfigurationsstand des Plugins verworfen. Antwort wie bei `GET`.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -X PUT -H "Authorization: Bearer $NV5_TOKEN" -H "Content-Type: application/json" \
  -d '{"values": {"apiUrl": "https://erp.example.org", "timeout": 30}}' \
  "https://shop.example/admin-api/v1/plugins/MeinPlugin/config?shopId=1"
```

Beim Speichern laufen dieselben Ereignisse wie im klassischen Backend: `Shopware_Controllers_Backend_Config_Before_Save_Config_Element` und `…_After_Save_Config_Element`, je gesendetem Feld ([Ereignisse](../plugins/ereignisse.md#7-einstellungen)).
