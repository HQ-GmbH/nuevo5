# Newsletter

Modul `newsletters` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/newsletters.md`](../admin-api/newsletters.md).

Seiten: `/newsletters` (Liste), `/newsletters/new`, `/newsletters/{id}`, `/newsletters/recipients` (Empfänger) und `/newsletters/groups` (Empfängergruppen und Absender). Der Menüeintrag „Newsletter“ öffnet die neuen Seiten, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Vergleich mit dem Ext-JS-Modul

- Vorhanden sind: Newsletter anlegen, bearbeiten, duplizieren, löschen, Vorschau, Testmail, Empfänger aus Kundengruppen, Empfängergruppen und Customer Streams, Termin, Freigabe, Archiv im Shop, Empfänger, Gruppen, Absender und Auswertung.
- Anders: Die Adresse eines Empfängers lässt sich nicht ändern, denn Einwilligung und Bestätigung gelten nur für die alte. Entferne den Empfänger und füge die neue Adresse hinzu.
- Neu: Versand im Hintergrund mit Fortschritt, Zurücknehmen der Freigabe, Zahl der Empfänger vor der Freigabe, Kennzeichen für bestätigte Anmeldungen, Zahl der nicht zustellbaren Adressen, eigene Überschrift, Prüfung der Texte beim Speichern und Schutz gegen gleichzeitiges Bearbeiten.
- Vorschau und Testmail speichern nichts. Sie zeigen den Stand des Formulars mit einem erfundenen Empfänger und einem Beispielcode statt eines Gutscheincodes. Es gilt die strengere Smarty-Richtlinie der Vorschau von E-Mail-Vorlagen.
- Ein freigegebener Newsletter lässt sich erst nach dem Zurücknehmen ändern, damit alle denselben Text erhalten.
- Der bearbeitete Text ist der erste Textblock. Dazu kommen Artikel und ein Gutschein, siehe „Artikel und Gutschein“. Andere Inhalte (Banner, Links, Inhalte von Plugins) bleiben erhalten, werden versendet und lassen sich verschieben, aber nicht hier ändern.

## Versand

| Teil | Aufgabe |
|---|---|
| `Nuevo5\Components\Newsletter\NewsletterSender` | verschickt eine Portion; für beide Wege |
| `Nuevo5\Components\Newsletter\NewsletterDeliveries` | merkt je Newsletter und Adresse, dass der Versand begonnen hat (`s_nuevo5_newsletter_deliveries`, Migration 3221) |
| `Nuevo5\AdminApi\Newsletter\NewsletterRuns` | Lauf der [Hintergrundverarbeitung](background-runs.md), Art `newsletters` (`s_nuevo5_newsletter_runs`) |
| `/backend/newsletter/cron` | bisherige Cron-Adresse, funktioniert weiter |

- Nach dem Versand sind alle Felder nur lesbar und so gekennzeichnet. Bedienbar bleibt allein „Im Newsletter-Archiv zeigen“.
- Kein doppelter Versand: Vor jeder E-Mail wird die Adresse für diesen Newsletter eingetragen. Ein eindeutiger Schlüssel lässt nur einen Eintrag zu, und nur wer ihn anlegt, verschickt. Das gilt auch nach einem Abbruch, bei zwei Läufen und wenn mehrere Newsletter abwechselnd verschickt werden.
- Bricht der Server genau zwischen Eintrag und Versand ab, ist offen, ob die E-Mail hinausging. Sie wird nicht wiederholt und zählt als „unklar“.
- Eine gemeinsame Sperre (`ShopLock`, `nuevo5_newsletter_send`) sorgt dafür, dass Cron-Adresse und Hintergrundverarbeitung nacheinander arbeiten. Sie endet mit der Datenbankverbindung, ein abgebrochener Aufruf blockiert also nichts.
- Vor jeder E-Mail wird geprüft, ob die Freigabe noch gilt und die Adresse noch angemeldet ist.
- Lehnt der Mailserver fünf E-Mails nacheinander ab, hält der Versand an. Die übrigen Adressen bleiben offen; „Versand fortsetzen“ macht weiter. Die Cron-Adresse versucht es frühestens nach 15 Minuten wieder. Die abgelehnten zählen als nicht zugestellt und werden nicht wiederholt.
- Der Hintergrundlauf verschickt bis zu 100 E-Mails oder arbeitet 20 Sekunden je Schritt. `MailCampaignsPerCall` („E-Mails je Durchlauf“) begrenzt die Cron-Adresse je Aufruf und den Hintergrundlauf je Minute; gezählt werden alle Newsletter beider Wege zusammen.
- Wird ein Newsletter während des Versands zurückgenommen und neu freigegeben, endet die laufende Portion. Die Übrigen erhalten den neuen Text.
- Der Termin gilt in der Zeit von PHP, nicht in der der Datenbank.
- Gespeichert wird nur ein Hash der Adresse, bis die Frist unter „Zustelldaten“ abläuft, höchstens so lange wie der Newsletter. Beim Update werden die Empfänger angefangener Newsletter übernommen; für fertige ist die Zahl der Zustellungen nicht bekannt.
- Plugins: Die E-Mails entstehen weiter mit den öffentlichen Methoden von `Shopware_Controllers_Backend_Newsletter` (`getMailingEmails`, `getMailingUserByEmail`, `initTemplate`, `trackFilter` …), Hooks darauf laufen in beiden Wegen. Neu ist `fillMail()`. `s_campaigns_mailaddresses.lastmailing` wird weiter gesetzt.

## Artikel und Gutschein

- Die Karte „Inhalte und Reihenfolge“ zeigt alle Inhalte so, wie sie im Newsletter stehen: den Text, Artikel, einen Gutschein und Inhalte von Plugins. Artikel und Gutschein lassen sich einfügen, bearbeiten, verschieben und entfernen, alles in der Vorschau ohne Speichern.
- Format wie bisher, ohne neue Tabellen: `s_campaigns_containers` mit `ctArticles` und `s_campaigns_articles` oder `ctVoucher` und `s_campaigns_html`. Der Versand, die Webansicht und Themes sehen keinen Unterschied. Newsletter aus dem klassischen Modul, aus älteren Versionen und aus Plugins lassen sich damit öffnen; `NewsletterElements` schreibt nur, was sich geändert hat, sonst keine Zeile und keine Position.
- Artikel: gewählte (Auswahlfeld `article`, gespeichert wird die Nummer) und Plätze, die der Shop beim Versand füllt (zufällig, neu, beliebt), auch mehrere Artikel-Inhalte in einem Newsletter. Name, Bild und Preis kommen beim Versand aus dem Shop. Einen Artikel, der dann nicht mehr verkauft wird, lässt der Versand weg; bisher blieb ein leeres Feld mit dem Preis 0. Bleibt kein Artikel übrig, entfällt auch die Überschrift. Die Textfassung enthält dieselben Artikel mit vollständigem Link. Ebenso entfällt ein leerer Text, wenn es andere Inhalte gibt.
- Gutschein: nur mit individuellen Codes, einer je Newsletter, weil die Vorlagen genau einen Code kennen (`{$sVoucher.code}`). Jeder Empfänger bekommt einen eigenen; Vorschau und Testmail zeigen `VOUCHER123`, wenn der Gutschein am geplanten Versandtag gilt, und verbrauchen keinen.
- Die Freigabe prüft in beiden Backends den Gutschein zum Termin: Zeitraum, Shop, Art und genug freie Codes für alle, die den Newsletter noch nicht haben (`NewsletterVouchers::problem()`).
- Beim Versand wird beides für jeden Empfänger erneut geprüft, denn Codes können inzwischen anders vergeben sein, auch an einen zweiten Newsletter. Fehlt ein Code, geht keine E-Mail hinaus: `fillMail()` wirft `NewsletterVoucherException`, `NewsletterSender` gibt die Adresse wieder frei und hält den Newsletter an. Der Grund (`voucher_codes`, `voucher_invalid`) steht am Lauf in `s_nuevo5_newsletter_runs`, auch wenn nur die Cron-Adresse verschickt; beide Backends zeigen ihn, das Log nennt ihn einmal.
- Nach dem Nachlegen macht die Cron-Adresse von selbst weiter, sonst „Versand fortsetzen“ oder im klassischen Modul eine neue Freigabe. Wer den Newsletter schon hat, erhält ihn nicht noch einmal. Andere freigegebene Newsletter gehen währenddessen vor.
- Einen Code bekommt nur, wer seine Zeile von frei auf vergeben ändert (`NewsletterVouchers::draw()`). Zwei Newsletter oder Prozesse erhalten deshalb nie denselben. Lässt sich die E-Mail danach nicht erstellen, ist der Code wieder frei.
- Überschrift der Artikel: Sie liegt unverändert in `s_campaigns_containers.description` und wird beim Ausgeben HTML-sicher gemacht (`NewsletterHeadline`), „Alles <50 Euro“ erscheint also so. Der klassische Editor kennt diese Überschrift nicht. Ältere Versionen und Plugins konnten dort HTML ablegen, weil die Vorlage sie ohne Maskierung ausgab. Übliche HTML-Elemente, Kommentare, Entities und Smarty-Befehle bleiben deshalb wirksam, alles andere ist Text. Artikelnamen sind immer Text, wie im Shop.
- Rechte wie im klassischen Modul (`newslettermanager`). Die Auswahlfelder brauchen zusätzlich `article:read` und `voucher:read`, sonst bleibt ein vorhandener Inhalt unverändert stehen.
- Der Editor des klassischen Moduls kennt nur den Text. Er zeigt und ändert jetzt immer den Textblock und lässt alles andere stehen; bisher überschrieb er beim Speichern den letzten Inhalt, egal welcher Art. Seine Vorschau zeigt weiterhin nur den Text.

## Zustelldaten

- Grundeinstellung „Zustelldaten je Empfänger aufbewahren (Tage)“ (`nuevo5NewsletterDeliveryDays`, Formular „Newsletter“, Migration 3361): 90 bei neuen Shops, 0 (nie) nach einem Update, bis der Betreiber eine Frist wählt.
- Nach Ablauf ersetzt `NewsletterDeliveryRetention` die Einträge eines Newsletters durch eine Zeile in `s_nuevo5_newsletter_delivery_sums` (zugestellt, nicht zugestellt, übersprungen, unklar). Das läuft nach dem täglichen Cronjob „Alte Läufe aufräumen“ (`Nuevo5MassEditCleanup`), je Newsletter in einer Transaktion und mit derselben Sperre wie der Versand.
- Die Frist beginnt mit dem Ende des Versands: dem Ende des letzten Laufs und dem jüngsten Eintrag.
- Nur verschickte Newsletter (`status` 2) ohne offenen Lauf. Freigegebene, laufende, angehaltene und zurückgenommene behalten ihre Einträge, egal wie alt sie sind, denn nur damit bekommt niemand den Newsletter doppelt.
- `NewsletterDeliveries::counts()` zählt Einträge und Summen zusammen, die Auswertung in beiden Backends bleibt also gleich.
- Gleichzeitig setzt er `lastmailing` und `lastread` der Adressen auf 0, die diesen Newsletter zuletzt erhalten oder geöffnet haben; sonst wäre der Empfang dort weiter ablesbar. „Letzter Newsletter“ in der Empfängerliste ist dann leer, und spätere Öffnungen zählen nicht mehr. `NewsletterRecipients::open()` nennt für einen solchen Newsletter keine Adresse, auch nicht für Plugins.
- Nicht betroffen sind Newsletter, die vor Einführung der Zustelldaten fertig waren; bei ihnen bleibt `lastmailing` stehen.
- Danach ist nicht mehr bekannt, wer den Newsletter hat. Das neue Backend lehnt die Freigabe mit `deliveries_summed` ab, das klassische mit einer Meldung, auch beim Speichern mit „Freigegeben“. Setzt ein Plugin den Status selbst, verschickt `NewsletterSender` nichts und beendet den Newsletter mit einem Eintrag im Log. Duplizieren geht weiter.
- Das Löschen eines Newsletters löscht auch seine Summen. `s_campaigns_mailaddresses.lastmailing` (letzter Newsletter der Adresse) bleibt dabei unverändert.

## Abmelden

| Weg | Adresse | Wirkung |
|---|---|---|
| Link in der E-Mail und in der Browseransicht | `/newsletter/index/sUnsubscribe/<Verweis>` | zeigt das Formular mit „abbestellen“ und der Adresse; abgemeldet wird erst beim Absenden |
| Kopfzeilen `List-Unsubscribe` (RFC 2369) und `List-Unsubscribe-Post` (RFC 8058) | `/newsletter/unsubscribe/sUnsubscribe/<Verweis>` | `POST` mit genau `List-Unsubscribe=One-Click` meldet sofort ab; `GET` zeigt nur das Formular |

- Der Verweis (`NewsletterUnsubscribeLinks`) enthält die Nummern des Empfängers und des Kunden und eine Signatur (HMAC-SHA256), nie die Adresse. Das Geheimnis ist zufällig, gilt je Installation und entsteht beim ersten Gebrauch (`s_nuevo5_secret`, Eintrag `newsletter_unsubscribe`; `InstallationSecret`). Löschst du es, zeigen alle verschickten Links das leere Formular und die Abmeldung mit einem Klick wirkt nicht mehr.
- Die Signatur gilt für einen Zweck (Formular oder ein Klick) und für die Adresse, an die die E-Mail ging. Ungültige Verweise zeigen das leere Formular, ohne Hinweis auf den Grund. Verweise laufen nicht ab.
- Meldet sich jemand ohne Kundenkonto ab und wieder an, gelten die Links älterer Newsletter nicht mehr; der nächste Newsletter hat neue. Bei Kunden gelten sie weiter, solange die Adresse gleich bleibt.
- Vorschau, Testmail und Archiv im Shop haben den Link ohne Verweis (`sUnsubscribe=1`) und keine Kopfzeilen. Alte Links bleiben gültig, ohne Vorbelegung.
- Seiten mit Verweis oder Adresse: `Cache-Control: no-store`, `Referrer-Policy: same-origin`, `X-Robots-Tag: noindex, nofollow`. Die Besucherstatistik speichert den Verweis nicht. Die Zugriffsprotokolle des Webservers enthalten ihn, die Adresse nicht.
- Beide Wege nutzen `NewsletterUnsubscriber`: Er entfernt die Adresse aus allen Empfängergruppen samt den dort eingegebenen Kontaktdaten, setzt `s_user.newsletter` zurück und meldet `Shopware_Modules_Admin_Newsletter_Unsubscribe`. Hooks auf `sAdmin::sNewsletterSubscription()` laufen nur beim Formular; Plugins, die jede Abmeldung brauchen, nutzen das Ereignis.
- Die Abmeldung mit einem Klick beantwortet `OneClickUnsubscribe` direkt aus dem Kernel, vor Sitzung, Cookies, Weiterleitung und CSRF-Prüfung. Die Antwort ist bei gültigem und ungültigem Verweis gleich. Beim Ereignis ist der Shop gesetzt, aber keine Sitzung gestartet.
- Beim Abmelden sind weder Zusatzfelder noch Captcha noch die Zustimmung zum Datenschutz nötig; `jquery.newsletter.js` blendet sie aus. Das Formular antwortet für jede gültige Adresse mit dem Code 5 und demselben Text (`NewsletterUnsubscribed`), ob sie eingetragen war oder nicht; `sAdmin::sNewsletterSubscription()` gibt für Plugins weiter 4 oder 5 zurück.

### Für Betreiber

- Die Kopfzeilen gibt es nur bei Shops mit https.
- **DKIM:** Der Mailserver muss `List-Unsubscribe` und `List-Unsubscribe-Post` mit unterschreiben (RFC 8058), sonst zeigen manche Anbieter den Knopf nicht. Ob und wo ein Mailprogramm ihn zeigt, entscheidet es selbst.
- Ein Passwortschutz vor dem Shop (z. B. `.htaccess`) verhindert die Abmeldung per Knopf, ebenso eine Firewall, die `POST` ohne Cookies sperrt.

### Für eigene Themes

- Wer `newsletter/index/footer.tpl` oder den Block `newsletter_footer_table_lower_links` überschreibt, behält einen funktionierenden Link ohne Vorbelegung. Mit Vorbelegung: `{if $sUnsubscribeLink}{$sUnsubscribeLink|escapeHtml}{else}{url module='frontend' controller='newsletter' sUnsubscribe=1}{/if}`. An den Link „im Browser öffnen“ gehört `{if $sUnsubscribeReference}&sUnsubscribe={$sUnsubscribeReference|escapeHtml}{/if}`.
- Die Textfassung hat den neuen Block `newsletter_alt_unsubscribe`. Enthält deine Vorlage schon einen Link, entferne einen von beiden.
- Wer `frontend_newsletter_form_input_email` überschreibt, übernimmt die Adresse aus `$sUnsubscribeEmail`; wer `frontend_newsletter_error_messages` überschreibt, behandelt Code 5 ohne `sErrorFlag` als Erfolg.

## Öffnungen und Klicks

- Grundeinstellung „Öffnungen und Klicks zählen“ (`nuevo5NewsletterTracking`): bei neuen Installationen aus, nach einem Update an wie bisher.
- Aus: kein Zählbild, keine Kennung in den Links, Aufrufe mit alter Kennung zählen nicht. Bestellungen lassen sich dem Newsletter dann nicht zuordnen.
- Ob für das Zählen eine Einwilligung nötig ist, prüft der Betreiber. Backend und Einstellung weisen darauf hin.

## Nur bestätigte Adressen

- Schalter „Nur bestätigte Adressen“ je Newsletter (`confirmedOnly`, Spalte `s_campaigns_mailings.nuevo5_confirmed_only`, Migration 3351). Er gilt für die Zahl der Empfänger, die Freigabe und beide Versandwege (`NewsletterRecipients::open()` und `count()`). Bestätigt heißt `s_campaigns_mailaddresses.double_optin_confirmed` ist gesetzt.
- Neue Newsletter: an, auch Kopien und solche aus dem klassischen Backend oder einem Plugin (Vorgabe der Spalte). Newsletter von vor dem Update: aus, der Versand bleibt wie bisher.
- Das Modell `Shopware\Models\Newsletter\Newsletter` kennt die Spalte absichtlich nicht. Das klassische Backend speichert das ganze Modell und kann den Wert deshalb nicht überschreiben; es weist auf den Schalter hin.
- Ist die Bestätigung per E-Mail im Shop ausgeschaltet („Double-Opt-in“ für Newsletter), hat keine neue Adresse ein Bestätigungsdatum. Ein neuer Newsletter erreicht dann niemanden, bis der Schalter ausgeschaltet wird; das neue Backend sagt das vor der Freigabe.
- Das klassische Backend lehnt die Freigabe ohne Empfänger mit einem Hinweis ab, auch beim Speichern mit „Freigegeben“, und speichert dann nichts. Bei Newslettern mit dem Schalter zählt der Server die Empfänger, nicht der Browser. Empfänger, die ein Plugin über `getMailingEmails()` ergänzt, gelten als Empfänger.
- Hat ein freigegebener Newsletter beim Versand keine Adresse und ging er noch an niemanden, nimmt `NewsletterSender::complete()` die Freigabe zurück (Entwurf, Lauf abgebrochen, Eintrag im Log). „Versendet“ wäre falsch und ließe sich nicht mehr ändern.

## Hinweise

- `s_campaigns_mailings.groups` ist serialisiertes PHP. `NewsletterRecipients` liest und schreibt es im bisherigen Aufbau; Klassen werden beim Lesen nicht zugelassen.
- Von Hand hinzugefügte Empfänger sind als „nicht bestätigt“ gekennzeichnet. Das Datum der Bestätigung lässt sich nicht von Hand setzen.
- Emojis lassen sich in den Tabellen des Newsletters nicht speichern; das Formular meldet das am Feld.
- Prüfen von Hand: Link „Vom Newsletter abmelden“ in einem echten Newsletter öffnen (nicht in der Testmail); die Adresse steht im Formular, und erst das Absenden meldet ab.
- Prüfen von Hand: Newsletter an eine kleine Testgruppe freigeben, während des Versands zurücknehmen und erneut freigeben; jede Adresse erhält ihn genau einmal.
