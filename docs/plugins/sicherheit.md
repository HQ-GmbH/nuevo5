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

## Angemeldeter Benutzer

`Shopware()->Container()->get('auth')->getIdentity()` liefert wie bisher die Felder aus `s_core_auth`, dazu `role` und `locale`. Nicht mehr in der Sitzung stehen `password`, `encoder`, `apiKey` und Spalten von Plugins, deren Name auf Anmeldedaten hinweist (zum Beispiel `totp_secret`). Der Zugriff darauf geht weiter und liest den aktuellen Wert aus der Datenbank. `get_object_vars()` und `json_encode()` enthalten sie nicht. Schreibt Dein Plugin ein eigenes Objekt in die Anmeldung (Single Sign-on), fehlen darin ab dann dieselben Spalten; eigene zusätzliche Felder bleiben.
