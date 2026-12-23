# Fehler in Anzeige und Texten

## CHANGELOG: Behoben
- **Kunde: Feld „Shop“ zeigte 0** (2026-12-23; geändert `engine/Nuevo5/AdminApi/Controller/CustomerDetailController.php`): Der Name der Sprache überschrieb in der Abfrage die Nummer des Shops. Gespeichert wurde nichts Falsches, die Schnittstelle lehnt 0 ab.
  *Customer page: the shop of the customer is shown again instead of 0.*
- **Kunden anlegen: Shop** (2026-12-23; geändert `engine/Shopware/Components/Api/Resource/Customer.php`): Wer über die Schnittstelle in einem Vorgang Kunden für mehrere Shops anlegte, bekam alle im Shop des ersten Kunden. Jetzt gilt der angegebene Shop.
  *REST API: customers created in one batch for several shops get their own shop.*
- **E-Mail-Log: fehlende Einträge** (2026-12-23; geändert `engine/Shopware/Bundle/MailBundle`): Lang laufende Prozesse (Hintergrundverarbeitung) übernehmen das Ein- und Ausschalten des Logs und die Auswahl der Arten sofort und schreiben am Ende alle offenen Einträge. Lässt sich ein Eintrag nicht speichern, etwa weil die Bestellung inzwischen gelöscht ist, wird er ohne Verknüpfung gespeichert und hält die folgenden nicht mehr auf. Empfänger, die sich nur in Groß- und Kleinschreibung unterscheiden, stehen nicht mehr doppelt im Log.
  *E-mail log: running workers follow the settings at once, and one entry that cannot be stored no longer holds back the others.*
- **E-Mail-Vorlagen: Beispielbestellung** (2026-12-23; geändert `engine/Nuevo5/AdminApi/MailTemplate/MailSampleData.php`): Netto und Steuer ergeben wieder genau die Summe.
  *E-mail templates: the amounts of the sample order add up.*
- **HTML in Texten** (2026-12-23; neu `_sql/migrations/3233-shipped-texts.php`; geändert `engine/Nuevo5/AdminApi/Controller/ArticleStatisticController.php`, `recovery/install/data/sql/en.sql`): Die Fußzeile der Text-E-Mails enthält keine `<br/>` mehr, das Land heißt „Rumänien“ statt „Rum&auml;nien“, die Artikelstatistik zeigt „€“ statt „&euro;“. Die Beschreibung der Rolle `local_admins` ist in deutschen Shops deutsch. Geändert werden nur Werte, die noch dem Auslieferungszustand entsprechen.
  *No more HTML tags and entities in plain texts; only unchanged shipped values are corrected.*
- **DATEV** (2026-12-23; geändert `admin-app/src/features/datev`): Vorschau und Hinweis auf fehlende Konten nennen den Steuerfall in Worten. Die Felder „Steuersatz“ und „Land“ in den Einstellungen sind breit genug, die Knöpfe daneben brechen auf dem Handy um.
  *DATEV: tax cases in words, two input fields wide enough.*
- **Varianten-Konfigurator** (2026-12-23; geändert `admin-app/src/features/articles/components/VariantsTab.vue`): Die Schaltflächen „Abhängigkeit hinzufügen“ und „Aufpreis hinzufügen“ sind nicht mehr abgeschnitten.
  *Variant configurator: two buttons are no longer cut off.*
- **Belege** (2026-12-23; geändert `themes/Frontend/Bare/documents/index.tpl`, `themes/Frontend/Bare/documents/index_sr.tpl`): Zwischen den Spalten der Positionen ist Abstand, lange Bezeichnungen brechen um. Die eigene Nummer einer Stornorechnung liegt nicht mehr auf der Tabelle. Belege mit eigenen Vorlagen oder eigenem CSS der Zellen behalten ihre Spalten.
  *Documents: space between the columns; documents with own templates or own cell CSS keep their columns.*
- **Vorlagen der Einkaufswelten** (2026-12-23; geändert `admin-app/src/features/emotion-transfer/EmotionPresetsPage.vue`, `admin-app/src/media.ts`): Vorschaubilder aus der Medienverwaltung werden wieder geladen.
  *Shopping world presets: pictures of the media manager are loaded again.*
- **Hinweis auf den niedrigsten Preis** (2026-12-23; geändert `themes/Frontend/Responsive/frontend/_public/src/less`): In Listen, Slidern und Einkaufswelten überdeckt er weder „Vergleichen“ und „Merken“ noch den Namen und wird nicht abgeschnitten. Artikel einer Zeile sind gleich hoch.
  *Storefront: the note on the lowest price no longer overlaps or gets cut off.*
- **Feiertage** (2026-12-23; geändert `engine/Shopware/Components/HolidayTableUpdater.php`, `engine/Nuevo5/AdminApi/Shipping/Holidays.php`): Die Übersicht zeigt auch für den Buß- und Bettag den nächsten Termin statt 2010. Die Kasse rechnete schon richtig.
  *Holidays: the next date is also shown for holidays with their own calculation.*
- **Cronjobs** (2026-12-23; geändert `admin-app/src/features/system-info/i18n.ts`): Drei Aufgaben hatten im neuen Backend nur ihren englischen Namen.
  *Cron jobs: names and explanations for three jobs.*
