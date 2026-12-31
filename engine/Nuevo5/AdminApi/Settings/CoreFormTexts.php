<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace Nuevo5\AdminApi\Settings;

/**
 * Groups, plain texts and conditions for the forms of the core, each text as [German, English]. Fields that are not
 * listed keep the texts of the database. Keys of a field: see FormDescription; "choices" are options as
 * [value, label or [German, English]].
 */
final class CoreFormTexts
{
    private const BASE = [
        'MasterData' => [
            'intro' => ['Name und Anschrift deines Shops. Diese Angaben stehen im Shop, in E-Mails und auf Belegen.', 'Name and address of your shop. They appear in the shop, in e-mails and on documents.'],
            'groups' => [
                'shop' => ['label' => ['Shop', 'Shop']],
                'company' => ['label' => ['Unternehmen', 'Company']],
            ],
            'fields' => [
                'shopName' => ['group' => 'shop', 'help' => ['Erscheint im Browser-Titel, in E-Mails und auf Belegen.', 'Shown in the browser title, in e-mails and on documents.']],
                'mail' => ['group' => 'shop', 'format' => 'email', 'label' => ['E-Mail-Adresse des Shopbetreibers', 'E-mail address of the shop owner'], 'help' => ['Absender der E-Mails des Shops und Empfänger von Benachrichtigungen, z. B. shop@deine-domain.de.', 'Sender of the e-mails of the shop and recipient of notifications, e.g. shop@your-domain.com.']],
                'metaIsFamilyFriendly' => ['group' => 'shop'],
                'company' => ['group' => 'company'],
                'address' => ['group' => 'company', 'help' => ['Mehrzeilig, wie sie auf Belegen und in E-Mails stehen soll.', 'Several lines, as it should appear on documents and in e-mails.']],
                'bankAccount' => ['group' => 'company', 'help' => ['Mehrzeilig, z. B. Bank, IBAN und BIC.', 'Several lines, e.g. bank, IBAN and BIC.']],
            ],
        ],
        'Mail' => [
            'intro' => ['Wie der Shop E-Mails verschickt. Mit „SMTP“ laufen sie über dein E-Mail-Postfach; die Zugangsdaten bekommst du von deinem E-Mail-Anbieter. Sende nach einer Änderung eine Test-E-Mail aus dem Modul „E-Mail-Vorlagen“.', 'How the shop sends e-mails. With "SMTP" they go through your mailbox; your e-mail provider gives you the access data. After a change, send a test e-mail from the module "E-mail templates".'],
            'groups' => [
                'smtp' => ['label' => ['Zugang zum E-Mail-Server (SMTP)', 'Access to the mail server (SMTP)']],
                'expert' => ['label' => ['Erweitert', 'Advanced'], 'collapsed' => true],
            ],
            'fields' => [
                'mailer_mailer' => [
                    'label' => ['Versandart', 'Sending method'],
                    'help' => ['„Server“ nutzt die Mail-Funktion des Webservers. „SMTP“ ist zuverlässiger, weil Empfänger die Herkunft prüfen können.', '"Server" uses the mail function of the web server. "SMTP" is more reliable, because recipients can check the origin.'],
                    'type' => 'select',
                    'choices' => [['mail', ['Server (PHP mail)', 'Server (PHP mail)']], ['smtp', ['SMTP (eigenes Postfach)', 'SMTP (own mailbox)']], ['file', ['In eine Datei schreiben (nur zum Testen)', 'Write to a file (for tests only)']]],
                    'confirm' => ['Mit „In eine Datei schreiben“ erhalten Kunden keine E-Mails mehr, auch keine Bestellbestätigung.', 'With "Write to a file", customers no longer receive e-mails, not even order confirmations.'],
                    'confirmValue' => 'file',
                ],
                'mailer_host' => ['group' => 'smtp', 'label' => ['Postausgangsserver', 'Outgoing mail server'], 'visibleWhen' => self::SMTP, 'requiredWhen' => self::SMTP, 'help' => ['Name des Servers, z. B. smtp.dein-anbieter.de.', 'Name of the server, e.g. smtp.your-provider.com.']],
                'mailer_port' => ['group' => 'smtp', 'label' => ['Port', 'Port'], 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'max' => 65535, 'visibleWhen' => self::SMTP, 'help' => ['Meist 587 mit TLS oder 465 mit SSL.', 'Usually 587 with TLS or 465 with SSL.']],
                'mailer_smtpsecure' => ['group' => 'smtp', 'label' => ['Verschlüsselung', 'Encryption'], 'type' => 'select', 'choices' => [['', ['Keine', 'None']], ['tls', 'TLS'], ['ssl', 'SSL']], 'visibleWhen' => self::SMTP, 'help' => ['Ohne Verschlüsselung werden Zugangsdaten und E-Mails lesbar übertragen.', 'Without encryption, access data and e-mails are transferred in readable form.']],
                'mailer_auth' => ['group' => 'smtp', 'label' => ['Anmeldung', 'Sign-in'], 'type' => 'select', 'choices' => [['', ['Keine Anmeldung', 'No sign-in']], ['login', ['Benutzername und Passwort (LOGIN)', 'User name and password (LOGIN)']], ['plain', ['Benutzername und Passwort (PLAIN)', 'User name and password (PLAIN)']], ['crammd5', 'CRAM-MD5']], 'visibleWhen' => self::SMTP, 'help' => ['Die meisten Anbieter nutzen „LOGIN“.', 'Most providers use "LOGIN".']],
                'mailer_username' => ['group' => 'smtp', 'label' => ['Benutzername', 'User name'], 'visibleWhen' => self::SMTP, 'help' => ['Oft die vollständige E-Mail-Adresse.', 'Often the full e-mail address.']],
                'mailer_password' => ['group' => 'smtp', 'label' => ['Passwort', 'Password'], 'type' => 'password', 'visibleWhen' => self::SMTP, 'help' => ['Wird nie angezeigt. Gib zum Ändern das neue Passwort ein.', 'Never shown. Enter the new password to change it.']],
                'mailer_hostname' => ['group' => 'expert', 'label' => ['Absendername des Servers', 'Name the server introduces itself with'], 'help' => ['Name in der Message-ID und in der Begrüßung (HELO). Leer: Name des Webservers.', 'Name in the message ID and the greeting (HELO). Empty: name of the web server.']],
            ],
        ],
        'Nuevo5EInvoice' => [
            'intro' => ['E-Rechnungen für Geschäftskunden. Lege zuerst die Angaben zu deinem Unternehmen fest und schalte die Funktion dann ein.', 'E-invoices for business customers. Enter the details of your company first, then switch the function on.'],
            'groups' => [
                'invoice' => ['label' => ['E-Rechnung', 'E-invoice']],
                'seller' => ['label' => ['Dein Unternehmen', 'Your company']],
                'contact' => ['label' => ['Ansprechpartner', 'Contact']],
                'payment' => ['label' => ['Zahlung', 'Payment']],
                'tax' => ['label' => ['Steuerfreie Rechnungen', 'Tax-free invoices'], 'help' => ['Stimme diese Texte mit deiner Steuerberatung ab.', 'Agree these texts with your tax adviser.'], 'collapsed' => true],
            ],
            'fields' => [
                'nuevo5EInvoiceActive' => ['group' => 'invoice'],
                'nuevo5EInvoiceFormat' => ['group' => 'invoice'],
                'nuevo5EInvoiceCompaniesOnly' => ['group' => 'invoice'],
                'nuevo5EInvoiceZugferdPdf' => ['group' => 'invoice'],
                'nuevo5EInvoiceSellerName' => ['group' => 'seller'],
                'nuevo5EInvoiceSellerStreet' => ['group' => 'seller'],
                'nuevo5EInvoiceSellerPostcode' => ['group' => 'seller'],
                'nuevo5EInvoiceSellerCity' => ['group' => 'seller'],
                'nuevo5EInvoiceSellerCountry' => ['group' => 'seller', 'pattern' => '/^[A-Za-z]{2}$/D'],
                'nuevo5EInvoiceSellerVatId' => ['group' => 'seller'],
                'nuevo5EInvoiceSellerTaxNumber' => ['group' => 'seller'],
                'nuevo5EInvoiceSellerEmail' => ['group' => 'seller', 'format' => 'email'],
                'nuevo5EInvoiceContactName' => ['group' => 'contact'],
                'nuevo5EInvoiceContactPhone' => ['group' => 'contact'],
                'nuevo5EInvoiceContactEmail' => ['group' => 'contact', 'format' => 'email'],
                'nuevo5EInvoiceIban' => ['group' => 'payment'],
                'nuevo5EInvoiceBic' => ['group' => 'payment'],
                'nuevo5EInvoiceAccountName' => ['group' => 'payment'],
                'nuevo5EInvoiceCreditorId' => ['group' => 'payment'],
                'nuevo5EInvoicePaymentDays' => ['group' => 'payment', 'options' => self::WHOLE_NUMBER, 'min' => 0],
                'nuevo5EInvoiceReasonIntraCommunity' => ['group' => 'tax'],
                'nuevo5EInvoiceReasonExport' => ['group' => 'tax'],
                'nuevo5EInvoiceReasonExempt' => ['group' => 'tax'],
                'nuevo5EInvoiceReverseChargeTaxIds' => ['group' => 'tax'],
                'nuevo5EInvoiceReverseChargeTaxFree' => ['group' => 'tax'],
                'nuevo5EInvoiceReasonReverseCharge' => ['group' => 'tax'],
            ],
        ],
    ];

    private const SYSTEM = [
        'Service' => [
            'intro' => ['Sperre den Shop während Wartungsarbeiten. Besucher sehen dann einen Hinweis statt des Shops.', 'Close the shop during maintenance. Visitors then see a notice instead of the shop.'],
            'fields' => [
                'setoffline' => ['label' => ['Wartungsmodus einschalten', 'Switch on maintenance mode'], 'help' => ['Solange er an ist, kann niemand bestellen. Vergiss nicht, ihn wieder auszuschalten.', 'Nobody can order while it is on. Remember to switch it off again.'], 'confirm' => ['Der Wartungsmodus sperrt den Shop für alle Besucher. Bestellungen sind erst wieder möglich, wenn du ihn ausschaltest.', 'Maintenance mode closes the shop for all visitors. Orders are possible again only after you switch it off.'], 'confirmValue' => true],
                'offlineip' => ['label' => ['IP-Adressen, die den Shop trotzdem sehen', 'IP addresses that still see the shop'], 'help' => ['Trage deine eigene IP-Adresse ein, um den Shop während der Wartung zu prüfen. Trenne mehrere durch Leerzeichen.', 'Enter your own IP address to check the shop during maintenance. Separate several with blanks.']],
            ],
        ],
        'Statistics' => [
            'intro' => ['Welche Besuche gezählt werden und wie lange die Zahlen gespeichert bleiben.', 'Which visits are counted and how long the numbers are kept.'],
            'fields' => [
                'blockIp' => ['label' => ['Eigene IP-Adressen nicht zählen', 'Do not count own IP addresses'], 'help' => ['Besuche von diesen Adressen fehlen in den Statistiken. Trenne mehrere durch Leerzeichen.', 'Visits from these addresses are missing in the statistics. Separate several with blanks.']],
                'maximumReferrerAge' => ['label' => ['Herkunft der Besucher aufbewahren (Tage)', 'Keep the origin of visitors (days)'], 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0, 'help' => ['Ältere Daten löscht der Cronjob „Aufräumen“, falls er aktiv ist.', 'The clean-up cronjob deletes older data if it is active.']],
                'maximumImpressionAge' => ['label' => ['Artikelaufrufe aufbewahren (Tage)', 'Keep product views (days)'], 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0, 'help' => ['Ältere Daten löscht der Cronjob „Aufräumen“, falls er aktiv ist.', 'The clean-up cronjob deletes older data if it is active.']],
                'botBlackList' => ['label' => ['Suchmaschinen und andere Programme (Bots)', 'Search engines and other programs (bots)'], 'help' => ['Kennungen, durch Semikolon getrennt. Besuche dieser Programme zählen nicht.', 'Identifiers separated by semicolons. Visits of these programs are not counted.']],
            ],
        ],
        'InputFilter' => [
            'intro' => ['Schutz vor schädlichen Eingaben in den Formularen des Shops. Lass alle Schutzfunktionen eingeschaltet, außer die Technik deines Shops verlangt etwas anderes.', 'Protection against harmful input in the forms of the shop. Leave all protections on unless your technical staff needs something else.'],
            'groups' => ['expert' => ['label' => ['Erweitert', 'Advanced'], 'collapsed' => true]],
            'fields' => [
                'sql_protection' => ['label' => ['Schutz vor Angriffen auf die Datenbank (SQL-Injection)', 'Protection against attacks on the database (SQL injection)'], 'confirm' => self::PROTECTION_OFF, 'confirmValue' => false],
                'xss_protection' => ['label' => ['Schutz vor eingeschleusten Skripten (XSS)', 'Protection against injected scripts (XSS)'], 'confirm' => self::PROTECTION_OFF, 'confirmValue' => false],
                'rfi_protection' => ['label' => ['Schutz vor dem Nachladen fremder Dateien (RFI)', 'Protection against loading foreign files (RFI)'], 'confirm' => self::PROTECTION_OFF, 'confirmValue' => false],
                'strip_tags' => ['label' => ['HTML aus allen Eingaben entfernen', 'Remove HTML from all input'], 'confirm' => self::PROTECTION_OFF, 'confirmValue' => false],
                'own_filter' => ['group' => 'expert', 'label' => ['Eigener Filter', 'Own filter'], 'help' => ['Regulärer Ausdruck, der zusätzlich geprüft wird. Ein Fehler darin kann Formulare unbrauchbar machen.', 'Regular expression that is checked in addition. A mistake can make forms unusable.']],
            ],
        ],
        'Auth' => [
            'intro' => ['Anmeldung, Sprachen und Bedienung des Backends. Änderungen gelten ab der nächsten Anmeldung.', 'Sign-in, languages and operation of the backend. Changes apply from the next sign-in.'],
            'groups' => [
                'login' => ['label' => ['Anmeldung und Sprachen', 'Sign-in and languages']],
                'classic' => ['label' => ['Klassisches Backend', 'Classic backend']],
                'news' => ['label' => ['Nachrichten', 'News']],
                'api' => ['label' => ['REST-API', 'REST API']],
            ],
            'fields' => [
                'backendTimeout' => ['group' => 'login', 'label' => ['Automatisch abmelden nach', 'Sign out automatically after'], 'help' => ['Zeit ohne Aktivität. Kürzer ist sicherer.', 'Time without activity. Shorter is safer.']],
                'backendLocales' => ['group' => 'login', 'label' => ['Sprachen zur Auswahl', 'Languages to choose from'], 'help' => ['Sprachen, die bei der Anmeldung und am Benutzer gewählt werden können. Mindestens eine.', 'Languages that can be chosen at sign-in and for a user. At least one.']],
                'firstRunWizardEnabled' => ['group' => 'classic', 'label' => ['Einrichtungsassistenten beim Öffnen starten', 'Start the setup wizard on opening']],
                'ajaxTimeout' => ['group' => 'classic', 'label' => ['Höchste Wartezeit auf den Server (Sekunden)', 'Longest wait for the server (seconds)']],
                'backendMenuOnHover' => ['group' => 'classic'],
                'growlMessageDisplayPosition' => ['group' => 'classic', 'label' => ['Position der Benachrichtigungen', 'Position of the notifications']],
                'nuevo5NewsFetch' => ['group' => 'news'],
                'nuevo5RestApiDigest' => ['group' => 'api', 'label' => ['Digest-Anmeldung an der REST-API erlauben', 'Allow Digest sign-in to the REST API'], 'help' => ['Nur einschalten, wenn ein angebundenes Programm sich sonst nicht anmelden kann, denn Digest nutzt ein veraltetes Verfahren (MD5). Empfohlen ist die Anmeldung mit Basic über HTTPS; sie funktioniert immer. Benutzername und API-Schlüssel bleiben gleich.', 'Switch this on only if a connected program cannot sign in otherwise, because Digest uses an outdated method (MD5). Recommended is Basic over HTTPS, which always works. User name and API key stay the same.'], 'confirm' => ['Digest nutzt ein veraltetes Verfahren. Schalte es nur ein, wenn ein angebundenes Programm sich mit Basic nicht anmelden kann.', 'Digest uses an outdated method. Switch it on only if a connected program cannot sign in with Basic.'], 'confirmValue' => true],
            ],
        ],
        'Passwörter' => [
            'intro' => ['Wie der Shop die Passwörter der Kunden und Benutzer verschlüsselt. Die Voreinstellung „Automatisch“ ist für fast alle Shops richtig.', 'How the shop encrypts the passwords of customers and users. The default "Automatic" is right for almost all shops.'],
            'groups' => ['cost' => ['label' => ['Rechenaufwand', 'Computing effort'], 'help' => ['Höhere Werte sind sicherer, machen aber jede Anmeldung langsamer.', 'Higher values are safer but slow down every sign-in.'], 'collapsed' => true]],
            'fields' => [
                'defaultPasswordEncoder' => ['label' => ['Verfahren', 'Method'], 'help' => ['„Automatisch“ nimmt das beste Verfahren, das der Server kann.', '"Automatic" uses the best method of the server.'], 'confirm' => ['Neue Passwörter werden mit dem gewählten Verfahren gespeichert. Ändere das nur, wenn du weißt, dass es sicher ist.', 'New passwords are stored with the chosen method. Change this only if you know it is safe.']],
                'liveMigration' => ['label' => ['Alte Passwörter bei der Anmeldung umstellen', 'Convert old passwords at sign-in'], 'help' => ['Meldet sich ein Kunde an, wird sein Passwort mit dem aktuellen Verfahren neu gespeichert.', 'When a customer signs in, the password is stored again with the current method.']],
                'bcryptCost' => ['group' => 'cost', 'options' => ['allowDecimals' => false]],
                'sha256iterations' => ['group' => 'cost', 'options' => ['allowDecimals' => false]],
                'argon2MemoryCost' => ['group' => 'cost', 'options' => ['allowDecimals' => false]],
                'argon2TimeCost' => ['group' => 'cost', 'options' => ['allowDecimals' => false]],
                'argon2Threads' => ['group' => 'cost', 'options' => ['allowDecimals' => false]],
            ],
        ],
        'HttpCache' => [
            'intro' => ['Der Seiten-Cache hält fertige Seiten auf dem Server bereit, damit der Shop schnell antwortet. Browser speichern keine Seite ungefragt: Sie zeigen „no-cache“ an und fragen bei jedem Besuch nach, ob die Seite noch stimmt. So sehen Kunden neue Preise sofort. Ein- und Ausschalten sowie Leeren: Modul „Cache/Performance“.', 'The page cache keeps finished pages ready on the server so that the shop answers quickly. Browsers do not reuse a page unasked: they show "no-cache" and ask with every visit whether the page is still up to date. So customers see new prices at once. Switching on, off and clearing: module "Cache/performance".'],
            'groups' => ['expert' => ['label' => ['Erweitert', 'Advanced'], 'help' => ['Für die technische Betreuung des Shops.', 'For the technical staff of the shop.'], 'collapsed' => true]],
            'fields' => [
                'proxyPrune' => ['label' => ['Geänderte Seiten automatisch erneuern', 'Renew changed pages automatically'], 'help' => ['Gilt für Änderungen im Backend, über Schnittstellen und durch Bestellungen, z. B. wenn ein Artikel ausverkauft ist. Aus: Kunden sehen geänderte Artikel erst, wenn die Cachezeit abläuft oder du den Cache leerst.', 'For changes in the backend, by interfaces and by orders, e.g. if a product is sold out. Off: customers see changed products only after the cache time or after you clear the cache.']],
                'admin' => ['label' => ['Vorschau ohne Cache anzeigen', 'Show previews without cache'], 'help' => ['Für die Artikelvorschau und Bestellungen im Namen eines Kunden.', 'For the product preview and orders on behalf of a customer.']],
                'cacheControllers' => ['group' => 'expert', 'label' => ['Cachezeiten je Seitenart', 'Cache times by type of page'], 'help' => ['Je Zeile eine Seitenart und die Zeit in Sekunden, z. B. „frontend/listing 3600“.', 'One type of page and the time in seconds per line, e.g. "frontend/listing 3600".']],
                'noCacheControllers' => ['group' => 'expert', 'label' => ['Ausnahmen vom Cache', 'Exceptions from the cache'], 'help' => ['Je Zeile eine Seitenart und die Kennung, bei der sie nicht aus dem Cache kommt.', 'One type of page per line and the tag for which it does not come from the cache.']],
                'proxy' => ['group' => 'expert', 'label' => ['Adresse eines vorgeschalteten Proxys', 'Address of a proxy in front of the shop']],
            ],
        ],
        'Log' => [
            'intro' => ['E-Mail bei technischen Fehlern des Shops, damit du Probleme früh bemerkst, und wie lange das Backend-Protokoll gespeichert bleibt.', 'E-mail about technical errors of the shop, so you notice problems early, and how long the backend log is kept.'],
            'fields' => [
                'logMail' => ['label' => ['Fehler per E-Mail melden', 'Report errors by e-mail']],
                'logMailAddress' => ['visibleWhen' => [['field' => 'logMail', 'op' => 'eq', 'value' => true]], 'label' => ['Empfänger', 'Recipients'], 'help' => ['Eine Adresse je Zeile. Leer: E-Mail-Adresse des Shopbetreibers.', 'One address per line. Empty: e-mail address of the shop owner.']],
                'logMailLevel' => ['visibleWhen' => [['field' => 'logMail', 'op' => 'eq', 'value' => true]], 'label' => ['Ab welcher Schwere', 'From which severity']],
                'nuevo5BackendLogDays' => ['label' => ['Backend-Protokoll aufbewahren (Tage)', 'Keep the backend log (days)'], 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0, 'help' => ['Das Protokoll zeigt, wer im Backend was geändert hat. Ältere Einträge löscht der Cronjob „Aufräumen“. Dafür muss das mitgelieferte Plugin „CronRefresh“ installiert und aktiv sein. 0 = nie löschen.', 'The log shows who changed what in the backend. The clean-up cronjob deletes older entries. This needs the plugin “CronRefresh” that comes with the shop, installed and active. 0 = never delete.']],
                'nuevo5ExportLogDays' => ['label' => ['Protokoll der Exporte aufbewahren (Tage)', 'Keep the log of exports (days)'], 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0, 'help' => ['Wer wann Listen mit personenbezogenen Daten exportiert hat, z. B. Kunden oder Bestellungen. Gelöscht wird wie beim Backend-Protokoll. 0 = nie löschen.', 'Who exported lists with personal data and when, e.g. customers or orders. Deleted in the same way as the backend log. 0 = never delete.']],
                'nuevo5DocumentLogYears' => ['label' => ['Protokoll der Belege aufbewahren (Jahre)', 'Keep the log of documents (years)'], 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0, 'help' => ['Wer einen Beleg wann erstellt, versendet, heruntergeladen und exportiert hat. Die Frist beginnt mit dem Ende des Kalenderjahres. Gelöscht wird wie beim Backend-Protokoll. Werte von 1 bis 7 gelten als 8 Jahre. 0 = nie löschen. Stimme die Frist mit deiner Steuerberatung ab.', 'Who created, sent, downloaded and exported a document and when. The period starts at the end of the calendar year. Deleted in the same way as the backend log. Values from 1 to 7 count as 8 years. 0 = never delete. Check the period with your tax adviser.']],
            ],
        ],
    ];

    private const PRODUCT = [
        'Product29' => [
            'fields' => [
                'backendautoordernumber' => ['label' => ['Artikelnummer automatisch vorschlagen', 'Suggest product numbers automatically'], 'help' => ['Beim Anlegen eines Artikels schlägt das Backend die nächste freie Nummer vor.', 'When you create a product, the backend suggests the next free number.']],
                'backendautoordernumberprefix' => ['label' => ['Anfang der vorgeschlagenen Nummer', 'Beginning of the suggested number'], 'help' => ['Aus „NV“ wird z. B. NV10001.', '"NV" gives NV10001, for example.'], 'visibleWhen' => [['field' => 'backendautoordernumber', 'op' => 'eq', 'value' => true]]],
            ],
        ],
        'Product35' => [
            'intro' => ['Steuersätze für Gutscheine und Rabatte. Stimme sie mit deiner Steuerberatung ab.', 'Tax rates for vouchers and discounts. Agree them with your tax adviser.'],
            'fields' => [
                'taxautomode' => ['label' => ['Steuersatz für Rabatte aus dem Warenkorb ermitteln', 'Determine the tax rate for discounts from the shopping cart'], 'help' => ['Rabatte und Zuschläge erhalten den höchsten Steuersatz der Artikel im Warenkorb. Aus: der feste Satz unten.', 'Discounts and surcharges get the highest tax rate of the products in the cart. Off: the fixed rate below.']],
                'vouchertax' => ['type' => 'number', 'min' => 0, 'max' => 100, 'label' => ['Steuersatz für Gutscheine (%)', 'Tax rate for vouchers (%)'], 'help' => ['Gilt für Gutscheine mit der Steuer „Standard“.', 'For vouchers with the tax "default".']],
                'discounttax' => ['type' => 'number', 'min' => 0, 'max' => 100, 'label' => ['Steuersatz für Rabatte (%)', 'Tax rate for discounts (%)']],
            ],
        ],
        'Esd' => [
            'intro' => ['Verkauf von Downloads und Seriennummern (ESD).', 'Sale of downloads and serial numbers (ESD).'],
            'groups' => ['expert' => ['label' => ['Technik', 'Technical settings'], 'help' => ['Ein falscher Wert macht bereits verkaufte Downloads unbrauchbar.', 'A wrong value makes downloads that were already sold unusable.'], 'collapsed' => true]],
            'fields' => [
                'showEsd' => ['label' => ['Downloads im Kundenkonto anzeigen', 'Show downloads in the customer account']],
                'downloadAvailablePaymentStatus' => ['label' => ['Download freigeben bei Zahlungsstatus', 'Release the download with payment status'], 'help' => ['Kunden können die Datei laden, sobald die Bestellung einen dieser Status hat.', 'Customers can load the file as soon as the order has one of these statuses.']],
                'esdMinSerials' => ['type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0, 'label' => ['Warnen ab so vielen freien Seriennummern', 'Warn at this number of free serial numbers'], 'help' => ['Sind nur noch so viele übrig, erhältst du eine E-Mail.', 'If only this many are left, you receive an e-mail.']],
                'esdDownloadStrategy' => ['group' => 'expert', 'label' => ['Art der Auslieferung', 'Kind of delivery'], 'confirm' => ['Passt die Auslieferung nicht zum Webserver, können Kunden gekaufte Dateien nicht mehr laden. Teste danach einen Download.', 'If the delivery does not match the web server, customers can no longer load the files they bought. Test a download afterwards.']],
                'esdKey' => ['group' => 'expert', 'type' => 'password', 'pattern' => '/^[A-Za-z0-9_-]+$/D', 'label' => ['Geheimer Ordnername', 'Secret folder name'], 'help' => ['Name des Ordners mit den Dateien. Er wird nie angezeigt, damit niemand die Dateien direkt laden kann.', 'Name of the folder with the files. It is never shown, so nobody can load the files directly.'], 'confirm' => ['Der Shop sucht die Dateien danach im neuen Ordner. Benenne den Ordner auf dem Server gleichzeitig um, sonst funktionieren alle Downloads nicht mehr.', 'The shop then looks for the files in the new folder. Rename the folder on the server at the same time, or no download works any more.']],
            ],
        ],
    ];

    private const STOREFRONT = [
        'LastArticles' => [
            'intro' => ['Zeigt Kunden die Artikel, die sie zuletzt angesehen haben.', 'Shows customers the products they viewed last.'],
            'fields' => [
                'lastarticles_show' => ['label' => ['Zuletzt angesehene Artikel anzeigen', 'Show recently viewed products']],
                'lastarticlestoshow' => ['type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'max' => 100, 'label' => ['Anzahl der Artikel', 'Number of products'], 'visibleWhen' => self::LAST_ARTICLES],
                'lastarticles_time' => ['options' => ['allowDecimals' => false], 'min' => 0, 'label' => ['Speichern für (Tage)', 'Keep for (days)'], 'visibleWhen' => self::LAST_ARTICLES],
                'lastarticles_controller' => ['label' => ['Seiten mit der Anzeige', 'Pages with the display'], 'help' => ['Technische Namen der Seiten, durch Komma getrennt, z. B. index, listing, detail.', 'Technical names of the pages separated by commas, e.g. index, listing, detail.'], 'visibleWhen' => self::LAST_ARTICLES],
            ],
        ],
        'AdvancedMenu' => [
            'intro' => ['Das Menü klappt beim Überfahren einer Kategorie auf und zeigt die Unterkategorien.', 'The menu opens when the pointer is over a category and shows the subcategories.'],
            'groups' => ['cache' => ['label' => ['Zwischenspeicher', 'Cache'], 'collapsed' => true]],
            'fields' => [
                'show' => ['label' => ['Aufklappmenü anzeigen', 'Show the drop-down menu']],
                'levels' => ['type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'max' => 10, 'label' => ['Ebenen von Unterkategorien', 'Levels of subcategories'], 'visibleWhen' => self::MENU],
                'caching' => ['group' => 'cache', 'label' => ['Menü zwischenspeichern', 'Cache the menu'], 'visibleWhen' => self::MENU],
                'cachetime' => ['group' => 'cache', 'label' => ['Speichern für', 'Keep for'], 'visibleWhen' => [['field' => 'caching', 'op' => 'eq', 'value' => true]]],
                'includeCustomergroup' => ['group' => 'cache', 'visibleWhen' => [['field' => 'caching', 'op' => 'eq', 'value' => true]]],
            ],
        ],
        'Compare' => [
            'fields' => [
                'compareShow' => ['label' => ['Artikelvergleich anbieten', 'Offer the product comparison']],
                'maxComparisons' => ['options' => ['allowDecimals' => false], 'min' => 1, 'label' => ['Höchstens so viele Artikel vergleichen', 'Compare at most this many products'], 'visibleWhen' => [['field' => 'compareShow', 'op' => 'eq', 'value' => true]]],
            ],
        ],
        'Frontend30' => [
            'intro' => ['Wie Artikel in Kategorien und Listen erscheinen.', 'How products appear in categories and lists.'],
            'groups' => [
                'list' => ['label' => ['Listen', 'Lists']],
                'price' => ['label' => ['Günstigster Preis („ab“)', 'Lowest price ("from")']],
                'manufacturer' => ['label' => ['Herstellerseiten', 'Manufacturer pages']],
                'expert' => ['label' => ['Erweitert', 'Advanced'], 'collapsed' => true],
            ],
            'fields' => [
                'defaultListingSorting' => ['group' => 'list', 'label' => ['Sortierung zu Beginn', 'Sorting at the beginning'], 'help' => ['Gilt für Kategorien ohne eigene Sortierung.', 'For categories without a sorting of their own.']],
                'articlesperpage' => ['group' => 'list', 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'label' => ['Artikel pro Seite', 'Products per page']],
                'numberarticlestoshow' => ['group' => 'list', 'pattern' => self::PAGE_SIZES, 'label' => ['Auswahl der Artikel pro Seite', 'Choice of products per page'], 'help' => ['Zahlen, durch | getrennt, z. B. 12|24|36|48.', 'Numbers separated by |, e.g. 12|24|36|48.']],
                'maxStoreFrontLimit' => ['group' => 'list', 'options' => ['allowDecimals' => false], 'min' => 1, 'label' => ['Höchstens so viele Artikel pro Seite', 'At most this many products per page'], 'help' => ['Schützt vor sehr langen, langsamen Seiten.', 'Protects against very long, slow pages.']],
                'displayListingBuyButton' => ['group' => 'list', 'label' => ['Kaufen-Schaltfläche in Listen anzeigen', 'Show the buy button in lists']],
                'categorydetaillink' => ['group' => 'list', 'label' => ['Bei nur einem Artikel direkt zum Artikel springen', 'Go straight to the product if there is only one']],
                'forceArticleMainImageInListing' => ['group' => 'list'],
                'hide_categories_in_offcanvas' => ['group' => 'list'],
                'calculateCheapestPriceWithMinPurchase' => ['group' => 'price'],
                'useLastGraduationForCheapestPrice' => ['group' => 'price'],
                'manufacturerProductBoxLayout' => ['group' => 'manufacturer', 'preview' => 'product-box', 'label' => ['Darstellung der Artikel', 'Display of the products']],
                'categorytemplates' => ['group' => 'expert', 'label' => ['Eigene Listen-Templates', 'Own list templates'], 'help' => ['Dateien des Themes zur Auswahl an der Kategorie: „datei.tpl:Name“, durch Semikolon getrennt.', 'Files of the theme to choose from in the category: "file.tpl:Name", separated by semicolons.']],
                'moveBatchModeEnabled' => ['group' => 'expert', 'label' => ['Kategorien ohne sofortige Neuberechnung verschieben', 'Move categories without immediate recalculation'], 'help' => ['Schneller bei sehr vielen Kategorien. Danach muss der Kategoriebaum im Modul „Cache/Performance“ neu aufgebaut werden.', 'Faster with very many categories. Afterwards the category tree has to be rebuilt in the module "Cache/performance".']],
            ],
        ],
        'Frontend76' => [
            'intro' => ['Wann ein Artikel als „Neu“ oder „Topseller“ gekennzeichnet wird.', 'When a product is marked as "new" or "top seller".'],
            'fields' => [
                'markasnew' => ['type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0, 'label' => ['„Neu“ anzeigen (Tage nach dem Einstelldatum)', 'Show "new" (days after the release date)']],
                'markastopseller' => ['type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0, 'label' => ['„Topseller“ anzeigen ab (Verkäufe)', 'Show "top seller" from (sales)']],
                'chartrange' => ['options' => ['allowDecimals' => false], 'min' => 1, 'label' => ['Anzahl der Artikel in der Topseller-Liste', 'Number of products in the top seller list']],
                'chartinterval' => ['type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'label' => ['Verkäufe der letzten Tage berücksichtigen', 'Consider the sales of the last days']],
            ],
        ],
        'Frontend77' => [
            'fields' => [
                'maxcrosssimilar' => ['type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0, 'label' => ['Höchstzahl ähnlicher Artikel', 'Largest number of similar products']],
                'maxcrossalsobought' => ['type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0, 'label' => ['Höchstzahl „Kunden kauften auch“', 'Largest number of "customers also bought"']],
                'similarlimit' => ['type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0, 'label' => ['Ähnliche Artikel automatisch ermitteln (Anzahl)', 'Find similar products automatically (number)'], 'help' => ['Nur wenn am Artikel keine ähnlichen Artikel hinterlegt sind. 0: keine automatischen Vorschläge.', 'Only if the product has no similar products of its own. 0: no automatic suggestions.']],
            ],
        ],
        'Recommendation' => [
            'intro' => ['Empfehlungen auf der Artikelseite.', 'Recommendations on the product page.'],
            'groups' => [
                'bought' => ['label' => ['Kunden kauften auch', 'Customers also bought']],
                'viewed' => ['label' => ['Kunden schauten sich auch an', 'Customers also viewed']],
                'tell' => ['label' => ['Weiterempfehlen', 'Recommend to a friend']],
            ],
            'fields' => [
                'alsoBoughtShow' => ['group' => 'bought', 'label' => ['Anzeigen', 'Show']],
                'alsoBoughtPerPage' => ['group' => 'bought', 'options' => ['allowDecimals' => false], 'min' => 1, 'label' => ['Artikel nebeneinander', 'Products side by side'], 'visibleWhen' => self::BOUGHT],
                'alsoBoughtMaxPages' => ['group' => 'bought', 'options' => ['allowDecimals' => false], 'min' => 1, 'label' => ['Höchstens so oft blättern', 'Largest number of pages'], 'visibleWhen' => self::BOUGHT],
                'similarViewedShow' => ['group' => 'viewed', 'label' => ['Anzeigen', 'Show']],
                'similarViewedPerPage' => ['group' => 'viewed', 'options' => ['allowDecimals' => false], 'min' => 1, 'label' => ['Artikel nebeneinander', 'Products side by side'], 'visibleWhen' => self::VIEWED],
                'similarViewedMaxPages' => ['group' => 'viewed', 'options' => ['allowDecimals' => false], 'min' => 1, 'label' => ['Höchstens so oft blättern', 'Largest number of pages'], 'visibleWhen' => self::VIEWED],
                'showTellAFriend' => ['group' => 'tell', 'label' => ['Artikel per E-Mail weiterempfehlen lassen', 'Let visitors recommend products by e-mail'], 'help' => ['Empfehlungs-E-Mails ohne Einwilligung des Empfängers können unzulässige Werbung sein. Lass das rechtlich prüfen.', 'Recommendation e-mails without the consent of the recipient may be unlawful advertising. Have this checked by a lawyer.']],
            ],
        ],
        'Rating' => [
            'intro' => ['Kundenbewertungen auf der Artikelseite.', 'Customer reviews on the product page.'],
            'groups' => [
                'reviews' => ['label' => ['Bewertungen', 'Reviews']],
                'reminder' => ['label' => ['Erinnerung per E-Mail', 'Reminder by e-mail'], 'help' => ['Braucht den Cronjob „Artikelbewertung per eMail“ und die Einwilligung der Kunden.', 'Needs the cronjob "Artikelbewertung per eMail" and the consent of the customers.']],
            ],
            'fields' => [
                'votedisable' => ['group' => 'reviews', 'label' => ['Bewertungen ausblenden', 'Hide reviews'], 'help' => ['An: Kunden sehen und schreiben keine Bewertungen mehr. Vorhandene bleiben gespeichert.', 'On: customers no longer see or write reviews. Existing ones stay stored.']],
                'voteunlock' => ['group' => 'reviews', 'label' => ['Bewertungen vor dem Veröffentlichen prüfen', 'Check reviews before they are published']],
                'nuevo5VoteRestriction' => ['group' => 'reviews'],
                'displayOnlySubShopVotes' => ['group' => 'reviews', 'label' => ['Nur Bewertungen aus diesem Shop anzeigen', 'Show only reviews from this shop'], 'help' => ['Aus: Auch Bewertungen aus deinen anderen Shops erscheinen.', 'Off: reviews from your other shops appear too.']],
                'votesendcalling' => ['group' => 'reminder', 'label' => ['Kunden an die Bewertung erinnern', 'Remind customers to write a review']],
                'votecallingtime' => ['group' => 'reminder', 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'label' => ['Tage nach der Bestellung', 'Days after the order'], 'visibleWhen' => [['field' => 'votesendcalling', 'op' => 'eq', 'value' => true]]],
            ],
        ],
        'Blog' => [
            'groups' => [
                'product' => ['label' => ['Blogartikel auf der Artikelseite', 'Blog articles on the product page'], 'help' => ['Welche Blogartikel zu einem Artikel gehören, legst du im Blogartikel oder auf der Seite des Artikels fest.', 'You choose the blog articles of a product in the blog article or on the page of the product.']],
                'comments' => ['label' => ['Kommentare', 'Comments']],
            ],
            'fields' => [
                'nuevo5ProductBlogActive' => ['group' => 'product', 'label' => ['Anzeigen', 'Show'], 'help' => ['Zeigt unter dem Artikel die Blogartikel, denen er zugeordnet ist.', 'Shows the blog articles the product is assigned to below the product.']],
                'nuevo5ProductBlogLimit' => ['group' => 'product', 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'max' => 12, 'label' => ['Höchstens so viele', 'Largest number'], 'visibleWhen' => self::PRODUCT_BLOG],
                'nuevo5ProductBlogSorting' => ['group' => 'product', 'label' => ['Reihenfolge', 'Order'], 'type' => 'select', 'choices' => [['newest', ['Neueste zuerst', 'Newest first']], ['oldest', ['Älteste zuerst', 'Oldest first']], ['popular', ['Meistgelesene zuerst', 'Most read first']]], 'visibleWhen' => self::PRODUCT_BLOG],
                'displayOnlySubShopBlogComments' => ['group' => 'comments', 'label' => ['Nur Kommentare aus diesem Shop anzeigen', 'Show only comments from this shop'], 'help' => ['Aus: Auch Kommentare aus deinen anderen Shops erscheinen.', 'Off: comments from your other shops appear too.']],
            ],
        ],
        'Media' => [
            'fields' => ['thumbnailNoiseFilter' => ['label' => ['Vorschaubilder glätten', 'Smooth thumbnails'], 'help' => ['Entfernt Bildfehler beim Erzeugen von Vorschaubildern. Das dauert länger und braucht mehr Speicher. Vorhandene Vorschaubilder ändern sich erst, wenn du sie neu erzeugst.', 'Removes image errors when thumbnails are created. This takes longer and needs more memory. Existing thumbnails change only when you create them again.']]],
        ],
        'Captcha' => [
            'intro' => ['Schutz der Formulare vor automatischen Eingaben (Spam). Registrierung, Newsletter und Passwort-Formular haben eigene Einstellungen.', 'Protection of the forms against automatic input (spam). Registration, newsletter and password form have settings of their own.'],
            'fields' => [
                'captchaMethod' => ['label' => ['Schutz für Kommentare und Kontaktformulare', 'Protection for comments and contact forms']],
                'noCaptchaAfterLogin' => ['label' => ['Angemeldete Kunden nicht prüfen', 'Do not check signed-in customers']],
                'captchaColor' => ['label' => ['Schriftfarbe im Bild (Rot, Grün, Blau)', 'Text colour in the image (red, green, blue)'], 'pattern' => '/^\s*(25[0-5]|2[0-4]\d|1?\d?\d)\s*(,\s*(25[0-5]|2[0-4]\d|1?\d?\d)\s*){2}$/D', 'preview' => 'rgb', 'help' => ['Drei Zahlen von 0 bis 255, z. B. 51,51,51 für Dunkelgrau. Achte auf guten Kontrast.', 'Three numbers from 0 to 255, e.g. 51,51,51 for dark grey. Take care of a good contrast.']],
            ],
        ],
        'passwordReset' => ['fields' => ['passwordResetCaptcha' => ['label' => ['Schutz des Formulars „Passwort vergessen“', 'Protection of the form "forgot password"']]]],
        'notificationCaptchaConfig' => ['fields' => ['notificationCaptchaConfig' => ['label' => ['Schutz des Formulars „Benachrichtigen, wenn verfügbar“', 'Protection of the form "notify me when available"']]]],
        'Frontend33' => [
            'intro' => ['Welche Angaben Kunden bei der Registrierung machen und wie sie sich anmelden. Frage nur ab, was du brauchst: Jedes Feld kostet Bestellungen.', 'What customers enter when they register and how they sign in. Ask only for what you need: every field costs orders.'],
            'groups' => [
                'register' => ['label' => ['Registrierung', 'Registration']],
                'person' => ['label' => ['Angaben zur Person', 'Personal details']],
                'address' => ['label' => ['Anschrift', 'Address']],
                'login' => ['label' => ['Passwort und Anmeldung', 'Password and sign-in']],
                'payment' => ['label' => ['Zahlungsart zu Beginn', 'Payment method at the beginning']],
                'numbers' => ['label' => ['Kundennummer und Newsletter', 'Customer number and newsletter']],
                'partner' => ['label' => ['Partnerprogramm', 'Partner program']],
                'cart' => ['label' => ['Warenkorb und Sitzung', 'Shopping cart and session'], 'collapsed' => true],
            ],
            'fields' => [
                'noaccountdisable' => ['group' => 'register', 'label' => ['Bestellen ohne Kundenkonto abschalten', 'Switch off ordering without an account'], 'help' => ['Viele Kunden bestellen lieber als Gast.', 'Many customers prefer to order as a guest.']],
                'showCompanySelectField' => ['group' => 'register', 'label' => ['Auswahl „Privat- oder Firmenkunde“ anzeigen', 'Show the choice "private or business customer"']],
                'vatcheckrequired' => ['group' => 'register', 'label' => ['USt-IdNr. für Firmen als Pflichtfeld', 'VAT ID required for companies']],
                'doubleemailvalidation' => ['group' => 'register', 'label' => ['E-Mail-Adresse zweimal eingeben lassen', 'Ask for the e-mail address twice'], 'help' => ['Verhindert Tippfehler.', 'Prevents typing errors.']],
                'nuevo5PartnerPermanent' => ['group' => 'partner', 'label' => ['Geworbene Kunden dauerhaft dem Partner zuordnen', 'Assign referred customers to the partner permanently'], 'help' => ['Registriert sich jemand nach dem Klick auf einen Partnerlink, zählen auch seine späteren Bestellungen für diesen Partner, ohne neuen Klick und ohne zeitliche Grenze. Achtung: Du zahlst dadurch mehr Provision. Bestellt der Kunde über den Link eines anderen Partners, zählt diese Bestellung für den anderen. Die Einstellung gilt nur für Kunden, die sich nach dem Einschalten registrieren. Schaltest du sie wieder aus, bleiben bereits zugeordnete Kunden zugeordnet. Partner, deren Code nur aus Ziffern besteht, bekommen ihre Kunden wie bisher auch ohne diese Einstellung dauerhaft.', 'If somebody registers after opening the link of a partner, their later orders count for this partner as well, without another click and without a time limit. Note: you pay more commission this way. If the customer orders with the link of another partner, that order counts for the other one. The setting applies only to customers who register after you switch it on. If you switch it off again, customers already assigned stay assigned. Partners whose code consists of digits only get their customers permanently even without this setting, as before.']],
                'registerCaptcha' => ['group' => 'register', 'label' => ['Schutz vor automatischen Registrierungen', 'Protection against automatic registrations']],
                'shopsalutations' => ['group' => 'person', 'label' => ['Anreden', 'Salutations'], 'pattern' => '/^[^<>"\']*[^<>"\',\s][^<>"\']*$/Du', 'required' => true, 'help' => ['Kürzel, durch Komma getrennt, z. B. mr,ms,not_defined. Für jedes neue Kürzel legt der Shop einen Textbaustein in „frontend/salutation“ an; trage dort die sichtbare Bezeichnung ein.', 'Short names separated by commas, e.g. mr,ms,not_defined. The shop creates a text module in "frontend/salutation" for every new one; enter the visible name there.']],
                'shopSalutationRequired' => ['group' => 'person', 'label' => ['Anrede ist Pflicht', 'Salutation is required']],
                'displayprofiletitle' => ['group' => 'person', 'label' => ['Titel abfragen (Dr., Prof. …)', 'Ask for the title (Dr, Prof …)']],
                'showphonenumberfield' => ['group' => 'person', 'label' => ['Telefonnummer abfragen', 'Ask for the phone number']],
                'requirePhoneField' => ['group' => 'person', 'label' => ['Telefonnummer ist Pflicht', 'Phone number is required'], 'visibleWhen' => [['field' => 'showphonenumberfield', 'op' => 'eq', 'value' => true]]],
                'showbirthdayfield' => ['group' => 'person', 'label' => ['Geburtsdatum abfragen', 'Ask for the date of birth']],
                'requirebirthdayfield' => ['group' => 'person', 'label' => ['Geburtsdatum ist Pflicht', 'Date of birth is required'], 'visibleWhen' => [['field' => 'showbirthdayfield', 'op' => 'eq', 'value' => true]]],
                'birthdaySingleField' => ['group' => 'person', 'visibleWhen' => [['field' => 'showbirthdayfield', 'op' => 'eq', 'value' => true]]],
                'showAdditionAddressLine1' => ['group' => 'address', 'label' => ['Adresszusatz 1 abfragen', 'Ask for address line 1']],
                'requireAdditionAddressLine1' => ['group' => 'address', 'label' => ['Adresszusatz 1 ist Pflicht', 'Address line 1 is required'], 'visibleWhen' => [['field' => 'showAdditionAddressLine1', 'op' => 'eq', 'value' => true]]],
                'showAdditionAddressLine2' => ['group' => 'address', 'label' => ['Adresszusatz 2 abfragen', 'Ask for address line 2']],
                'requireAdditionAddressLine2' => ['group' => 'address', 'label' => ['Adresszusatz 2 ist Pflicht', 'Address line 2 is required'], 'visibleWhen' => [['field' => 'showAdditionAddressLine2', 'op' => 'eq', 'value' => true]]],
                'showZipBeforeCity' => ['group' => 'address', 'label' => ['Postleitzahl vor dem Ort anzeigen', 'Show the postcode before the city'], 'help' => ['In Deutschland üblich; in anderen Ländern steht sie oft dahinter.', 'Usual in Germany; in other countries it often comes after the city.']],
                'minpassword' => ['group' => 'login', 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 4, 'max' => 100, 'label' => ['Mindestlänge des Passworts', 'Minimum length of the password'], 'help' => ['Empfohlen: mindestens 8 Zeichen.', 'Recommended: at least 8 characters.']],
                'doublepasswordvalidation' => ['group' => 'login', 'label' => ['Passwort zweimal eingeben lassen', 'Ask for the password twice']],
                'accountPasswordCheck' => ['group' => 'login', 'label' => ['Beim Ändern das bisherige Passwort abfragen', 'Ask for the current password on a change'], 'confirm' => ['Ohne diese Abfrage kann jeder mit Zugriff auf ein offenes Kundenkonto Passwort und E-Mail-Adresse ändern.', 'Without this question, anybody with access to an open customer account can change password and e-mail address.'], 'confirmValue' => false],
                'useSltCookie' => ['group' => 'login', 'label' => ['Kunden wiedererkennen', 'Recognise customers']],
                'defaultpayment' => ['group' => 'payment', 'label' => ['Vorausgewählte Zahlungsart', 'Preselected payment method'], 'help' => ['Neue Kunden starten mit dieser Zahlungsart.', 'New customers start with this payment method.']],
                'paymentdefault' => ['group' => 'payment', 'type' => 'select', 'options' => ['store' => 'base.Payment', 'valueField' => 'id'], 'label' => ['Ersatz-Zahlungsart', 'Fallback payment method'], 'help' => ['Gilt, wenn die gewählte Zahlungsart für eine Bestellung nicht erlaubt ist. Nimm eine, die immer verfügbar ist, z. B. Vorkasse.', 'Used if the chosen payment method is not allowed for an order. Choose one that is always available, e.g. prepayment.']],
                'shopwaremanagedcustomernumbers' => ['group' => 'numbers', 'label' => ['Kundennummern automatisch vergeben', 'Assign customer numbers automatically'], 'help' => ['Aus, wenn eine Warenwirtschaft die Nummern vergibt.', 'Off if an ERP system assigns the numbers.']],
                'newsletterdefaultgroup' => ['group' => 'numbers', 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'label' => ['Newsletter-Gruppe für Kunden (ID)', 'Newsletter group for customers (ID)'], 'help' => ['Kunden, die den Newsletter bestellen, kommen in diese Empfängergruppe. Die ID steht im Modul „Newsletter“.', 'Customers who subscribe to the newsletter get into this group. The ID is in the module "Newsletter".']],
                'migrateCartAfterLogin' => ['group' => 'cart'],
                'shareSessionBetweenLanguageShops' => ['group' => 'cart'],
            ],
        ],
        'Frontend60' => [
            'intro' => ['Kopien von E-Mails an dich sowie Kopf- und Fußbereich aller E-Mails des Shops.', 'Copies of e-mails to you, and the header and footer of all e-mails of the shop.'],
            'groups' => [
                'copies' => ['label' => ['Kopien an den Shopbetreiber', 'Copies to the shop owner']],
                'html' => ['label' => ['Kopf und Fuß (HTML)', 'Header and footer (HTML)'], 'help' => ['Platzhalter in geschweiften Klammern ersetzt der Shop beim Versand, z. B. {config name=shopName} durch den Namen des Shops.', 'The shop replaces placeholders in braces when it sends an e-mail, e.g. {config name=shopName} with the name of the shop.']],
                'plain' => ['label' => ['Kopf und Fuß (nur Text)', 'Header and footer (text only)'], 'help' => ['Für E-Mail-Programme, die kein HTML anzeigen.', 'For e-mail programs that do not show HTML.']],
            ],
            'fields' => [
                'no_order_mail' => ['group' => 'copies', 'label' => ['Keine Kopie der Bestellbestätigung an mich', 'No copy of the order confirmation to me']],
                'send_confirm_mail' => ['group' => 'copies', 'label' => ['Kopie der Registrierungsbestätigung an mich', 'Copy of the registration confirmation to me']],
                'orderstatemailack' => ['group' => 'copies', 'format' => 'email', 'label' => ['Kopie der Status-E-Mails an', 'Copy of the status e-mails to'], 'help' => ['E-Mail-Adresse für eine Blindkopie. Leer: keine Kopie.', 'E-mail address for a blind copy. Empty: no copy.']],
                'emailheaderhtml' => ['group' => 'html', 'preview' => 'html', 'label' => ['Kopfbereich', 'Header']],
                'emailfooterhtml' => ['group' => 'html', 'preview' => 'html', 'label' => ['Fußbereich', 'Footer'], 'help' => ['Hier gehören die Pflichtangaben deines Unternehmens hin.', 'The mandatory details of your company belong here.']],
                'emailheaderplain' => ['group' => 'plain', 'label' => ['Kopfbereich', 'Header']],
                'emailfooterplain' => ['group' => 'plain', 'label' => ['Fußbereich', 'Footer']],
            ],
        ],
    ];

    private const CHECKOUT = [
        'Frontend79' => [
            'intro' => ['Anzeige der Artikelseite, des Warenkorbs und der Lagerbestände.', 'Display of the product page, the shopping cart and the stock.'],
            'groups' => [
                'cart' => ['label' => ['Warenkorb', 'Shopping cart']],
                'stock' => ['label' => ['Lagerbestand und Lieferzeit', 'Stock and delivery time']],
                'inquiry' => ['label' => ['Individuelles Angebot', 'Individual quote']],
                'tax' => ['label' => ['Steuern und Rundung', 'Taxes and rounding'], 'help' => ['Stimme Änderungen mit deiner Steuerberatung ab.', 'Agree changes with your tax adviser.']],
                'expert' => ['label' => ['Artikelseite und Templates', 'Product page and templates'], 'collapsed' => true],
            ],
            'fields' => [
                'basketShowCalculation' => ['group' => 'cart', 'label' => ['Versandkosten im Warenkorb berechnen lassen', 'Let customers calculate shipping costs in the cart']],
                'showShippingCostsOffCanvas' => ['group' => 'cart', 'label' => ['Versandkosten im seitlichen Warenkorb berechnen lassen', 'Let customers calculate shipping costs in the side cart']],
                'show_all_countries' => ['group' => 'cart'],
                'showVoucherModeForCart' => ['group' => 'cart', 'label' => ['Gutscheinfeld im Warenkorb', 'Voucher field in the cart']],
                'clearBasketAfterLogout' => ['group' => 'cart'],
                'maxpurchase' => ['group' => 'cart', 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'label' => ['Höchste Menge je Artikel', 'Largest quantity per product'], 'help' => ['Gilt für Artikel ohne eigene Höchstmenge.', 'For products without a limit of their own.']],
                'basketshippinginfo' => ['group' => 'stock', 'label' => ['Lieferzeit im Warenkorb anzeigen', 'Show the delivery time in the cart']],
                'notavailable' => ['group' => 'stock', 'label' => ['Text für nicht verfügbare Artikel', 'Text for products that are not available']],
                'instockinfo' => ['group' => 'stock', 'label' => ['Hinweis, wenn die Menge den Bestand übersteigt', 'Notice if the quantity exceeds the stock']],
                'hideNoInStock' => ['group' => 'stock', 'label' => ['Abverkaufsartikel ohne Bestand ausblenden', 'Hide clearance products without stock']],
                'deactivatebasketonnotification' => ['group' => 'stock', 'label' => ['Kaufen-Schaltfläche durch E-Mail-Benachrichtigung ersetzen', 'Replace the buy button with the e-mail notification'], 'help' => ['Für Artikel ohne Bestand, bei denen sich Kunden benachrichtigen lassen können.', 'For products without stock whose customers can be notified.']],
                'inquiryvalue' => ['group' => 'inquiry', 'type' => 'number', 'min' => 0, 'label' => ['Anbieten ab Warenkorbwert', 'Offer from this value of the cart'], 'help' => ['Ab diesem Betrag zeigt der Warenkorb den Link zum Anfrageformular. 0: nie.', 'From this amount the cart shows the link to the request form. 0: never.']],
                'inquiryid' => ['group' => 'inquiry', 'type' => 'select', 'options' => ['store' => 'base.Form', 'valueField' => 'id'], 'label' => ['Anfrageformular', 'Request form']],
                'roundNetAfterTax' => ['group' => 'tax'],
                'proportionalTaxCalculation' => ['group' => 'tax', 'label' => ['Steuer von Versand, Rabatt und Zuschlag anteilig berechnen', 'Calculate the tax of shipping, discounts and surcharges proportionally'], 'help' => ['Bei Artikeln mit verschiedenen Steuersätzen im Warenkorb werden diese Beträge im Verhältnis aufgeteilt.', 'If the cart has products with different tax rates, these amounts are divided in proportion.'], 'confirm' => ['Das ändert, wie die Steuer in neuen Bestellungen und auf Rechnungen berechnet wird.', 'This changes how the tax is calculated in new orders and on invoices.']],
                'usezoomplus' => ['group' => 'expert', 'label' => ['Bilder auf der Artikelseite vergrößern', 'Enlarge images on the product page']],
                'detailtemplates' => ['group' => 'expert', 'label' => ['Templates für Artikelseiten', 'Templates for product pages'], 'help' => ['Dateien des Themes zur Auswahl am Artikel: „datei.tpl:Name“, durch Semikolon getrennt.', 'Files of the theme to choose from in the product: "file.tpl:Name", separated by semicolons.']],
                'blogdetailtemplates' => ['group' => 'expert', 'label' => ['Templates für Blogartikel', 'Templates for blog articles'], 'help' => ['Aufbau wie bei den Artikelseiten.', 'Same format as for the product pages.']],
            ],
        ],
        'Checkout' => [
            'intro' => ['Was Kunden auf der letzten Seite vor dem Bestellen sehen. Einiges davon ist gesetzlich vorgeschrieben.', 'What customers see on the last page before they order. Some of it is required by law.'],
            'groups' => [
                'legal' => ['label' => ['Rechtliche Hinweise', 'Legal notices'], 'help' => ['Schalte hier nur etwas aus, wenn du es rechtlich geprüft hast.', 'Switch something off only if you have checked the legal position.']],
                'display' => ['label' => ['Zusätzliche Anzeigen', 'Additional displays']],
                'order' => ['label' => ['Ablauf', 'Process']],
                'features' => ['label' => ['Wesentliche Merkmale der Artikel', 'Main features of the products'], 'collapsed' => true],
            ],
            'fields' => [
                'revocationNotice' => ['group' => 'legal', 'confirm' => ['Ohne Widerrufsbelehrung drohen Abmahnungen und eine längere Widerrufsfrist.', 'Without the revocation notice you risk warnings and a longer revocation period.'], 'confirmValue' => false],
                'nuevo5WithdrawalFunction' => ['group' => 'legal', 'confirm' => ['Für Verkäufe an Verbraucher ist die Widerrufsfunktion gesetzlich vorgeschrieben. Schalte sie nur aus, wenn dieser Shop nicht an Verbraucher verkauft.', 'The withdrawal function is required by law for sales to consumers. Switch it off only if this shop does not sell to consumers.'], 'confirmValue' => false],
                'showEsdWarning' => ['group' => 'legal', 'label' => ['Zustimmung zum Verlust des Widerrufsrechts bei Downloads abfragen', 'Ask for consent to losing the right of withdrawal for downloads']],
                'serviceAttrField' => ['group' => 'legal', 'label' => ['Freitextfeld für Dienstleistungen', 'Free text field for services'], 'help' => ['Name des Artikel-Freitextfelds, z. B. attr1. Ist es am Artikel gefüllt, fragt die Kasse auch für Dienstleistungen die Zustimmung ab.', 'Name of the free text field of the product, e.g. attr1. If it is filled in, the checkout also asks for the consent for services.']],
                'countryNotice' => ['group' => 'legal', 'label' => ['Hinweis des Lieferlands anzeigen', 'Show the notice of the delivery country'], 'help' => ['Text aus den Einstellungen des Landes.', 'Text from the settings of the country.']],
                'nettoNotice' => ['group' => 'legal', 'label' => ['Hinweis bei Bestellungen ohne Mehrwertsteuer', 'Notice for orders without VAT']],
                'bankConnection' => ['group' => 'display', 'label' => ['Hinweis zur Bankverbindung anzeigen', 'Show the note on the bank details']],
                'additionalFreeText' => ['group' => 'display', 'label' => ['Eigenen Hinweis anzeigen', 'Show an own notice'], 'help' => ['Den Text änderst du im Textbaustein „ConfirmTextOrderDefault“.', 'You change the text in the text module "ConfirmTextOrderDefault".']],
                'newsletter' => ['group' => 'display', 'label' => ['Anmeldung zum Newsletter anbieten', 'Offer the subscription to the newsletter']],
                'commentArticle' => ['group' => 'display', 'label' => ['Kommentar und weitere Artikel anbieten', 'Offer comment and further products'], 'help' => ['Kunden können einen Kommentar schreiben und Artikel per Nummer hinzufügen.', 'Customers can write a comment and add products by number.']],
                'showVoucherModeForCheckout' => ['group' => 'display', 'label' => ['Gutscheinfeld an der Kasse', 'Voucher field at the checkout']],
                'premiumArticles' => ['group' => 'display'],
                'detailModal' => ['group' => 'display', 'label' => ['Artikeldetails in einem Fenster öffnen', 'Open product details in a window'], 'help' => ['Kunden verlassen die Kasse dann nicht.', 'Customers do not leave the checkout then.']],
                'always_select_payment' => ['group' => 'order', 'label' => ['Zahlungsart bei jeder Bestellung wählen lassen', 'Let customers choose the payment method for every order']],
                'sendOrderMail' => ['group' => 'order', 'label' => ['Bestellbestätigung verschicken', 'Send the order confirmation'], 'confirm' => ['Kunden erhalten dann keine Bestellbestätigung mehr. Sie ist für Online-Shops gesetzlich vorgeschrieben.', 'Customers then no longer receive an order confirmation. It is required by law for online shops.'], 'confirmValue' => false],
                'alwaysShowMainFeatures' => ['group' => 'features'],
                'mainFeatures' => ['group' => 'features', 'help' => ['Vorlage (Smarty) für die Beschreibung der Artikel an der Kasse. Ein Fehler darin kann die Kasse unbrauchbar machen.', 'Template (Smarty) for the description of the products at the checkout. A mistake can make the checkout unusable.'], 'confirm' => ['Prüfe die Kasse nach dem Speichern: Ein Fehler in der Vorlage verhindert Bestellungen.', 'Check the checkout after saving: a mistake in the template prevents orders.']],
            ],
        ],
        'Frontend71' => [
            'intro' => ['Rabatte und Zuschläge erscheinen in Bestellungen als eigene Position mit diesen Nummern. Eine Warenwirtschaft erkennt sie daran.', 'Discounts and surcharges appear in orders as positions with these numbers. An ERP system recognises them by the number.'],
            'fields' => [
                'discountnumber' => ['label' => ['Rabatt', 'Discount']],
                'surchargenumber' => ['label' => ['Zuschlag für Mindermengen', 'Surcharge for small quantities']],
                'paymentsurchargenumber' => ['label' => ['Zuschlag für die Zahlungsart (prozentual)', 'Surcharge for the payment method (percentage)']],
                'paymentSurchargeAbsoluteNumber' => ['label' => ['Zuschlag für die Zahlungsart (fester Betrag)', 'Surcharge for the payment method (fixed amount)']],
                'shippingdiscountnumber' => ['label' => ['Abschlag auf den Versand', 'Discount on shipping']],
            ],
        ],
        'Frontend93' => [
            'groups' => ['expert' => ['label' => ['Erweitert', 'Advanced'], 'collapsed' => true]],
            'fields' => [
                'premiumshippingnoorder' => ['label' => ['Bestellung verhindern, wenn keine Versandart passt', 'Prevent the order if no shipping method fits'], 'help' => ['Aus: Kunden können auch ohne Versandart bestellen; du klärst den Versand dann selbst.', 'Off: customers can order even without a shipping method; you arrange the shipping yourself.']],
                'premiumshippiungasketselect' => ['rights' => [['shipping', 'sql_rule']], 'type' => 'textarea', 'group' => 'expert', 'label' => ['SQL-Erweiterung für eigene Versandregeln', 'SQL extension for own shipping rules'], 'help' => ['Zusätzliche Spalten der Warenkorb-Abfrage, die eigene Bedingungen von Versandarten verwenden können, z. B. b.has_esd. Ändern lässt sich das nur mit dem Recht für eigenes SQL bei den Versandkosten. Der Shop probiert die Abfrage vor dem Speichern aus.', 'Additional columns of the basket query that own conditions of shipping methods can use, e.g. b.has_esd. Changing them needs the right for own SQL in the shipping costs. The shop tries the query before saving.'], 'confirm' => ['Prüfe nach dem Speichern die Kasse und deine Produktexporte: Beide verwenden diese Abfrage.', 'Check the checkout and your product exports after saving: both use this query.']],
            ],
        ],
        'SEPA' => [
            'intro' => ['Angaben für Zahlungen per SEPA-Lastschrift. Der Shop erstellt daraus das Mandat für den Kunden.', 'Details for payments by SEPA direct debit. The shop uses them for the mandate of the customer.'],
            'groups' => [
                'company' => ['label' => ['Dein Unternehmen', 'Your company']],
                'form' => ['label' => ['Felder für Kunden', 'Fields for customers']],
            ],
            'fields' => [
                'sepaCompany' => ['group' => 'company'],
                'sepaHeaderText' => ['group' => 'company', 'label' => ['Überschrift des Mandats', 'Heading of the mandate']],
                'sepaSellerId' => ['group' => 'company', 'help' => ['Vergibt in Deutschland die Deutsche Bundesbank, z. B. DE98ZZZ09999999999.', 'Assigned by the national bank, e.g. DE98ZZZ09999999999.']],
                'sepaSendEmail' => ['group' => 'company', 'label' => ['Mandat automatisch per E-Mail senden', 'Send the mandate by e-mail automatically']],
                'sepaShowBic' => ['group' => 'form', 'label' => ['BIC abfragen', 'Ask for the BIC']],
                'sepaRequireBic' => ['group' => 'form', 'label' => ['BIC ist Pflicht', 'BIC is required'], 'visibleWhen' => [['field' => 'sepaShowBic', 'op' => 'eq', 'value' => true]]],
                'sepaShowBankName' => ['group' => 'form', 'label' => ['Name der Bank abfragen', 'Ask for the name of the bank']],
                'sepaRequireBankName' => ['group' => 'form', 'label' => ['Name der Bank ist Pflicht', 'Name of the bank is required'], 'visibleWhen' => [['field' => 'sepaShowBankName', 'op' => 'eq', 'value' => true]]],
            ],
        ],
    ];

    private const SEO = [
        'Frontend100' => [
            'intro' => ['Adressen der Seiten und Angaben für Suchmaschinen. Geänderte Adressen gelten erst, wenn die SEO-URLs neu erzeugt sind.', 'Addresses of the pages and details for search engines. Changed addresses apply only after the SEO URLs have been generated again.'],
            'groups' => [
                'missing' => ['label' => ['Seite nicht gefunden', 'Page not found']],
                'search' => ['label' => ['Darstellung in Suchmaschinen', 'Display in search engines']],
                'hreflang' => ['label' => ['Sprachen (hreflang)', 'Languages (hreflang)'], 'help' => ['Sagt Suchmaschinen, welche Sprachfassungen eine Seite hat.', 'Tells search engines which language versions a page has.']],
                'url' => ['label' => ['Aufbau der Adressen', 'Structure of the addresses'], 'help' => ['Vorlagen mit Platzhaltern in geschweiften Klammern. Erzeuge die SEO-URLs nach einer Änderung neu.', 'Templates with placeholders in braces. Generate the SEO URLs again after a change.'], 'collapsed' => true],
                'expert' => ['label' => ['Erweitert', 'Advanced'], 'help' => ['Für die technische Betreuung des Shops.', 'For the technical staff of the shop.'], 'collapsed' => true],
            ],
            'fields' => [
                'PageNotFoundDestination' => ['group' => 'missing', 'label' => ['Diese Seite anzeigen', 'Show this page'], 'help' => ['Wenn jemand eine Adresse aufruft, die es nicht gibt.', 'If somebody opens an address that does not exist.']],
                'PageNotFoundCode' => ['group' => 'missing', 'options' => ['allowDecimals' => false], 'min' => 200, 'max' => 599, 'label' => ['Antwort für Suchmaschinen (HTTP-Status)', 'Answer for search engines (HTTP status)'], 'help' => ['404 ist richtig: Suchmaschinen entfernen die Seite dann.', '404 is right: search engines then remove the page.']],
                'RelatedArticlesOnArticleNotFound' => ['group' => 'missing', 'label' => ['Bei fehlenden Artikeln ähnliche zeigen', 'Show similar products for missing ones']],
                'seometadescription' => ['group' => 'search', 'label' => ['Beschreibung für Suchergebnisse automatisch erzeugen', 'Create the description for search results automatically']],
                'metaDescriptionLength' => ['group' => 'search', 'options' => ['allowDecimals' => false], 'min' => 0],
                'seoSupplier' => ['group' => 'search', 'label' => ['SEO-Angaben der Hersteller verwenden', 'Use the SEO details of the manufacturers']],
                'nuevo5PageHeadline' => ['group' => 'search', 'label' => ['Name der Seite als Überschrift (H1), wenn eine fehlt', 'Name of the page as heading (H1) if there is none'], 'help' => ['Für Startseite, Landingpages, Blog-Übersichten und Kategorien ohne eigene Überschrift. Sichtbar ändert sich nichts, nur Suchmaschinen und Vorlesegeräte erhalten die Überschrift. Ausgeschaltet lassen, wenn deine Einkaufswelten oder dein Theme schon eine H1 enthalten.', 'For the home page, landing pages, blog overviews and categories without a headline of their own. Nothing changes visibly, only search engines and screen readers get the heading. Leave it off if your shopping worlds or your theme already contain an H1.']],
                'seoIndexPaginationLinks' => ['group' => 'search', 'label' => ['Blätterseiten mit prev/next kennzeichnen', 'Mark list pages with prev/next']],
                'hrefLangEnabled' => ['group' => 'hreflang', 'label' => ['Sprachfassungen angeben', 'State the language versions']],
                'hrefLangCountry' => ['group' => 'hreflang', 'label' => ['Sprache und Land angeben', 'State language and country'], 'visibleWhen' => self::HREFLANG, 'help' => ['de-DE statt de. Sinnvoll, wenn du für mehrere Länder derselben Sprache eigene Shops hast.', 'de-DE instead of de. Useful if you have shops for several countries with the same language.']],
                'hrefLangDefaultShop' => ['group' => 'hreflang', 'label' => ['Shop für alle übrigen Sprachen', 'Shop for all other languages'], 'visibleWhen' => self::HREFLANG],
                'hrefLangJustSeoUrl' => ['group' => 'hreflang', 'visibleWhen' => self::HREFLANG],
                'routerarticletemplate' => ['group' => 'url', 'followUp' => 'seo', 'label' => ['Artikel', 'Products'], 'confirm' => self::SEO_CHANGE],
                'routercategorytemplate' => ['group' => 'url', 'followUp' => 'seo', 'label' => ['Kategorien', 'Categories'], 'confirm' => self::SEO_CHANGE],
                'seoSupplierRouteTemplate' => ['group' => 'url', 'followUp' => 'seo', 'label' => ['Hersteller', 'Manufacturers'], 'confirm' => self::SEO_CHANGE],
                'routerblogtemplate' => ['group' => 'url', 'followUp' => 'seo', 'label' => ['Blogartikel', 'Blog articles'], 'confirm' => self::SEO_CHANGE],
                'routercampaigntemplate' => ['group' => 'url', 'followUp' => 'seo', 'label' => ['Landingpages', 'Landing pages'], 'confirm' => self::SEO_CHANGE],
                'seoCustomSiteRouteTemplate' => ['group' => 'url', 'followUp' => 'seo', 'label' => ['Shopseiten', 'Shop pages'], 'confirm' => self::SEO_CHANGE],
                'seoFormRouteTemplate' => ['group' => 'url', 'followUp' => 'seo', 'label' => ['Formulare', 'Forms'], 'confirm' => self::SEO_CHANGE],
                'seostaticurls' => ['group' => 'url', 'followUp' => 'seo', 'label' => ['Weitere Adressen', 'Further addresses'], 'help' => ['Je Zeile die technische Adresse, ein Komma und die gewünschte, z. B. sViewport=note,merkzettel.', 'One line each with the technical address, a comma and the wanted one, e.g. sViewport=note,wishlist.']],
                'routertolower' => ['group' => 'url', 'followUp' => 'seo', 'label' => ['Adressen nur mit Kleinbuchstaben', 'Addresses in lower case only'], 'confirm' => self::SEO_CHANGE],
                'routerremovecategory' => ['group' => 'url', 'label' => ['Nummer der Kategorie aus Artikeladressen entfernen', 'Remove the number of the category from product addresses']],
                'ignore_trailing_slash' => ['group' => 'url'],
                'preferBasePath' => ['group' => 'expert', 'label' => ['„shopware.php“ aus Adressen entfernen', 'Remove "shopware.php" from addresses']],
                'routercache' => ['group' => 'expert', 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0, 'label' => ['Adressen neu erzeugen nach (Sekunden)', 'Generate addresses again after (seconds)'], 'help' => ['86400 Sekunden sind ein Tag.', '86400 seconds are one day.']],
                'seoqueryblacklist' => ['group' => 'expert', 'label' => ['Parameter, deren Seiten nicht in Suchmaschinen sollen', 'Parameters whose pages should not be in search engines'], 'help' => ['Durch Komma getrennt.', 'Separated by commas.']],
                'seoviewportblacklist' => ['group' => 'expert', 'label' => ['Seiten, die nicht in Suchmaschinen sollen', 'Pages that should not be in search engines'], 'help' => ['Technische Namen, durch Komma getrennt.', 'Technical names separated by commas.']],
                'seoqueryalias' => ['group' => 'expert', 'label' => ['Kurznamen für Parameter', 'Short names for parameters'], 'confirm' => self::SEO_CHANGE],
                'seobacklinkwhitelist' => ['group' => 'expert', 'label' => ['Links zu diesen Domains dürfen Suchmaschinen folgen', 'Search engines may follow links to these domains'], 'help' => ['Durch Komma getrennt. Alle anderen Links nach außen erhalten „nofollow“.', 'Separated by commas. All other external links get "nofollow".']],
                'seoremovecomments' => ['group' => 'expert', 'label' => ['Kommentare aus dem HTML entfernen', 'Remove comments from the HTML']],
                'routerlastupdate' => ['locked' => true, 'group' => 'expert', 'label' => ['SEO-URLs zuletzt erzeugt', 'SEO URLs last generated']],
            ],
        ],
    ];

    private const OTHER = [
        'Newsletter' => [
            'fields' => [
                'MailCampaignsPerCall' => ['options' => ['allowDecimals' => false], 'min' => 1, 'label' => ['E-Mails je Durchlauf', 'E-mails per run'], 'help' => ['So viele Newsletter verschickt der Cronjob auf einmal, der Versand im Hintergrund höchstens so viele je Minute. Beachte die Grenzen deines E-Mail-Anbieters.', 'The cronjob sends this many newsletters at once, sending in the background at most this many per minute. Mind the limits of your e-mail provider.']],
                'newsletterCaptcha' => ['label' => ['Schutz der Newsletter-Anmeldung', 'Protection of the newsletter subscription']],
                'nuevo5NewsletterTracking' => ['label' => ['Öffnungen und Klicks zählen', 'Count opened newsletters and clicks'], 'help' => ['Zählt geöffnete Newsletter und Klicks auf Links und ordnet Bestellungen dem Newsletter zu.', 'Counts opened newsletters and clicks on links and assigns orders to the newsletter.'], 'confirm' => ['Für das Zählen kann eine Einwilligung der Empfänger nötig sein. Ob das bei dir so ist, musst du selbst rechtlich prüfen.', 'Counting may require the consent of the recipients. Whether it does in your case is for you to check legally.'], 'confirmValue' => true],
                'nuevo5NewsletterDeliveryDays' => ['label' => ['Zustelldaten je Empfänger aufbewahren (Tage)', 'Keep delivery data of each recipient (days)'], 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0, 'help' => ['So viele Tage nach dem Ende des Versands ersetzt der tägliche Cronjob „Alte Läufe aufräumen“ die Zustelldaten der einzelnen Empfänger durch Summen. Die Auswertung zeigt weiter dieselben Zahlen. Danach lässt sich der Newsletter nicht mehr erneut verschicken, nur noch duplizieren. 0 = nie.', 'This many days after the end of the sending, the daily cronjob "Clean up old runs" replaces the delivery data of the single recipients by sums. The evaluation shows the same numbers as before. After that the newsletter cannot be sent again, only duplicated. 0 = never.']],
            ],
        ],
        'MultiEdit' => [
            'intro' => ['Technische Einstellungen für die Massenänderung von Artikeln.', 'Technical settings for changing many products at once.'],
            'fields' => [
                'enableBackup' => ['label' => ['Änderungen rückgängig machen können', 'Allow changes to be undone'], 'help' => ['Speichert vor jeder Massenänderung die alten Werte.', 'Stores the old values before every mass change.'], 'confirm' => ['Massenänderungen lassen sich dann nicht mehr rückgängig machen.', 'Mass changes can then no longer be undone.'], 'confirmValue' => false],
                'clearCache' => ['label' => ['Seiten geänderter Artikel sofort erneuern', 'Renew the pages of changed products at once'], 'help' => ['Bei sehr vielen Artikeln dauert die Änderung länger. Aus: Leere den Cache danach selbst.', 'With very many products the change takes longer. Off: clear the cache yourself afterwards.']],
                'nuevo5MassEditRetentionDays' => ['options' => ['allowDecimals' => false]],
                'addToQueuePerRequest' => ['options' => ['allowDecimals' => false], 'label' => ['Artikel je Anfrage beim Vorbereiten', 'Products per request while preparing'], 'help' => ['Verkleinere die Zahl, wenn Massenänderungen mit einem Fehler abbrechen.', 'Reduce the number if mass changes stop with an error.']],
                'batchItemsPerRequest' => ['options' => ['allowDecimals' => false], 'label' => ['Artikel je Anfrage beim Ändern', 'Products per request while changing'], 'help' => ['Verkleinere die Zahl, wenn Massenänderungen mit einem Fehler abbrechen.', 'Reduce the number if mass changes stop with an error.']],
            ],
        ],
        'Privacy' => [
            'intro' => ['Datenschutzhinweise, Cookies, Bestätigung per E-Mail und Löschfristen. Lass Änderungen rechtlich prüfen.', 'Privacy notices, cookies, confirmation by e-mail and deletion periods. Have changes checked by a lawyer.'],
            'groups' => [
                'notice' => ['label' => ['Hinweise in Formularen', 'Notices in forms']],
                'cookies' => ['label' => ['Cookies', 'Cookies']],
                'optin' => ['label' => ['Bestätigung per E-Mail (Double-Opt-in)', 'Confirmation by e-mail (double opt-in)'], 'help' => ['Kunden bestätigen ihre Adresse über einen Link. So weist du die Einwilligung nach.', 'Customers confirm their address with a link. This lets you prove the consent.']],
                'delete' => ['label' => ['Löschen und Anonymisieren', 'Deletion and anonymisation']],
            ],
            'fields' => [
                'actdprtext' => ['group' => 'notice', 'label' => ['Datenschutzhinweis anzeigen', 'Show the privacy notice']],
                'actdprcheck' => ['group' => 'notice', 'label' => ['Zustimmung per Häkchen verlangen', 'Require consent with a checkbox'], 'visibleWhen' => [['field' => 'actdprtext', 'op' => 'eq', 'value' => true]], 'help' => ['Kunden müssen den Hinweis mit einem Häkchen bestätigen.', 'Customers have to confirm the notice with a checkbox.']],
                'ignoreagb' => ['group' => 'notice', 'label' => ['Häkchen für die AGB an der Kasse weglassen', 'Leave out the checkbox for the terms at the checkout'], 'confirm' => ['Kunden bestätigen deine AGB dann nicht mehr ausdrücklich.', 'Customers then no longer confirm your terms expressly.'], 'confirmValue' => true],
                'newsletterextendedfields' => ['group' => 'notice', 'label' => ['Bei der Newsletter-Anmeldung auch Name und Anschrift abfragen', 'Also ask for name and address when subscribing to the newsletter'], 'help' => ['Datensparsamer ist es, nur die E-Mail-Adresse abzufragen.', 'It is more sparing with data to ask for the e-mail address only.']],
                'show_cookie_note' => ['group' => 'cookies', 'label' => ['Cookie-Hinweis anzeigen', 'Show the cookie notice'], 'confirm' => ['Ohne Hinweis können Besucher nicht über Cookies entscheiden. Das ist nur zulässig, wenn der Shop ausschließlich technisch notwendige Cookies setzt.', 'Without the notice, visitors cannot decide about cookies. This is only allowed if the shop sets nothing but technically necessary cookies.'], 'confirmValue' => false],
                'cookie_note_mode' => ['group' => 'cookies', 'visibleWhen' => self::COOKIE, 'label' => ['Verhalten', 'Behaviour'], 'help' => ['Legt fest, ob Cookies bis zur Entscheidung des Besuchers gesperrt sind.', 'Defines whether cookies are blocked until the visitor decides.']],
                'cookie_show_button' => ['group' => 'cookies', 'visibleWhen' => self::COOKIE],
                'data_privacy_statement_link' => ['group' => 'cookies', 'visibleWhen' => self::COOKIE, 'label' => ['Link zur Datenschutzerklärung', 'Link to the privacy policy'], 'help' => ['Adresse der Seite, z. B. https://deine-domain.de/datenschutz.', 'Address of the page, e.g. https://your-domain.com/privacy.']],
                'cookieTimeout' => ['group' => 'cookies', 'visibleWhen' => self::COOKIE, 'options' => ['allowDecimals' => false], 'min' => 1, 'label' => ['Entscheidung merken (Tage)', 'Remember the decision (days)']],
                'optinnewsletter' => ['group' => 'optin', 'label' => ['Newsletter-Anmeldung', 'Newsletter subscription'], 'confirm' => ['Ohne bestätigte Anmeldung kannst du die Einwilligung in Werbung nicht nachweisen.', 'Without a confirmed subscription you cannot prove the consent to advertising.'], 'confirmValue' => false],
                'optinvote' => ['group' => 'optin', 'label' => ['Bewertungen und Blogkommentare', 'Reviews and blog comments']],
                'optinregister' => ['group' => 'optin', 'label' => ['Registrierung', 'Registration'], 'help' => ['Neue Kunden können erst nach der Bestätigung bestellen.', 'New customers can order only after the confirmation.']],
                'optinaccountless' => ['group' => 'optin', 'label' => ['Bestellung als Gast', 'Order as a guest'], 'help' => ['Gäste können erst nach der Bestätigung bestellen.', 'Guests can order only after the confirmation.']],
                'optintimetodelete' => ['group' => 'optin', 'options' => ['allowDecimals' => false], 'min' => 1, 'label' => ['Nicht bestätigte Anmeldungen löschen nach (Tagen)', 'Delete unconfirmed subscriptions after (days)']],
                'sendRegisterConfirmation' => ['group' => 'optin', 'label' => ['Willkommens-E-Mail nach der Registrierung', 'Welcome e-mail after the registration']],
                'privacyGuestCustomerMonths' => ['group' => 'delete', 'options' => ['allowDecimals' => false], 'min' => 1, 'label' => ['Gäste ohne Bestellung löschen nach (Monaten)', 'Delete guests without an order after (months)'], 'confirm' => self::DELETION],
                'privacyBasketMonths' => ['group' => 'delete', 'options' => ['allowDecimals' => false], 'min' => 1, 'label' => ['Abgebrochene Bestellungen löschen nach (Monaten)', 'Delete abandoned orders after (months)'], 'confirm' => self::DELETION],
                'anonymizeIp' => ['group' => 'delete', 'label' => ['IP-Adressen der Kunden kürzen', 'Shorten the IP addresses of customers']],
            ],
        ],
        'Search' => [
            'fields' => [
                'fuzzysearchlastupdate' => ['locked' => true],
                'searchProductBoxLayout' => ['preview' => 'product-box'],
                'fuzzysearchselectperpage' => ['pattern' => self::PAGE_SIZES],
                'minsearchlenght' => ['type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1],
                'maxlivesearchresults' => ['type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 0],
            ],
        ],
        'Nuevo5LegalInfo' => [
            'groups' => [
                'guarantee' => ['label' => ['Gewährleistung und Garantie', 'Legal guarantee and durability guarantee']],
                'gpsr' => ['label' => ['Produktsicherheit (GPSR)', 'Product safety (GPSR)']],
                'reviews' => ['label' => ['Echtheit von Bewertungen', 'Authenticity of reviews']],
            ],
            'fields' => [
                'nuevo5GuaranteeNoticeActive' => ['group' => 'guarantee'],
                'nuevo5GuaranteeNoticeImage' => ['group' => 'guarantee'],
                'nuevo5GuaranteeNoticeAlt' => ['group' => 'guarantee'],
                'nuevo5GuaranteeLabelActive' => ['group' => 'guarantee'],
                'nuevo5GuaranteeNoticeOrderMail' => ['group' => 'guarantee'],
                'nuevo5GpsrActive' => ['group' => 'gpsr'],
                'nuevo5ReviewAuthenticityMode' => ['group' => 'reviews'],
                'nuevo5ReviewAuthenticityText' => ['group' => 'reviews', 'visibleWhen' => [['field' => 'nuevo5ReviewAuthenticityMode', 'op' => 'eq', 'value' => 'custom']]],
            ],
        ],
    ];

    private const SMTP = [['field' => 'mailer_mailer', 'op' => 'eq', 'value' => 'smtp']];

    private const COOKIE = [['field' => 'show_cookie_note', 'op' => 'eq', 'value' => true]];

    private const HREFLANG = [['field' => 'hrefLangEnabled', 'op' => 'eq', 'value' => true]];

    private const MENU = [['field' => 'show', 'op' => 'eq', 'value' => true]];

    private const LAST_ARTICLES = [['field' => 'lastarticles_show', 'op' => 'eq', 'value' => true]];

    private const BOUGHT = [['field' => 'alsoBoughtShow', 'op' => 'eq', 'value' => true]];

    private const PRODUCT_BLOG = [['field' => 'nuevo5ProductBlogActive', 'op' => 'eq', 'value' => true]];

    private const VIEWED = [['field' => 'similarViewedShow', 'op' => 'eq', 'value' => true]];

    private const WHOLE_NUMBER = ['allowDecimals' => false];

    private const PAGE_SIZES = '/^[1-9]\d{0,4}(\|[1-9]\d{0,4})*$/D';

    private const PROTECTION_OFF = ['Ohne diesen Schutz ist dein Shop leichter angreifbar. Schalte ihn nur auf Anweisung deiner technischen Betreuung aus.', 'Without this protection your shop is easier to attack. Switch it off only if your technical staff tells you to.'];

    private const SEO_CHANGE = ['Geänderte Adressen können Links und Plätze in Suchmaschinen kosten. Erzeuge die SEO-URLs nach dem Speichern neu; die alten Adressen leitet der Shop weiter.', 'Changed addresses can cost links and rankings in search engines. Generate the SEO URLs again after saving; the shop redirects the old addresses.'];

    private const DELETION = ['Der Cronjob löscht die älteren Daten endgültig, falls er aktiv ist.', 'The cronjob deletes the older data for good if it is active.'];

    /**
     * @return array<string, array{
     *     intro?: array{string, string},
     *     groups?: array<string, array{label: array{string, string}, help?: array{string, string}, collapsed?: bool}>,
     *     fields?: array<string, array<string, mixed>>
     * }>
     */
    public static function forms(): array
    {
        return self::BASE + self::SYSTEM + self::PRODUCT + self::STOREFRONT + self::CHECKOUT + self::SEO + self::OTHER;
    }
}
