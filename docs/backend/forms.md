# Formulare

Modul `forms` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/forms.md`](../admin-api/forms.md).

Seiten: `/forms` (Liste mit Suche, Filtern, Export, Mehrfachlöschen), `/forms/new`, `/forms/{id}`. Der Menüeintrag „Formulare“ öffnet die neue Seite, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar. Der Code liegt in `engine/Nuevo5/AdminApi/ShopForm/`, weil `AdminApi/Form` die gemeinsamen Bausteine für Eingaben enthält.

## Vergleich mit dem Ext-JS-Modul

- Alle Angaben sind vorhanden: Name, Aktiv, Empfänger, Betreff, Text der E-Mail, Text über dem Formular und nach dem Absenden, Shops, Suchmaschinenangaben, Freitextfelder, Übersetzung von Formular und Feldern, Link zum Formular, Kopieren, Löschen einzeln und mehrfach, Felder anlegen, ändern, löschen und sortieren.
- Neu: Vorschau je Shop mit Übersetzungen und Bestätigungsseite, Vorschau der E-Mail, Platzhalter per Klick, Startvorlage, Hinweis auf Links vor dem Löschen und Deaktivieren, Export, Schutz gegen gleichzeitiges Bearbeiten.
- Felder lassen sich per Schaltfläche und Tastatur sortieren, nicht nur durch Ziehen.
- Statt Semikolons gibt es eigene Eingaben für mehrere Antworten und für zwei Felder nebeneinander. Den technischen Namen bildet die Oberfläche aus der Bezeichnung; unter „Erweitert“ lässt er sich ändern.
- Feldtypen: zusätzlich „Eine Antwort zum Ankreuzen“ (`radio`) und „Datum“ (`date`), die der Shop schon kannte. Das Datum zeigte der Shop bisher nicht an, jetzt mit dem Datumsfeld des Browsers; unmögliche Daten lehnt er ab. Nicht angeboten wird `file`, weil der Shop die Datei nicht mitsendet; gespeicherte Felder dieser und fremder Typen bleiben, wie sie sind.
- Eine Kopie bekommt die Übersetzungen von Formular, Feldern und Freitextfeldern; nur den Namen nicht. Löschen entfernt die Übersetzungen der Felder.
- Die SEO-URL entsteht beim Speichern, sobald das Formular aktiv ist. Inaktive Formulare bekommen keine, auch nicht beim Neuaufbau aller SEO-URLs; sonst nähme ein neues Formular einem aktiven mit gleichem Namen die Adresse weg.

## E-Mail und Platzhalter

Der Shop verarbeitet die E-Mail eines Formulars nicht mit Smarty. `Shopware_Controllers_Frontend_Forms::replaceVariables()` ersetzt nur `{sVars.<Name>}`, `{sIP}`, `{sDateTime}` und `{sShopname}` und entfernt danach HTML. Die Smarty-Prüfung der E-Mail-Vorlagen ließe deshalb `{if}` durch, das hier als Text in der E-Mail steht, und meldete die Platzhalter als Fehler. `Placeholders` prüft stattdessen genau das, was der Shop tut, und liefert Zeile, Fundstelle und Vorschlag. Die Funde sind Hinweise und verhindern das Speichern nicht.

Bekommt ein Feld einen neuen Namen, passt die Oberfläche auf Wunsch (Vorgabe: ja) die Platzhalter in der E-Mail und ihren Übersetzungen an.

Die Antwortadresse der E-Mail ist die Eingabe im letzten Feld vom Typ E-Mail. Ohne ein solches Feld antwortet der Betreiber an die eigene Absenderadresse; die Oberfläche weist darauf hin.

## Feldnamen

Name, Klassen und Vorgabe eines Feldes werden im Shop zu Attributen des Eingabefeldes. Die Admin-API nimmt deshalb nur Namen und Klassen aus Buchstaben, Ziffern, `-` und `_` an und Vorgaben ohne `<`, `>` und `"`. Bezeichnung und Hinweis dürfen HTML enthalten, z. B. den Link zur Datenschutzerklärung; die Fehlermeldung zeigt der Shop am Feld als Text. Gespeicherte Werte bleiben gültig, bis jemand sie ändert.

Zwei Namen haben im Shop eine Bedeutung: `sordernumber` füllt der Shop mit dem Artikel, `inquiry` mit dem Text zur Anfrage, wenn das Formular von der Artikelseite oder aus dem Warenkorb kommt.

## Verwendungen

`FormUsages` sucht Links auf das Formular (`sFid`) mit derselben Suche wie bei den Shopseiten (`Nuevo5\AdminApi\Usage\LinkSearch`) in Textbausteinen, Shopseiten, Kategorien, Blog, anderen Formularen, E-Mail-Vorlagen, Einkaufswelten samt Übersetzungen, Bannern, Herstellern, Zahlungs- und Versandarten, Einstellungen und Übersetzungen, dazu die SEO-URL in den Links von Shopseiten und Einstellungen. Außerdem zählt die Einstellung „Anfrageformular“ (`inquiryid`) mit dem Wert, der je Shop gilt. Nicht durchsucht werden Artikelbeschreibungen, Freitextfelder und Vorlagen des Themes.

## Vorschau

`FormPreview` baut die Seite nach `themes/Frontend/Bare/frontend/forms`; Eingabefelder und Bezeichnungen erzeugt der Controller des Shops selbst (`FormElements`). Ist das Theme des Shops kompiliert, lädt die Vorschau sein Stylesheet, sonst ein einfaches eigenes. Captcha und Datenschutzhinweis hängen von den Einstellungen ab und fehlen, ebenso Änderungen eines Themes oder Plugins an der Vorlage. Der Shop wird nicht registriert und keine E-Mail gesendet.
