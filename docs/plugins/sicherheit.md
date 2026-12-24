# Sicherheit

Ein Plugin kann alles, was der Shop kann. Präfix, Rechteprüfung beim Anmelden und Fehlergrenze schützen vor Versehen, nicht vor Absicht. Umso wichtiger ist, dass Dein Code keine Lücke öffnet.

Stand: 24.12.2026, SDK-Version 1.0.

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
