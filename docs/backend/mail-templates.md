# E-Mail-Vorlagen

Modul `mail-templates` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/mail-templates.md`](../admin-api/mail-templates.md).

Seiten: `/mail-templates` (Liste nach Gruppen) und `/mail-templates/{id}`. Der Menüeintrag „E-Mail-Vorlagen“ öffnet die neue Seite, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Vergleich mit dem Ext-JS-Modul

- Alle Funktionen sind vorhanden: Gruppen für Bestellstatus, Zahlungsstatus, System, Belege und eigene Vorlagen, Anlegen, Duplizieren, Löschen, Absender, Betreff, Text und HTML, Variablen, Vorschau, Testmail, Anhänge je Shop, Freitextfelder, Übersetzung.
- Die Vorschau ist der Standard, der Quelltext ein zweiter Reiter. Technische Namen wie `sORDER` haben eine verständliche Bezeichnung und eine Erklärung, wann der Shop die Mail verschickt.
- Vorschau und Testmail zeigen den Stand im Formular, auch vor dem Speichern, für jeden Shop, auch vor dessen Freischaltung, mit dessen Übersetzung, Einstellungen und Theme.
- Die Testmail ging an die Adresse des Shops; jetzt muss die Adresse eingegeben werden.
- Duplizieren geht auch bei Vorlagen des Shops. Die Kopie enthält Anhänge, Übersetzungen und Freitextfelder.
- Löschen prüft auf dem Server, ob ein Cronjob die Vorlage nutzt (`s_crontab.inform_template`), und entfernt die Übersetzungen mit.
- Beim Umbenennen einer eigenen Vorlage übernehmen Cronjobs, die sie nutzen, den neuen Namen.
- Ein Anhang, der für einen Shop gilt, kann wieder für alle Shops gelten.
- Fehler in Smarty-Texten fallen beim Speichern auf, mit Feld und Zeile. Nach einer Rückfrage lassen sie sich trotzdem speichern, z. B. für Funktionen eines Plugins, das gerade nicht aktiv ist. Übersetzungen prüft der gemeinsame Dialog nicht; nach dem Speichern zeigt die Vorschau deshalb den übersetzten Shop und meldet Fehler dort.

## Erfundene Daten

`s_core_config_mails.context` kann Angaben aus einer verschickten Mail enthalten. Die Admin-API gibt sie nie aus. `MailTemplate\MailSampleData` verwendet davon nur den Aufbau: welche Variablen es gibt, nicht ihren Inhalt. So sind auch Variablen von Plugins bekannt. Für die Vorlagen des Shops sind passende Werte hinterlegt, z. B. eine Bestellung mit zwei Positionen; alle anderen Werte entstehen nach dem Namen der Variable. Eine Kopie speichert die erfundenen Daten, nicht die des Originals.

Neue Vorlagen des Kerns brauchen einen Eintrag in `MailSampleData::known()`; `MailTemplateApiTest::testPreviewOfAllTemplates` prüft, dass jede Vorlage der Installation eine Vorschau hat.

## Erstellen der Mail

`MailTemplate\MailTemplateRenderer` benutzt `Shopware_Components_TemplateMail::createMail()`, damit Ereignisse, Theme, Übersetzung und Rückfall auf den übergeordneten Shop wie im Shop wirken. Die Vorlage ist dabei eine Kopie, die Doctrine nicht kennt: Der Kern schreibt sonst die Daten jeder Mail in die Vorlage. Plugins können über `TemplateMail_CreateMail_MailContext` weiterhin eigene Werte ergänzen; sie sollten dafür keine Kundendaten nehmen, wenn die Mail keine Bestellung enthält.

Vorschau, Testmail, die Prüfung beim Speichern, das klassische Modul und der Versand verwenden dieselben Regeln, siehe [Erlaubte Befehle](#erlaubte-befehle). Die Vorschau (`MailTemplate\MailPreviewEngine`, auch im klassischen Modul) führt Texte aus, die noch niemand gespeichert hat. Einstellungen des Shops zeigt sie deshalb nur, wenn sie in Mails gehören (`MailPreviewSettings::VISIBLE`); alle anderen erscheinen als `[Name]`. Die Prüfung beim Speichern führt nichts aus.

Die Vorschau im Browser steht in einem Rahmen ohne Skripte, Formulare und Links (`SandboxPreview`).

## Angaben von Kunden

Der HTML-Teil gibt Namen, Anschriften, Kommentare und Artikelnamen mit `|escape` aus, der Textteil ohne. In den mitgelieferten Vorlagen ist das so, auch nach einem Update (Migration 3251). Vorlagen und Übersetzungen, deren HTML-Teil geändert wurde, bleiben unverändert; die Systemprüfung „Kundendaten in E-Mail-Vorlagen“ (`mail-template-values`) nennt sie.

```smarty
Hallo {$sUser.billing_firstname|escape} {$sUser.billing_lastname|escape},
```

`escape` steht als letzter Modifier, z. B. `{$sUser.salutation|salutation|escape}`. Nicht ergänzen bei Beträgen mit `currency` und bei Texten, die HTML enthalten dürfen, z. B. der Beschreibung der Zahlungsart.

## Erlaubte Befehle

E-Mail-Vorlagen laufen mit der Sicherheitsrichtlinie des Shops (`template_security` in `config.php`) und zusätzlichen Regeln: `Nuevo5\Components\Mail\MailTemplateEngine`, eingesetzt von `Shopware_Components_StringCompiler`. Alle mitgelieferten Vorlagen ergeben denselben Text wie zuvor.

| Erlaubt | Nicht erlaubt |
|---|---|
| Variablen, `{if}`, `{foreach}`, `{block}`, `{extends}`, `{include}`, `{config}`, `{s}`, `{url}`, `$smarty.now` | `{action}`, `{fetch}`, `{fetchContent}`, `{html_image}`, `{config_load}`, `{debug}`, `{compileLess}`, `{compileJavascript}`, `{include_php}`, `{insert}`, `{php}` |
| PHP-Funktionen der Liste `smarty_functions.php` und eigene in `template_security`, als Funktion und als Modifier | davon alle, die andere Funktionen aufrufen (z. B. `array_map`, `array_filter`, `usort`), sowie `constant`, `filter_var`, `print_r`, `var_dump`, `unserialize`, `parse_str`, `php_strip_whitespace` und ähnliche |
| Konstanten, die Schalter für Funktionen sind, z. B. `ENT_QUOTES`, `JSON_PRETTY_PRINT`, `DATE_ATOM` | alle anderen Konstanten, `$smarty.const`, `$smarty.server`, `$smarty.get`, `$smarty.session` und die übrigen globalen Werte |
| `DateTime` und Klassen, die ein Plugin mit `registerClass()` anmeldet | andere statische Klassen |
| Funktionen, Modifier und Blöcke, die ein Plugin mit `registerPlugin()` anmeldet oder in einem Plugin-Ordner von Smarty ablegt | |

**Was passiert bei einem gesperrten Befehl?** Der Shop erstellt die Mail nicht. Er schreibt Vorlage, Feld, Befehl und Zeile ins Log des Kerns (`var/log/core_*.log`) und wirft `Nuevo5\Components\Mail\BlockedMailCommandException` (eine `Enlight_Exception`, wie bisher bei einem Schreibfehler). Eine leere Mail geht nie hinaus. Bestellung (`sORDER`) und Registrierung (`sREGISTERCONFIRMATION`) laufen ohne die Mail weiter. Wo der Vorgang die Mail braucht, bricht er ab wie bisher bei einem Schreibfehler, z. B. die Registrierung mit Bestätigungslink (`sOPTINREGISTER`), das Zurücksetzen des Passworts oder die Meldung über fehlende Seriennummern (`sNOSERIALS`) während einer Bestellung. Nach einem Update deshalb zuerst die Systemprüfung starten. Vorschau, Testmail und Speichern melden den Befehl im Backend.

**Vorlagen von Plugins prüfen:** Die Systemprüfung „Befehle in E-Mail-Vorlagen“ (`mail-template-commands`) prüft alle gespeicherten Vorlagen, ihre Übersetzungen und die Texte für Kopf und Fuß, jede Nacht und auf Wunsch. Nicht enthalten: Dateien, die eine Vorlage mit `{include}` einbindet, und weitere gesperrte Befehle nach dem ersten einer Vorlage oder nach einem Schreibfehler. Sie erscheinen, sobald der erste behoben ist.

**Ausnahmen** für einen Shop stehen in `config.php`. Sie gelten nur für E-Mail-Vorlagen, auch in der Vorschau. Wer Vorlagen ändern darf, kann die freigegebenen Befehle dann benutzen; Funktionen, die andere Funktionen aufrufen, sollten deshalb gesperrt bleiben.

```php
'template_security' => [
    'mail_functions' => ['print_r'],
    'mail_static_classes' => ['MeinPlugin\\Text'],
    'mail_constants' => ['PHP_VERSION'],
],
```

**Einstellungen des Shops:** `{config name=…}` und `$sConfig` geben Einstellungen aus, die im Backend als Passwort oder Schlüssel geführt werden, leer aus. Braucht eine Vorlage eine davon, steht ihr Name in `config.php`: `'template_security' => ['mail_settings' => ['meineEinstellung']]`.

<a id="weitere-texte"></a>
**Weitere Texte mit denselben Regeln:** Newsletter samt ihren Vorlagen, Textbausteine und Stile der Belege, Kopf, Inhalt und Fuß der Produktexporte sowie die Vorlagen für SEO-Adressen (`Nuevo5\Components\Template\StoredTemplates`). Die Ausnahmen in `config.php` gelten auch dort. Ein gesperrter Befehl beendet den Vorgang mit einer Meldung, die ihn nennt. Die Vorlagendateien des Themes, auch die der Belege, sind nicht betroffen. Plugins, die solche Texte selbst ausführen, können `StoredTemplates::fetch($template, $text, $daten)` verwenden. Die Systemprüfung „Befehle in Dokumenten, Newslettern und Exporten“ (`stored-template-commands`) nennt jeden Eintrag mit einem gesperrten Befehl.

Plugins brauchen keine Ausnahme: Sie melden an, was ihre Vorlagen brauchen, z. B. im Ereignis `TemplateMail_CreateMail_MailContext`.

```php
Shopware()->Container()->get('template')->registerPlugin('modifier', 'mein_format', [$this, 'format']);
```

## Texte auf Shopseiten

Auch Texte, die der Shop innerhalb einer Seite als Vorlage ausführt, folgen diesen Regeln (`Nuevo5\Components\Template\StorefrontTexts`):

| Text | Wo er läuft |
|---|---|
| alles, was eine Vorlage mit `{include file="string:…"}`, `{include file="snippet:string:…"}` oder `{eval}` ausführt: Hinweis zum Land, Zusatzbeschreibung der Zahlungsart, Code-Element der Einkaufswelten, Einstellung `mainFeatures`; ebenso in eigenen Themes und Vorlagen von Plugins | Bestellabschluss, Registrierung, Warenkorb, Einkaufswelten |
| Textbausteine, auch die für Meldungen von Formularen | überall |
| Shopseiten, deren Vorlage mit `string:` beginnt | Shopseite |

Beschreibungen von Versandarten, HTML-Elemente, Inhalte von Shopseiten und Kategorietexte führt der Shop nicht aus, er gibt sie nur aus. Den Hinweis zum Land führt das mitgelieferte Theme beim Prüfen, ob er leer ist, und beim Anzeigen aus.

**Was passiert bei einem gesperrten Befehl?** Die Seite erscheint ohne ihn. Aus einer gesperrten Bedingung wird eine, die nicht zutrifft, damit der übrige Text vollständig bleibt. Lässt sich ein einzelner Befehl nicht herauslösen, erscheint der Text ganz ohne Befehle. Das Log des Kerns nennt Befehl, Zeile und Anfang des Textes, einmal bis zum nächsten Leeren des Caches. Die Systemprüfung „Befehle in Texten der Shopseiten“ (`page-text-commands`) nennt jede Stelle. Textbausteine lehnt das neue Backend beim Speichern und beim Import mit `blocked` ab. Dateien, die ein Text mit `{include}` einbindet, laufen mit den Rechten des Themes. Schreibfehler verhalten sich wie bisher; ein Befehl in einem Textbaustein, dessen Anführungszeichen nicht geschlossen sind, erscheint als Text. Der Text, der als Vorgabe in einer Vorlagendatei steht, ist nicht betroffen.

**Ausnahmen** in `config.php`, zusätzlich zu denen für E-Mail-Vorlagen, die hier ebenso gelten. Danach den Template-Cache leeren.

```php
'template_security' => [
    // Befehle, die nur in Texten auf Shopseiten erlaubt sind
    'storefront_tags' => ['action'],
    // false: keine eigenen Regeln für diese Texte
    'storefront_rules' => true,
],
```

Führt ein Plugin mit PHP einen Text selbst aus (`$view->fetch('string:…')`), gelten die Regeln dort nicht. Es sollte `StorefrontTexts::fetch($template, $text, $daten)` verwenden.

## Testmail

`MailTemplate\MailTestSender` begrenzt auf 20 Testmails je Benutzer und Stunde. Gezählt werden die Einträge im Log des Backends (`s_core_log`), unter einer Sperre und vor dem Versand, also auch Fehlversuche. Der Empfänger steht nicht im Log. Die Mail trägt `[Test]` im Betreff und fehlt im Mail-Log, das für Mails an Kundinnen und Kunden gedacht ist. In Tests ersetzt `MailTestSender::$transport` den Mailserver.

## Speichern

`changed` ist eine Prüfsumme über Texte und Freitextfelder, denn die Tabelle hat keine Änderungszeit. Eine Mail, die der Shop zwischendurch verschickt, ändert sie nicht. Name, Art und Status von Vorlagen des Shops sind nicht änderbar: Der Shop findet sie über den Namen.

Die Tabelle verwendet den Zeichensatz `utf8` von MySQL. Emojis würden darin ohne Fehlermeldung zu Fragezeichen, deshalb lehnt die API sie mit `characters` ab. In HTML gehen sie als Zeichencode. Nach einer Umstellung der Tabelle auf `utf8mb4` entfällt die Prüfung von selbst.
