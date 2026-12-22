# Löschen von Shops und Risikoregeln

## CHANGELOG: Geändert
- **Verwendete Shops lassen sich auch im klassischen Backend nicht mehr löschen** (2026-12-22; geändert `engine/Shopware/Controllers/Backend/Config.php`, `themes/Backend/ExtJs/backend/config/controller/form.js`, `snippets/backend/config/controller/main.ini`): Bestellungen, Kunden, Sprachshops und Inhalte nur für diesen Shop verhindern es, ebenso ist der Standardshop geschützt. Stattdessen den Shop deaktivieren. Beim Löschen eines unbenutzten Shops verschwinden auch seine Einstellungen, Übersetzungen, Textbausteine und offenen Artikel-Benachrichtigungen, und die betroffenen Caches werden geleert.
  *Shops in use can no longer be deleted in the classic backend either.*
- **Risikoregeln „Lieferland ist nicht“ und „Rechnungsland ist nicht“ mit mehreren Ländern** (2026-12-22; geändert `engine/Shopware/Core/sAdmin.php`): Eine Regel wie `DE|AT` traf bisher immer zu und sperrte die Zahlungsart für alle. Jetzt sperrt sie nur Kundschaft aus anderen Ländern. Das gilt auch für Muster wie `A.`. Vorhandene Regeln mit mehreren Ländern oder Mustern nach dem Update prüfen, die Zahlungsart wird dadurch wieder angeboten.
  *Risk rules "country is not" now work with several countries; before, they blocked everybody.*

## CHANGELOG: Behoben
- **Unbekannte Risikoregeln brechen den Bestellabschluss nicht mehr ab** (2026-12-22; geändert `engine/Shopware/Core/sAdmin.php`): Kennt weder der Shop noch ein aktives Plugin eine Regel, überspringt sie der Shop und schreibt einen Eintrag ins Systemprotokoll. Sie sperrt die Zahlungsart dann nicht.
  *Unknown risk rules are skipped and logged instead of stopping the checkout.*

## HANDBUCH: Betreiberinnen und Betreiber
### Zahlungsarten und Risikomanagement im neuen Backend
<!-- ersetzt -->
- Wo: Menü „Zahlungsarten“ und „Riskmanagement“ unter „Einstellungen“; die klassischen Module erreichst du über den Link oben auf der Seite.
- Länder und Shops: „In allen Ländern“ gilt, solange kein Land ausgewählt ist, bei Shops ebenso. Beim Entfernen der letzten Zuordnung fragt das Backend nach. Soll niemand mehr so zahlen, die Zahlungsart deaktivieren.
- Versandarten: Eine Zahlungsart muss bei mindestens einer aktiven Versandart ausgewählt sein, sonst kann niemand damit bestellen. Die Seite weist darauf hin.
- Passt zu einem Land und Shop gar keine Zahlungsart, bietet der Shop dort alle aktiven an.
- Aufschläge: fester Betrag und Betrag je Lieferland (in den Versandkosten), Prozent vom Warenkorb (eigene Position). Die Versandart kann das unter „Zahlungsart-Aufschlag“ ändern oder abschalten. Ein Minus davor ist ein Nachlass. Die Beträge stehen in der Standardwährung.
- Reihenfolge: „Reihenfolge ändern“ über der Liste, Einträge ziehen oder mit den Pfeilen verschieben.
- E-Rechnung: „E-Rechnung: Zahlungsart (BT-81)“ steht auf der Seite der Zahlungsart unter „Freitextfelder“.
- Risikoregeln: „Zahlungsart sperren, wenn …“. Eine zutreffende Regel genügt; bei zwei Bedingungen in einer Regel müssen beide zutreffen. Beispiel: Rechnung sperren, wenn der Kunde neu ist und der Warenwert mindestens 200 € beträgt.
- Sperren alle Regeln jede Zahlungsart, bietet der Shop trotzdem die Fallback-Zahlungsart der Grundeinstellungen an. Die Seite nennt sie.
- Regeln von Plugins, die das Backend nicht kennt, bleiben wirksam und unverändert. Kennt sie auch der Shop nicht mehr, warnt die Seite: Der Bestellabschluss überspringt sie dann und schreibt einen Eintrag ins Systemprotokoll. Sie sperrt die Zahlungsart also nicht.
- Löschen: nur selbst angelegte Zahlungsarten ohne Bestellungen und Kunden. Mitgelieferte und Zahlungsarten von Plugins deaktivieren.
- Rechte: `payment` mit `read`, `create`, `update`, `delete`; `riskmanagement` mit `read`, `save`, `delete` (Regeln entfernen).

### Shops und Sprachshops
<!-- ersetzt -->
<a id="shops-und-sprachshops"></a>
- Wo: Neues Backend > Einstellungen > Grundeinstellungen > „Shops“ (Vorschau). Das Formular im klassischen Backend bleibt.
- Eigenständiger Shop: eigene Domain oder eigener Pfad, eigenes Design, eigene Kategorien. Sprachshop: gehört zu einem Shop und übernimmt Domain, Design, Währungen und Kundenbereich.
- Neuen Shop anlegen: Er beginnt inaktiv. Erst alles einrichten, dann einschalten.
- Neue Domain: Vor dem Speichern den angebotenen Prüflink öffnen. Erscheint die Anmeldung des Backends ohne Warnung, zeigt die Domain auf diesen Server und das Zertifikat passt.
- Vor Änderungen an Domain, Pfad, Verschlüsselung, weiteren Domains, Hauptshop oder Status zeigt das Backend, was danach gilt, und fragt das Passwort ab.
- Doppelte Adressen lehnt das Backend ab und nennt den anderen Shop.
- Löschen geht nur ohne Bestellungen, Kunden, Widerrufe, Sprachshops und Inhalte, die nur diesem Shop zugeordnet sind, auch im klassischen Backend. Sonst den Shop deaktivieren. Einstellungen, Übersetzungen, Textbausteine und offene Artikel-Benachrichtigungen des Shops werden mitgelöscht. Der Standardshop lässt sich weder löschen noch deaktivieren; zum vorübergehenden Schließen den Wartungsmodus nutzen.
- Nach einer neuen Adresse die SEO-URLs unter „Wartungsläufe“ neu erzeugen.
