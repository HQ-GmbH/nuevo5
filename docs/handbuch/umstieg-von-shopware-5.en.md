<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Migrating from Shopware 5 to nuevo5

*German version: [umstieg-von-shopware-5.md](./umstieg-von-shopware-5.md)*

As of: 31 December 2026 · With the migration assistant you move a shop running Shopware 5.7 to nuevo5 yourself, in the browser or on the console. You do not need any programming skills. The assistant checks the shop, backs it up, switches off plugins that do not fit and takes you back to the old state if necessary.

> [!WARNING]
> **nuevo5 is a pre-release and not approved for production use** (see [`README.md`](../../README.md)). There is no stable version yet. The package of a test version is listed under [Releases](https://github.com/HQ-GmbH/nuevo5/releases) as a pre-release once it is published. Try the steps only in a **test copy** of your shop.

## Contents

1. [The most important points in brief](#1-the-most-important-points-in-brief)
2. [Requirements](#2-requirements)
3. [Practise with a test copy first](#3-practise-with-a-test-copy-first)
4. [Uploading the files](#4-uploading-the-files)
5. [Checking the shop](#5-checking-the-shop)
6. [Migrating in the browser](#6-migrating-in-the-browser)
7. [Migrating on the console](#7-migrating-on-the-console)
8. [Checks after the migration](#8-checks-after-the-migration)
9. [Back to the old state](#9-back-to-the-old-state)
10. [If something gets stuck](#10-if-something-gets-stuck)
11. [New backend: where everything is](#11-new-backend-where-everything-is)
12. [Without the assistant: everything by hand](#12-without-the-assistant-everything-by-hand)
13. [Help](#13-help)

## 1. The most important points in brief

- nuevo5 continues to work with your existing database. Items, customers, orders, media, settings and SEO addresses stay where they are.
- Shopware 5.7.20 officially runs up to **PHP 8.2**, nuevo5 runs from **PHP 8.3** onwards. That is why you switch PHP in the middle of the migration, when the assistant tells you to. Not before.
- During the migration, customers see a maintenance page.
- Before the first change, the assistant backs up the files and the database and reads the backup again to verify it. This lets you go back at any time.
- Plugins that do not fit are switched off, not deleted. The shop keeps running without them.

Sequence: upload → check → start → wait → switch PHP → updater → look at the report → clean up.

## 2. Requirements

- **Shopware 5.7.20.** You find the version in the backend under “?” › “About Shopware”. If your version is older, first bring it to 5.7.20 with the Shopware updater.
- **PHP 8.3, 8.4 or 8.5** can be set for the domain at your hosting provider (often under “PHP version” or “PHP settings”). Until the migration, PHP stays on the old version.
- **Database:** MySQL 8.0 or later or MariaDB 10.6 or later, recommended MySQL 8.4 or MariaDB 10.11 ([reasons](../SYSTEMANFORDERUNGEN.en.md#database)). If yours is older, ask your hosting provider for an update and then check your existing shop first. Otherwise the assistant does not start.
- **Disk space** for the backup and the package. The assistant tells you how much. It backs up images and uploaded files only on request, because the migration does not change them.
- **Access to the files** of the shop by FTP, SFTP or the file manager of your hosting provider. SSH is not necessary.
- **A quiet time** without orders, about one hour for a small shop. Inform the people in charge of connected programs such as the ERP system and pause scheduled tasks (cron jobs).
- **Payment:** Payment plugins for Shopware 5 mostly do not run under nuevo5. Find out beforehand how your customers will pay afterwards. Prepayment, invoice and cash on delivery are built in.

## 3. Practise with a test copy first

Practise the migration once with a copy. This shows you which plugins are missing and how long it takes.

1. Create a subdomain at your hosting provider, e.g. `test.dein-shop.de`, with its own directory, its own empty database and the PHP version of your shop. Protect the directory with a password.
2. Copy all files of the shop to it, including hidden ones such as `.htaccess`.
3. Export the database of the shop, e.g. in phpMyAdmin, and import it into the empty one.
4. In the `config.php` **of the copy**, enter the name, user and password of the new database. Check this twice: otherwise the copy works with the data of your real shop.
5. In the database of the copy, table `s_core_shops`, change the columns `host` and `hosts` to the new address. `secure` contains 1 if the subdomain runs over HTTPS.
6. In the copy, empty the directory `var/cache` (delete the subfolders).
7. To keep the copy from sending mail to real customers: do not set up any cron jobs, and in the backend of the copy, under Configuration › Basic settings › Shop settings › Mailers, set the sending method to “file”.

You can run the assistant in the copy as often as you like: afterwards, take the way back and start again.

## 4. Uploading the files

You need two files from the [project's releases on GitHub](https://github.com/HQ-GmbH/nuevo5/releases):

- `nuevo5-<Version>.zip`, the package,
- `nuevo5-umstieg.php`, the assistant.

The file `nuevo5-<Version>.sha256` next to them contains the checksums: if the checksum of the package shown by the assistant matches the line in it, the package is complete and unchanged.

Upload both to the **root directory of the shop**, where `shopware.php` and `config.php` are. The package stays a ZIP file: **do not unpack it** (on the Mac, Safari unpacks downloads by itself; in that case, right-click and download with “Download Linked File As…”). In your FTP program, choose the transfer mode “binary”.

## 5. Checking the shop

Open `https://dein-shop.de/nuevo5-umstieg.php`.

1. The assistant asks for an **access code**. For this it creates the file `nuevo5-umstieg-code.php` next to itself. Open the file by FTP or in the file manager, copy the code and enter it. This way, only people who have access to the files of the shop get in.
2. Click “Shop prüfen” (check shop). This does not change anything in the shop.
3. Read the result:

| Result | Meaning | What you do |
|---|---|---|
| “Fehler” (error) | the migration is not possible like this | fix it, then “Noch einmal prüfen” (check again) |
| “Warnung” (warning) | the migration is possible, but something changes for you | read and decide |
| “In Ordnung” (all right) | fits | nothing |

Every active plugin has its own result with reasons and licence:

- **“geht” (works):** Nothing was found that rules out nuevo5. This is not a promise; try it in the test copy.
- **“geht nach Anpassung” (works after adaptation):** The plugin needs changes. For open source plugins, the tool [“Adapt plugin”](./plugin-anpassen.md) (in German) helps in a test environment, otherwise the manufacturer.
- **“blockiert” (blocked):** The plugin is encrypted or uses something that no longer exists. Ask the manufacturer for a version for nuevo5 or look for a replacement.

Anything that does not fit is ticked to be switched off. If in doubt, leave the tick: a plugin that does not fit can bring down the whole shop. You can switch it on later. The assistant also switches off the payment methods of a plugin that is switched off, so that no customer chooses them; if you have no other payment method, set one up before the migration, e.g. prepayment. Some plugins do not register their payment methods as their own: the migration report names these after the migration; switch them off by hand immediately.

If it says **“Eigene Änderungen an Kerndateien”** (own changes to core files), someone has changed program files of Shopware. nuevo5 replaces them, and the change no longer has any effect afterwards. The assistant names every file. Ask the person who looked after the shop what the change was for; it belongs in a plugin or your own theme.

### What the check looks at

- **Shopware version:** from `engine/Shopware/Kernel.php` and the migrations in the database. Anything other than 5.7.20 is an error, and so is an update that has not been completed. Aborted migrations of earlier updates are reported.
- **Configuration:** If there is a `config_production.php` next to `config.php`, the shop reads only that file. The migration does not start until everything is in `config.php`.
- **Database:** server and version (`FEHLER` (error) for MySQL before 8.0 and MariaDB before 10.6), permissions of the database user (the migrations must be allowed to change tables), size.
- **PHP:** version, required extensions and settings in the PHP version you start the check with. If the check finds `php8.3`, `php8.4` or `php8.5` in the search path, it queries their extensions (only `-v` and `-m`). **What counts is the new PHP version in the web server**: all extensions must be installed there. The command line often has different settings from the web server.
- **Plugins:** list of all installed plugins with manufacturer, source and licence, plus the rules of the tool “Adapt plugin” as far as they work without a network and without the new shop. There are warnings for active plugins that
  - are encrypted (ionCube, SourceGuardian, Zend Guard, phpBolt). They run only with a version from the manufacturer for the new PHP version and the matching loader. Only the manufacturer can adapt encrypted plugins; the check reports them as legacy (Shopware removed the ionCube check from the Plugin Manager with version 5.5). It is best to remove encrypted plugins you no longer need before the migration.
  - are only approved up to an older Shopware version according to `plugin.xml` or `plugin.json`.
  - do not allow a PHP version from 8.3 according to `composer.json`.
  - use the PDF library mPDF directly (nuevo5 creates documents with Dompdf and no longer ships mPDF).
  - create classes in the namespace of the core or replace services of the core (a note, not a reliable detection).
  - are installed in the database, but their files are missing.

  What helps: get a version for PHP 8.3+ from the manufacturer or deactivate the plugin before the migration (backend: Configuration > Plugin Manager, or `php bin/console sw:plugin:deactivate NameDesPlugins`, with the name of the plugin). The shop keeps running without the plugin.
- **Themes:** which themes the shops use, your own themes with inheritance, old templates from Shopware 4 and input fields in your own themes that have only a placeholder and no label (important for accessibility).
- **Shop paths:** whether SEO URLs (categories, shopping worlds, shop pages) or directories in the shop start with `admin`, `admin-api` or `admin-app`. In nuevo5, the new backend is under these paths, and it takes precedence. What helps: change the SEO URL or set your own paths in `config.php`, e.g. `'admin' => ['path' => 'verwaltung', 'api_path' => 'verwaltung-api']`. The check takes into account paths that are already in `config.php`.
- **Proxy or load balancer:** whether the request comes through one and its address is listed below `trustedproxies` in `config.php`. This works only in the browser, that is with the assistant; on the console, the check only names the entry. Details: [section 8](#what-changes-with-nuevo5).
- **Disk space and write permissions:** enough space for the backup and the package; the migration replaces almost all program files, and they must be writable.
- **Changes in nuevo5:** what changes for you (plugin store and update assistant switched off, no tracking, news widget, documents with Dompdf, neutral texts) and which licences are stored in `s_core_licenses`. They are kept during the migration; the local licence mechanism of Shopware 5 continues to work. Complete list in [`CHANGELOG.md`](../../CHANGELOG.md) (in German).
- **Core files:** comparison of all program files with checksums of Shopware 5.7.20. Changed, missing and additional files are named.

## 6. Migrating in the browser

1. Click **“Umstieg starten”** (start migration). The shop now shows a maintenance page. If the check is more than one day old, the assistant wants a new one first.
2. **Wait.** The assistant backs up the files and the database, verifies the backup, switches off plugins and unpacks the package. The page reloads by itself. Depending on the size, this takes from a few minutes to half an hour. You may close the window; later, open the same address and click “Weitermachen” (continue). If you have quit the browser, the assistant asks for the code from `nuevo5-umstieg-code.php` again.
3. **Switch PHP.** When the assistant says “Jetzt PHP umstellen” (switch PHP now), choose PHP 8.3, 8.4 or 8.5 for this domain in the administration area of your hosting provider. This often takes a few minutes to take effect. Then click “Noch einmal prüfen” (check again). If a PHP extension is missing, the assistant names it; switch it on in the same place or ask your hosting provider.
4. **“Updater vorbereiten”** (prepare updater), then **“Updater öffnen”** (open updater). It replaces the files and adapts the database, which takes a few minutes. When it shows “Cleanup”, click “Forward”: this deletes files that only Shopware 5 needed.
5. Click **“Open the backend”** when “Update finished” appears. **Only then does the shop open again.** You arrive in the new backend at the migration report. Sign in with your usual user. Continue with [section 8](#8-checks-after-the-migration).

## 7. Migrating on the console

For everyone with SSH access. Work as the user who owns the files, and in the directory of the shop. Write down the PHP version of the domain beforehand: you need it for the way back, and the console does not know it.

```bash
php nuevo5-umstieg.php pruefen     # changes nothing
php nuevo5-umstieg.php umstieg     # backs up, migrates, compares the figures
```

The assistant runs with the old PHP version. For the updater, it looks for PHP 8.3 or later by itself; if it finds none, you give the path: `--php=/usr/bin/php8.4`. You switch the **PHP of the domain** afterwards at your hosting provider. Until then, the shop shows only an error message.

| Option | Effect |
|---|---|
| `--abschalten=A,B` | switch off further plugins |
| `--behalten=A,B` | do not switch off these plugins, even if they do not fit |
| `--mit-medien` | also back up `media/` and `files/` |
| `--ja` | do not ask for confirmation |

All commands: `php nuevo5-umstieg.php hilfe`. After an interruption, run the same command again.

## 8. Checks after the migration

The **migration report** in the new backend (`https://dein-shop.de/admin/migration-report`, also through the search with Ctrl+K) tells you:

- whether every shop can be reached and its theme is compiled,
- whether items, a shipping method and a payment method for ordering are there,
- whether the figures are right: items, prices, customers, orders, media, settings, SEO addresses before and after,
- which plugins were switched off and why,
- which core files were changed and what is still open.

The report cannot do this for you:

- **Test order** with every payment method through to the end, including the order email.
- Look at the **home page, category, item, search and customer account** in the browser and on a mobile phone, especially if you have your own theme.
- Switch **plugins** on again only one at a time and only in a suitable version, and place a test order after each one.
- Switch **cron jobs** and connected programs on again. If the cron job calls PHP with a fixed version, e.g. `php8.2 bin/console …`, change it to the new one.

**Feedback,** if you like: tell us how it went, ideally before cleaning up ([section 13](#giving-feedback)).

**Clean up** when everything works: open `nuevo5-umstieg.php` once more and click “Assistent und Paket löschen” (delete assistant and package) (console: `php nuevo5-umstieg.php aufraeumen`). Before that, download the backup from `files/backup/nuevo5-umstieg-…`. It contains customer data: delete it on the server as soon as you are sure that you do not want to go back.

### What changes with nuevo5

You need the following points only if they apply to your shop.

- **Users and roles:** Every function of the backend now requires a right of the module it belongs to. Sign in with one user of each role without administrator rights, go through the daily tasks and add missing rights in the user administration. Only roles that already have a right for items, the item overview or categories may open Product Streams and properties; anyone else who needs them, for example for shopping worlds, gets `productstream` or `property` by hand. Exporting lists of customers, orders and cancelled orders is a separate right (`customer`, `order` or `canceledorder` `export`): roles that were allowed to read them so far have it; take it away from those who should only look things up. Details: [`STICHPUNKTE.md`](./STICHPUNKTE.md#rechte-im-klassischen-backend) (in German).
- **Time of the database:** If your database used a different time zone from PHP (often universal time), the time and day of new entries now match PHP. Old entries stay as they are, usually one or two hours early. Details: [system requirements](../SYSTEMANFORDERUNGEN.en.md#database). If both had the same time zone, nothing changes.
- **Shopping worlds:** Existing shopping worlds look the same as before; you edit them in the new backend under “Marketing” → “Shopping worlds”. The classic module can still be reached from there through “Open in classic backend”. You set up shopping worlds that fill themselves with items only in the new backend. Your own themes with a template in `widgets/emotion/` that does not extend `index.tpl` need one more block for this: [`STICHPUNKTE.md`](./STICHPUNKTE.md#einkaufswelten-freie-flaechen) (in German).
- **Email templates:** Variables, modifiers, blocks, `{include}` and everything that plugins register are allowed in them. The shop does not send a template with a blocked command. Open the system check in the new backend and start “Commands in e-mail templates”; it names every affected template, including those of plugins; “Commands in documents, newsletters and exports” checks the other templates. Details: [Email templates](../backend/mail-templates.md#erlaubte-befehle) (in German). The same rules apply to newsletters, text modules of the documents, product exports and SEO templates: create one document and one export, look at a newsletter preview and rebuild the SEO index.
- **Customer data in email templates:** The HTML part of the supplied templates outputs names, addresses and other details of customers as plain text. The updater adds this only in templates whose HTML part is still as delivered. Your own templates stay unchanged; the system check “Customer data in e-mail templates” names them. Add `|escape` there, e.g. `{$sUser.billing_lastname|escape}`. Details: [Customer details](../backend/mail-templates.md#angaben-von-kunden) (in German).
- **Texts on shop pages:** Notes on countries, descriptions of payment methods, code elements in shopping worlds, the setting “Template for essential characteristics” and snippets can contain commands and follow the same rules. A page does not fail because of this: it appears without the blocked command. The system check “Commands in texts of the shop pages” names every place. If your shop needs a command, for example `{action}` in a code element, you allow it in `config.php`: `'template_security' => ['storefront_tags' => ['action']]`, then clear the cache. `'storefront_rules' => false` switches off the rules for these texts. Details: [Texts on shop pages](../backend/mail-templates.md#texte-auf-shopseiten) (in German).
- **Responses of forms:** Unsubscribing from the newsletter and the “available again” notification give the same response for every address. Anyone who registers for an item a second time gets the confirmation email again, but no second entry. Your own themes need no change.
- **Newsletter in the browser:** Links to view the newsletter in the browser no longer open in newsletters that were sent before the migration. New newsletters contain the new link.
- **Cache:** After every update, clear the whole cache once, including a Varnish in front of the shop. Pages from the cache of an older version do not match the customer groups of the new one. Open the system check only after that.
- **System check:** Open it in the new backend and start the checks that run at the push of a button: “Commands in e-mail templates”, “Commands in documents, newsletters and exports”, “Commands in texts of the shop pages” and “Customer data in e-mail templates”. “Stored passwords” and “Protection of the access data” run automatically.
- **REST API:** `/api/users` returns the master data of the users, no sign-in data (`apiKey`, `sessionId`, `password`, `encoder`); you can set them. `DELETE /api/shops/{id}` rejects the default shop, active shops and shops in use with status 409. Switch off an active shop beforehand with `PUT` and `{"active": false}`. Further changes for connected programs:
  - The API user needs the rights of the module that edits the same data in the backend, e.g. `customer` for addresses, `performance` for the cache, `article` for variants and `config` for changing countries, customer groups and shops. Every API user may read master data such as countries, manufacturers and media. Translations need the right for the translated data. Users with an administrator role are not affected.
  - Customers, including those in orders, are returned without sign-in data; the fields can be set as before.
  - Orders always return an empty `temporaryId`; filters and sortings by it are rejected with status 400. The field can be set when creating an order.
  - The details of an order contain the own SQL of the shipping method (`bindSql`, `calculationSql` in `dispatch`) only with the right `shipping` / `sql_rule`, otherwise `null`.
  - Sign-in: Basic (user name and API key) works as before. Digest stays switched on if your shop already has a user with an API key at the time of the migration, otherwise it is off. Basic over HTTPS is recommended: if all connected programs can use it, switch Digest off (new backend, Settings > Backend > “Allow Digest sign-in to the REST API”).
  - `filter` and `sort` must be lists, otherwise the shop responds with status 400. Responses to batch calls no longer contain a `trace`.
- **Shopping worlds through the widget:** The address `/widgets/emotion/index` no longer delivers inactive and expired shopping worlds either. The preview in the backend still shows them.
- **SVG files:** When files are uploaded (media manager and REST API), the shop rejects faulty SVG files. Existing files stay unchanged.
- **REST API, configurator:** If the key `groups` is missing in `configuratorSet` when an item is updated, groups and options are kept; Shopware 5.7.20 removed them. To remove them, send an empty list: `"groups": []`.
- **Filters for free text fields:** Two filters on the same field now both appear. Internally, the first is still called `product_attribute_<field>`, the second `product_attribute_<field>_2`. This matters only for plugins that look for filters by this name.
- **Order email:** Addresses including their free text fields appear in it as plain text; HTML tags from free text fields are dropped.
- **CSV files:** In the exports of analyses, partner statistics and voucher codes, a text starts with an apostrophe if its first character is `=`, `+`, `-` or `@`. Numbers are unchanged.
- **Cookies before the visitor's decision:** If the shop sets cookies only after permission according to “Cookie notice mode”, this now also applies when the HTTP cache is switched off, for example to the wish list (`sUniqueID`) and the partner programme (`partner`). Without consent, a guest therefore does not find their wish list again. With the HTTP cache switched on, this was already the case for individually selectable cookies; if the visitor allows all cookies at once, it is new in both cases. A plugin that sets its own cookies registers them through `CookieCollector_Collect_Cookies`, as in Shopware 5.6 and 5.7; for individually selectable cookies with the HTTP cache, this was already necessary. If the shop is to set cookies without consent, choose “Show hint only” there.
- **Number ranges in the classic backend:** Saving changes the number only if you have changed it yourself. If the shop has assigned a number in the meantime, the form shows the current one. If a smaller number would cause numbers to be assigned a second time, the shop requires a confirmation; if there are documents with higher numbers, it rejects the smaller number. Number ranges of the shop and of the document types cannot be renamed or deleted. Your own programs that call `backend/config/saveValues` can raise a number; to lower it, they also send `numberLoaded` (the number read) and `confirmed`.
- **Deleting in the classic backend:** Countries, country areas, currencies, languages, units, price groups and manufacturers that are still in use are kept; a message gives the reason. Under “Cancelled orders”, only cancelled orders without documents can be deleted.
- **Further changes in the classic backend:** A copied shopping world is always inactive. For blog comments, the module changes only the approval and the shop, not the text. Newsletter recipients need a valid address and appear only once per group. Remnants of deleted shops under “Shipping costs” are hidden instead of deleted; the new backend shows them.
- **Classic backend with your own extensions:** Table columns without a `renderer` and fields of the type `displayfield` output plain text. They show HTML only with `allowHtml: true`, for columns together with a `renderer`. Selection fields without their own `tpl` also show their entries as plain text. Names in trees (`treecolumn`) are also plain text, except with `allowHtml: true`. Messages, window and group titles, help texts and names of free text fields may still contain formatting and links, but no scripts and no attributes such as `onclick`.
- **Your own `.htaccess`:** The updater replaces the section between `# BEGIN Shopware` and `# END Shopware`. Everything above or below it stays. Enter your own lines inside it (e.g. `RewriteBase`) again; the migration check names them, and the old file is in the backup. If the two markers are missing, the updater changes nothing: then copy the new lines from `.htaccess.dist`, most recently the rule for `files/update` and `files/backup`. For nginx, the same applies in your configuration. Both templates send `X-Content-Type-Options: nosniff`: the browser accepts scripts and stylesheets only with a matching MIME type. `.htaccess.dist` sets it for the usual file types; a plugin that delivers scripts of its own through PHP has to send it itself.
- **Documents:** create a sample invoice and look at it (documents are now created with Dompdf). If images are missing that are on an **external host** (e.g. media on S3 or a CDN, a logo with an external address): for security reasons, nuevo5 loads them only once the host has been allowed in `config.php`, e.g. `'pdf' => ['allowedRemoteHosts' => ['medien.example']]` (only the host name, without `https://` and path). Images from your own shop need no entry. Details: [`STICHPUNKTE.md`](./STICHPUNKTE.md#pdf-belege-mit-dompdf) (in German).
- **Plugins:** reactivate previously deactivated plugins only one at a time, if there is a suitable version, and check the storefront and ordering after each plugin.
- **Functions of plugins without a right of their own:** The system check in the new backend names functions of active plugins for which there is no right. The shop does not change anything about how the plugins behave.
- **Connected programs (REST API), files:** The shop loads images, media and downloads that a program sends as an address from the internet (port 80, 443 or above 1023) and from the folder `media` of the shop. If they are somewhere else, for example on a server in your own network, in another folder of the server or on an FTP server, enter the source in `config.php` and then clear the cache:

  ```php
  'nuevo5_api_files' => [
      'internal_hosts' => ['erp.example:80'],          // name and port as in the address
      'directories' => ['/pfad/zum/shop/media', '/pfad/zum/import'],
      'ftp_hosts' => ['ftp.example'],
  ],
  ```

  This also applies if the name of your own shop leads to an internal address on the server, and to plugins that offer interfaces based on the resources of the shop. Plugins' own resources, the command line and the backend are not affected. Without an entry, the interface responds with `400` and names the setting. As an ESD file, it accepts the same file types as the backend.
- **Connected programs (REST API), content types:** Entries of your own content types (`/api/Custom…`) now require the rights of the content type, as in the backend. Give the role of the API user the rights to read, create, edit or delete. Roles with full access already have them.
- **Classic backend with your own extensions, calls:** Like other actions that change something, `Order/createDocument` requires the CSRF token; only the preview (`preview=1`) does not. A plugin that creates documents through a simple link appends it (`__csrf_token`, in Ext JS `Ext.CSRFService.getToken()`) or calls the action with `Ext.Ajax`. Like plugins, themes are now uploaded only on the page of the new backend. For the variables of the last email, `Mail/getMails` and `Mail/getMailVariables` return only the names.
- **Withdrawal function:** At the bottom of every page there is now the button “Withdraw from contract” (“Vertrag widerrufen” in the German shop; required by law since 19 June 2026, section 356a of the German Civil Code, BGB). Send a test withdrawal with your own email address and check whether the acknowledgement of receipt arrives. In the withdrawal policy, add the sentence “Sie können Ihr Widerrufsrecht auch online unter … ausüben …” (you can also exercise your right of withdrawal online at …) with the address `/withdrawal` of your shop. Only pure B2B shops switch the function off (Basic settings > Frontend > Checkout). Details: [`STICHPUNKTE.md`](./STICHPUNKTE.md#widerrufsfunktion) (in German).
- **Stored passwords:** The updater encrypts the SMTP password and puts the key into `config_secrets.php` next to `config.php`. Back up this file separately from the database and send a test email. If a script of your own reads the password directly from `s_core_config_values`, change it to `Shopware()->Config()` or switch off the encryption: `php bin/console nuevo5:secrets:decrypt`, or already before the migration `'nuevo5_secrets' => ['enabled' => false]` in `config.php`. Settings of plugins stay as they are. Several web servers, containers, moving to another server: [`gespeicherte-kennwoerter.md`](./gespeicherte-kennwoerter.md) (in German).
- **Proxy or load balancer in front of the shop:** The address of the proxy must be listed below `trustedproxies` in `config.php`, for example `'trustedproxies' => ['127.0.0.1']`. It is best to enter it before the migration. This now also applies to `X-Forwarded-Host` and the encryption derived from it. Without the entry, links can start with `http://`; the assistant warns you about it in the browser when it checks the shop, and after the migration the system check does. On the console, a proxy cannot be recognised. If the web server already puts the address of the visitors in place (for example nginx with `realip`) and host and HTTPS are right, no entry is needed. If `trustedproxies` is already there, nothing changes in this respect. Without a setting of your own, the shop now reads only the headers `X-Forwarded-For`, `-Host`, `-Proto` and `-Port`, no longer `Forwarded` and `X-Forwarded-Prefix`. If your proxy sends only `Forwarded`, enter next to `trustedproxies`: `'trustedheaderset' => \Symfony\Component\HttpFoundation\Request::HEADER_FORWARDED`. Otherwise links lead to `http://`, and all visitors have the address of the proxy. A value of your own for `trustedheaderset` stays valid. If it is `-1`, remove the entry; the system check points it out.
- **Customer login:** Passwords stay valid. Only a few with special character sequences, for example `<a…=` or `<%20`, are read differently by the newer input filter. Affected customers set a new password with “Forgot password”. Passwords made of letters and digits only are not affected.
- **Logs:** check `var/log/` for new error messages.
- **System info:** Backend > Configuration > System info shows the system requirements.
- **Maintenance mode:** The migration opens the shop again by itself. If you set it to maintenance mode beforehand under “Basic settings”, switch that off there.

> [!NOTE]
> **Reinstalling over an existing shop:** The installation starts only in a folder without a configured shop. To do this, delete `recovery/install/data/install.lock` and `config.php`, and `config_production.php` if it exists. The database is not touched; choose an empty one in the installer.
- **Backups after the migration:** `config_secrets.php` (next to `config.php`) is part of them, but keep it in a different place from the database. Without it, the stored passwords of a database backup are lost ([Stored passwords](./gespeicherte-kennwoerter.md#sicherung), in German).

## 9. Back to the old state

The way back is available from the moment the backup is complete: during the migration, in the middle of the updater and also afterwards, as long as the backup is there.

> [!IMPORTANT]
> Everything that has happened in the shop since the backup is lost, including new orders. Write them down beforehand.
>
> The **number ranges** also jump back to the state of the backup. To make sure that no order, invoice or customer number is assigned twice, afterwards set them above the last assigned number under Configuration › Basic settings › Shop settings › Number ranges.

**In the browser:**

1. Open `https://dein-shop.de/nuevo5-umstieg.php`. If you have already deleted the assistant, upload it again.
2. Click “Zurück zum alten Stand …” (back to the old state) and confirm. The assistant first reads the whole backup. If it is damaged, the assistant says so and changes nothing. After that, the shop shows the maintenance page again.
3. Wait until “Der alte Stand ist zurück” (the old state is back) appears.
4. At your hosting provider, set PHP back to the old version; the assistant names it. Then “Noch einmal prüfen” (check again) and “Shop öffnen” (open shop).

**On the console:** `php nuevo5-umstieg.php zurueck`, then set the PHP of the domain back to the version you wrote down.

If your browser still shows images of nuevo5 afterwards, such as the logo, it has stored them. Reload the page with Ctrl+F5 (Mac: Cmd+Shift+R).

The assistant removes files that nuevo5 brought with it. Your own files that were added after the backup stay in place, and so do new images and the PDF documents of the lost orders in `files/documents`. Keep these documents.

If the backup is not complete yet, there is nothing to restore: “Abbrechen und Shop wieder öffnen” (cancel and reopen shop) (console: `abbrechen`) is enough.

## 10. If something gets stuck

| What you see | What helps |
|---|---|
| The page of the assistant stops or shows an error 500, 503 or 504 | Open the address again without anything added, “Weitermachen” (continue). The assistant starts the last piece again. |
| “config.php lädt noch eine Datei des abgeschalteten Plugins …” (config.php still loads a file of the plugin that was switched off) | The plugin added itself to `config.php` and did not remove itself again. Copy the file to be safe, delete the line with `require` and the entry that names the class of the plugin, then “Weitermachen” (continue). |
| “Das ging nicht” (that did not work) with disk space | Free up space, then “Weitermachen” (continue) |
| “… kann nicht geschrieben werden” (… cannot be written) | The files belong to another user. Ask your hosting provider to correct the ownership of the shop directory. |
| “Die Sicherung … ist beschädigt” (the backup … is damaged) | The way back has not started, the shop stays as it is. If you have downloaded the backup, upload its folder to `files/backup` again and try once more. |
| The updater shows an error | Note down the error, open `nuevo5-umstieg.php`, click “Updater fortsetzen” (continue updater) and then “Updater öffnen” (open updater): it carries on, completed steps do not run twice. If the error comes back, take the way back and report it. |
| After the migration, the shop shows an error message about the PHP version | Switch the PHP of the domain |
| After the migration, the shop or the backend shows only an error | Usually the cause is a plugin that was not switched off. Open `nuevo5-umstieg.php` and “Alle Plugins abschalten” (switch off all plugins) (console: `plugins-aus`), then switch them on again one at a time in the backend. If that does not help, use “restart PHP” at your hosting provider ([background](./STICHPUNKTE.md#zwischenspeicher-nach-updates), in German) |
| The shop still shows the maintenance page although the updater has finished | Open `nuevo5-umstieg.php`, click “Updater fortsetzen” (continue updater), “Updater öffnen” (open updater) and “Open the backend” at the end; if the page stays, delete the folder `update-assets/` in the shop |
| “In diesem Shop läuft schon nuevo5” (this shop already runs nuevo5) | The migration is complete. You install new versions in the backend. |

## 11. New backend: where everything is

The new backend (`/admin/`) uses the same names as before. What has moved is what is needed every day or was too deeply nested. The search in the header (Ctrl+K) also finds every page by its previous name.

| New | Previously |
|---|---|
| Orders › All orders | Customers › Orders |
| Orders › Abandoned orders | Marketing › Analysis › Cancellation analysis |
| Orders › Payments (only with payment plugins) | Customers › Payments |
| Orders › Batch runs, DATEV export | new in nuevo5 |
| Items › Import/Export | Content › Import / export |
| Items › Manufacturer details (GPSR) | new in nuevo5 |
| Analytics › Overview, Statistics / charts, Email notification | Marketing › Analysis |
| Settings › Shops | Configuration › Basic settings |
| Settings › Maintenance runs | Configuration › Cache/performance |
| Settings › Adapt plugin, System check | new in nuevo5 |
| Settings › All settings | Configuration › Basic settings; also access tokens, free text field management and content types |
| Header, “Help” | “?” menu with online help, feedback, keyboard shortcuts and “About nuevo5” |
| Header, “Clear cache” | Configuration › Cache/performance › Clear shop cache |

Otherwise Customers, Content and Marketing are unchanged. Entries of plugins are where their previous main menu item is. A plugin with its own main menu item has its own area after “Settings”; if there are three or more such plugins, they are under “More”.

## 12. Without the assistant: everything by hand

Only necessary if the assistant cannot run in your environment. You need SSH.

**Check:** The migration check is also available separately: put [`tools/umstiegs-check/nuevo5-umstiegs-check.php`](../../tools/umstiegs-check/nuevo5-umstiegs-check.php) into the root directory of the shop, run `php nuevo5-umstiegs-check.php`, then delete it. It only reads and runs with PHP 7.4 to 8.5. Options: `--bericht=DATEI` (report to a file), `--rueckmeldung=DATEI` (feedback to a file, [Giving feedback](#giving-feedback)), `--json`, `--ohne-groesse` (do not measure the size of the shop files), `--shop=PFAD` (path of the shop). Exit code 0: possible, 1: possible with warnings, 2: not recommended.

**Switch off plugins that do not fit:** `php bin/console sw:plugin:deactivate NAME`.

**Close the shop:** in the backend under Configuration › Basic settings › System › Maintenance.

**Back up** the files and the database directly one after the other:

**Files:** the entire shop directory with all subfolders and hidden files (e.g. `.htaccess`), including `media/`, `files/` and `custom/`. Example by SSH, from the directory **above** the shop (`JJJJ-MM-TT` stands for the date, `NAME-DES-SHOP-VERZEICHNISSES` for the name of the shop directory):

```bash
tar -czf shop-dateien-JJJJ-MM-TT.tar.gz NAME-DES-SHOP-VERZEICHNISSES
```

**Database:** with the backup tool of your hosting provider or by SSH (access data from `config.php`; the password is asked for and not stored in the command line; `BENUTZER` stands for the user, `DATENBANKNAME` for the name of the database):

```bash
mysqldump --single-transaction --default-character-set=utf8mb4 -u BENUTZER -p DATENBANKNAME | gzip > shop-datenbank-JJJJ-MM-TT.sql.gz
```

**Verify the backup:**

- Both files are clearly larger than 0 bytes.
- The file archive can be read: `tar -tzf shop-dateien-JJJJ-MM-TT.tar.gz | head` shows file names.
- The database backup is complete: `zcat shop-datenbank-JJJJ-MM-TT.sql.gz | tail -n 1` ends with `-- Dump completed`.
- The safest way: restore the backup once into the test copy and open the shop there.
- **Keep a copy outside the server** (e.g. download it).
- Note down the **previous PHP version**. You need it for the way back.

**Migrate:**

1. Unpack the package and copy the content over the files of the shop. `config.php`, `media/`, `files/` and your plugins are not in the package and stay. The folder `update-assets/` makes sure that the shop stays closed.
2. Switch the PHP of the domain to 8.3, 8.4 or 8.5.
3. Start the updater: `php8.4 recovery/update/index.php` (without any further option; press Enter to start) or in the browser `https://dein-shop.de/recovery/update/`. The access code for it is in `update-assets/access-code.php`.
4. Delete the folder `update-assets/`, then run `php8.4 bin/console sw:cache:clear` and `php8.4 bin/console sw:theme:cache:generate`.
5. Switch off maintenance mode.

**Back:** Set PHP back, rename the shop directory and unpack the file backup again (do not copy it over the top, otherwise files of nuevo5 are left behind). Empty the database or use a new one, then restore the backup: `zcat shop-datenbank-JJJJ-MM-TT.sql.gz | mysql -u BENUTZER -p DATENBANKNAME`. Finally, clear the cache.

## 13. Help

- Questions and problems: [GitHub Discussions](https://github.com/HQ-GmbH/nuevo5/discussions) or issues of this project, as described in the [`README.md`](../../README.md). The result of the check is helpful. **Never pass on the folder with the backup or the file with the access code.**
- **Do not send any access data, customer data or other personal data.** The check does not output the database password; check the output before sharing it anyway (paths, shop names, plugin names).
- Do not report security vulnerabilities publicly, but as described in [`SECURITY.md`](../../SECURITY.md).

### Giving feedback

Voluntary: you can tell us whether the migration worked, where there was a problem or why you cannot get any further. The assistant and the migration check create a short file for this. **They send nothing.**

| Where | How it works |
|---|---|
| Assistant in the browser | Click “Rückmeldung ansehen” (view feedback): after the migration, after the way back, if there are obstacles in the check, if something does not work along the way and on the page “Bereit für nuevo5” (ready for nuevo5). Enter texts, look at the preview, “Datei herunterladen” (download file). |
| Assistant on the console | `php nuevo5-umstieg.php rueckmeldung` shows the content, with `--datei=../nuevo5-rueckmeldung.json` it also saves it. |
| Migration check | `php nuevo5-umstiegs-check.php --rueckmeldung=../nuevo5-rueckmeldung.json` saves the file and shows it. |

- **It contains:** versions of Shopware, PHP, database and nuevo5, how far the migration has got, known plugins with version and result, the number of changed core files, warnings and obstacles as short identifiers.
- **It does not contain:** name and address of the shop, paths, access data, customers, orders and revenue. Plugins that are not generally known are called “eigenes Plugin 1” (own plugin 1), “eigenes Plugin 2” and so on.
- **Changing it:** The file is text. You can open it in a text editor, delete details and write something in `problem` and `erfolg` (success). There, you write a line break as `\n` and a quotation mark as `\"`. In the browser, the assistant does this for you.
- **Your texts** go into the file exactly as you write them. Do not write any access data, customer data, names or addresses in them, and check copied error messages for these.
- **Submitting it:** by hand through the form on nuevo5.de, as soon as it is offered there. Until then, keep the file. You only need to give an email address if you would like a reply.

All fields: [file format](../umstieg-rueckmeldung.md) (in German).

---
