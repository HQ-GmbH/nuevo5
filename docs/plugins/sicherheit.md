# Sicherheit

Ein Plugin kann alles, was der Shop kann. Präfix, Rechteprüfung beim Anmelden und Fehlergrenze schützen vor Versehen, nicht vor Absicht. Umso wichtiger ist, dass Dein Code keine Lücke öffnet.

Stand: 25.12.2026, SDK-Version 1.0.

## Vor jeder Veröffentlichung

- **Jede Route nennt ein eigenes Recht.** `sdk.can()` und `rights` in der Oberfläche blenden nur aus. `public` nur für eingehende Webhooks und Daten, die jeder sehen darf.
- **Fremde Daten brauchen fremde Rechte.** Zeigst Du etwas aus einer Bestellung, prüfe zusätzlich das Recht an Bestellungen:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeSizeAdvisor/AssignmentsController.php -->
```php
// What was ordered is data of the order: the right of the plugin alone must not show it
if (!$context->isAllowed('order', 'read')) {
    throw ProblemException::forbidden();
}
```

- **Eingaben prüfen**, auch von angemeldeten Benutzern und signierten Webhooks: Typ, Länge, Grenzen. Fehler als `ProblemException::invalidFields()` ([`SizeTables::read()`](../../plugin-sdk/examples/AcmeSizeAdvisor/SizeTables.php)).
- **SQL nur mit Parametern.** Spalten- und Sortiernamen nur aus einer festen Liste.
- **Ausgaben maskieren:** in Smarty `|escapeHtml`. In Vue kein `v-html` mit fremdem Text.
- **Geheimnisse** nie in `extension.json`, `Resources/admin/`, Logs oder Exporte: Der Ordner ist öffentlich. Anzeigen nur nach `PasswordConfirmation` ([Webhooks](webhooks.md#5-geheimnis)).
- **Personenbezogene Daten:** so wenig wie möglich speichern, nicht ins Log, mit dem Kunden löschen ([Ereignisse](ereignisse.md)).
- **Beim Deinstallieren mit Daten** eigene Tabellen entfernen.

## Was der Browser im Backend verbietet

Skripte, Stile und Anfragen gibt es nur vom eigenen Shop: kein CDN, kein `eval`, keine Vue-Templates als Text. Einen fremden Dienst fragst Du in PHP über eine eigene Route. Erlaube dabei keine Adresse, die der Browser vorgibt.

## Controller im klassischen Backend

Der Shop prüft die Rechte eines Controllers nur, wenn es eine Ressource mit seinem Namen gibt: klein geschrieben, ohne Unterstriche (`AcmeOrders` → `acmeorders`). Fehlt sie, darf jeder angemeldete Backend-Benutzer jede Aktion aufrufen. Auch Regeln aus `initAcl()` wirken dann nicht.

**1. Ressource anlegen.** In nuevo5 nennst Du sie in `Resources/acl.xml` ([Aufbau](../admin-api/plugins.md)). Soll das Plugin auch in Shopware 5 laufen, legst Du sie in `install()` und `update()` an, falls sie noch fehlt, und entfernst sie in `uninstall()` mit `deleteResource('acmeorders')`:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
$acl = $this->container->get('acl');
if (!$acl->hasResourceInDatabase('acmeorders')) {
    $acl->createResource('acmeorders', ['read', 'update'], null, $context->getPlugin()->getId());
}
```

**2. Rechte zuordnen.** Aktionen ohne Regel brauchen `read`:

```php
class Shopware_Controllers_Backend_AcmeOrders extends Shopware_Controllers_Backend_ExtJs
{
    protected function initAcl()
    {
        $this->addAclPermission('save', 'update');
    }
}
```

- **Mehrere Controller, eine Ressource:** in `initAcl()` zusätzlich `$this->setAclResourceName('acme_orders')`, nur in nuevo5. Lege auch diese Ressource an, sonst prüft der Shop nichts.
- **`Shopware_Controllers_Backend_Application`** bringt `create`, `update` und `delete` mit. Gib allen drei eine Regel oder überschreibe die nicht gebrauchten mit einer leeren Methode.
- **Absichtlich für alle Benutzer:** `$this->allowForSignedInUsers(['list'])`, nur in nuevo5.
- **CSRF:** `getWhitelistedCSRFActions()` schaltet für die genannten Aktionen die Prüfung des Tokens ab. Das ersetzt kein Recht. Nenne dort nur Aktionen, die nichts ändern, zum Beispiel einen Download.
- **Rollen** ohne vollen Zugriff bekommen ein neues Recht nicht von selbst. Schreib das in die Hinweise zum Update.

`bin/console nuevo5:extension:check` und das [Migrationstool](../backend/plugin-migration.md) warnen vor Controllern ohne eigenes Recht (Regel `nuevo5-backend-controller-rights`). Die Warnung sperrt nichts. Sie lesen nur den Code und melden deshalb nicht:

- Controller, die selbst prüfen, zum Beispiel mit `_isAllowed('read', 'order')`, mit `setAclResourceName()` und einer vorhandenen Ressource oder über die Rolle des Benutzers,
- Plugins, die Ressourcen mit einem erst zur Laufzeit bekannten Namen, per SQL oder über das Doctrine-Modell anlegen,
- Controller, die nur ihr Ext-JS-Modul ausliefern, und Widgets („Widget“ im Namen), die nur lesen.

## Schreibweisen von Aktionen und Feldern

Adressen gibt es in mehreren Schreibweisen: `getForm`, `getform`, `get-form` und `get_form` rufen dieselbe Methode auf. Seit 25.12.2026 trägt die Anfrage danach immer den Namen der Methode (`getForm`); darauf können sich Subscriber verlassen, die `getActionName()` vergleichen. Ausnahme: Im Shop bleibt eine Schreibweise mit Unterstrich wie `top_seller` erhalten, weil Vorlagen und Cache-Regeln sie verwenden. Die Namen der Ereignisse sind unverändert.

`ModelEntity::fromArray()` ruft Setter ohne Rücksicht auf Groß- und Kleinschreibung auf. Ein `unset($data['ownFilter'])` davor übersieht deshalb `OwnFilter`. Vereinheitliche die Feldnamen zuerst:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
$data = \Nuevo5\Components\Model\FieldNames::canonical($model, $data);
unset($data['approved']);
$model->fromArray($data);
```

Controller auf Basis von `Shopware_Controllers_Backend_Application` und die Ressourcen der REST-API machen das selbst. In `save($data)` heißen die Felder deshalb wie die Eigenschaften des Models, auch wenn die Anfrage sie anders schreibt (`articleID` wird zu `articleId`).

## Geheime und versteckte Einstellungen

Kennzeichne Zugangsdaten in der `config.xml`, mit dem Typ `password` oder der Option `secret` (für `text` und `textarea`):

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```xml
<element type="password">
    <name>apiKey</name>
    <label lang="de">API-Schlüssel</label>
</element>
<element type="textarea">
    <name>privateKey</name>
    <label lang="de">Privater Schlüssel</label>
    <options><secret>true</secret></options>
</element>
```

- Beide Backends und die Admin-API zeigen dann nur `********`. Wird das zurückgeschickt, bleibt der gespeicherte Wert.
- `<hidden>true</hidden>` blendet eine Einstellung aus. Ihr Wert steht in keinem Backend und keiner Antwort; das Formular ändert ihn nicht.
- Dein Code liest beides wie bisher.
- Änderungen meldet der Shop in beiden Backends und der Admin-API mit [denselben Ereignissen](ereignisse.md#7-einstellungen).

### Eigenes Recht für Zugangsdaten

Einstellungen ändern darf, wer `config` / `update` hat. Sollen Zugangsdaten mehr verlangen, steht das in der [`extension.json`](../admin-api/plugins.md#6-manifest-resourcesadminextensionjson):

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```json
{
  "sdk": "1.0",
  "prefix": "acme-payment",
  "credentialRights": [["acme_payment", "credentials"]],
  "credentialSettings": ["publicKey"]
}
```

- `credentialRights` gilt für alle geheimen Einstellungen des Plugins. Eines der Rechte genügt. Lege sie in der [`acl.xml`](../admin-api/plugins.md#7-rechte-resourcesaclxml) an.
- `credentialSettings` nennt weitere Einstellungen, die dasselbe Recht brauchen, zum Beispiel einen öffentlichen Schlüssel oder die Adresse der Schnittstelle. Nur zusammen mit `credentialRights`. Die Namen müssen genau stimmen, auch Groß- und Kleinschreibung; `nuevo5:extension:check` warnt bei unbekannten.
- Der Shop prüft das in beiden Backends und in der Admin-API, auch wenn das Plugin ausgeschaltet ist. Die REST-API speichert keine Einstellungen. Dein Plugin braucht dafür keinen Code; ein eigener Controller, der Einstellungen speichert, prüft weiterhin selbst.
- Fehlt das Recht, sind die Felder nur lesbar. Der Versuch, sie zu ändern, speichert nichts vom ganzen Formular (Admin-API: `422` mit `forbidden`). `********` ist keine Änderung.
- Rollen mit vollem Zugriff dürfen immer ändern. Konsolenbefehle prüfen nichts.
- Ist die Angabe oder die ganze Datei fehlerhaft, dürfen nur Rollen mit vollem Zugriff ändern. Das gilt auch, wenn es das Recht nicht gibt; `nuevo5:extension:check` warnt dann.
- Ohne die Angabe bleibt alles wie bisher.
- **Plugins mit `Bootstrap.php`** legen die Datei an dieselbe Stelle: `<Ordner des Plugins>/Resources/admin/extension.json`. Der Shop liest daraus nur `credentialRights`, `credentialSettings`, `encryptSettings` und `storesSecrets`; eine Oberfläche im neuen Backend bekommen sie damit nicht. Auch hier sind `sdk` und `prefix` Pflicht.

### Verschlüsselt speichern

Mit `"encryptSettings": true` in der [`extension.json`](../admin-api/plugins.md#6-manifest-resourcesadminextensionjson) speichert der Shop die geheimen Einstellungen Deines Plugins verschlüsselt. Ohne diese Angabe bleiben sie im Klartext.

- **Voraussetzung:** Dein Plugin liest und schreibt sie nur über die Dienste des Shops: `config_reader`, `cached_config_reader`, `config_writer`, `Shopware()->Config()`, `savePluginConfig()` oder die Models. Mit eigenem SQL auf `s_core_config_values` bekommst Du einen Text, der mit `nuevo5-secret:` beginnt.
- Vorhandene Werte verschlüsselt der Shop beim nächsten Speichern, beim nächsten Update oder mit `nuevo5:secrets:encrypt`.
- Fehlt der Schlüssel des Shops, ist der Wert `null`. Behandle das wie eine fehlende Einstellung.
- Nimmst Du die Angabe zurück, bleiben verschlüsselte Werte lesbar.
- Eigene Tabellen verschlüsselt der Shop nicht von selbst: [Geheimnisse in eigenen Tabellen](geheimnisse.md).

Für Betreiber: [Gespeicherte Kennwörter](../handbuch/gespeicherte-kennwoerter.md).

## Angemeldeter Benutzer

`Shopware()->Container()->get('auth')->getIdentity()` liefert wie bisher die Felder aus `s_core_auth`, dazu `role` und `locale`. Nicht mehr in der Sitzung stehen `password`, `encoder`, `apiKey` und Spalten von Plugins, deren Name auf Anmeldedaten hinweist (zum Beispiel `totp_secret`). Der Zugriff darauf geht weiter und liest den aktuellen Wert aus der Datenbank. `get_object_vars()` und `json_encode()` enthalten sie nicht. Schreibt Dein Plugin ein eigenes Objekt in die Anmeldung (Single Sign-on), fehlen darin ab dann dieselben Spalten; eigene zusätzliche Felder bleiben.
