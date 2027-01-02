<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Test version 1.0.0-beta

*German version: [BETA.md](./BETA.md)*

As of 2 January 2027 · The files are listed under [Releases](https://github.com/HQ-GmbH/nuevo5/releases) once the test version is published.

> [!WARNING]
> **For testing only, not for live shops.** The beta may contain bugs that affect orders, prices or data. Use it only in a test environment without real customers and without real payments.

## What the beta is for

You can try nuevo5 before version 1.0 is published and tell us what does not work. Three things help us most:

1. install nuevo5 from scratch and set up a shop,
2. migrate a **copy** of your shop from Shopware 5.7.20,
3. do the work you do every day in the new backend.

After that come further test versions (`1.0.0-beta.2` …), the release candidate (`1.0.0-rc.1`) and version `1.0.0`. There is no commitment regarding dates, scope or support.

## Requirements

- PHP 8.3, 8.4 or 8.5, recommended 8.4
- MySQL 8.0 or later or MariaDB 10.6 or later, recommended MySQL 8.4 or MariaDB 10.11
- a separate subdomain with its own directory and its own empty database, protected with a password

All details: [System requirements](./SYSTEMANFORDERUNGEN.en.md).

## Which file for what

| File | Purpose |
|---|---|
| `nuevo5-1.0.0-beta.1-installation.zip` | new shop |
| `nuevo5-1.0.0-beta.1.zip` | migration from Shopware 5.7.20 and update of an older test version |
| `nuevo5-umstieg.php` | migration assistant |
| `nuevo5-umstiegs-check.php` | only the check beforehand, for the console |
| `update.json` | details of the package that the shop reads for an update in the backend |
| `nuevo5-1.0.0-beta.1.sha256` | checksums |
| `nuevo5-1.0.0-beta.1.audit.json` | proof of the check for known vulnerabilities, not needed for the installation |
| `composer.cdx.json` | bill of materials of the PHP libraries included (CycloneDX), not needed for the installation |
| `THIRD-PARTY-LICENSES.txt` | licence texts of these libraries, not needed for the installation |

Download the files only from the [project's releases on GitHub](https://github.com/HQ-GmbH/nuevo5/releases); a beta is marked there as a pre-release. The checksum shows you whether a file is complete and unchanged. Put the `.sha256` file into the same folder:

- Linux: `sha256sum -c --ignore-missing nuevo5-1.0.0-beta.1.sha256`
- macOS: `shasum -a 256 -c --ignore-missing nuevo5-1.0.0-beta.1.sha256`
- Windows: `certutil -hashfile nuevo5-1.0.0-beta.1.zip SHA256` and compare the result with the line in the `.sha256` file

## New installation

1. Create an empty database and unpack the package `…-installation.zip` into the empty directory of the subdomain, including the hidden file `.htaccess`. With nginx, use the template `nginx.conf.dist` from the package instead.
2. Open `https://test.dein-shop.de/recovery/install/` in the browser and follow the steps.
3. After that, `/admin/` opens the new backend and `/backend/` the classic one.

On the console, in the directory of the shop:

*MIT-0: our own example code, free to copy (`LICENSES/MIT-0.txt`).*

```bash
php recovery/install/index.php
```

The installer asks for what it needs. It does not suggest a shop name, email addresses, a user name or a password. You choose a database or let the installer create it if the user may do so. If the installer cannot reach the shop at the given address, it says so and asks whether to go on; this is no problem if the web server is not set up yet. With `--no-interaction` all details must be given as options, otherwise it stops before it changes anything; `php recovery/install/index.php --help` lists all options.

## First steps

1. Log in to the new backend (`/admin/`). The checklist there shows what is still missing: address, payment, shipping, legal texts.
2. Set up the cron jobs: `php bin/console sw:cron:run`, every minute, as the user of the shop. Without them, mass editing, imports and exports of products come to a halt, for example.
3. Sample products, if you want them for trying things out: on the page “Setup” in the new backend or with `php bin/console nuevo5:demodata:install`. Both can remove them again, the console with `--remove`. What you have changed or use yourself stays.

If you have chosen English as the language of the shop, some of the supplied texts are still German, such as shop pages and sample data. Check them before use.

## Testing the migration with a copy

**Never** migrate your live shop. Create a copy and follow the guide [Migration from Shopware 5](./handbuch/umstieg-von-shopware-5.en.md). Section 3 shows how to create the copy so that it does not send any mail to real customers and does not work with the database of the live shop.

**Way back:** The assistant backs up files and database before it changes anything, and restores the old state if you want ([section 9](./handbuch/umstieg-von-shopware-5.en.md#9-back-to-the-old-state)). Try that too.

Test payments only with a test account from the provider.

## Installing a new test version

Install every new version in a copy of the shop first and check it there, then do the same in the shop. Back up files and database before, every time.

**In the backend:** Switch on the updates on the page “Updates”. The shop then looks at the releases on GitHub once a day and shows new versions on the start page. The [cron jobs](#first-steps) must be running for this; otherwise you search on the page yourself. Click the message and follow the steps. GitHub sees the IP address of your server.

**By hand:** Unpack the package without `-installation` in its name over the files of the shop, open `/recovery/update/` and follow the steps (on the console: `php recovery/update/index.php`). The access code that the page asks for is in the file `update-assets/access-code.php`. At the end, delete the folder `update-assets`. The only way back to an older test version is your backup: empty the directory and the database and restore both completely. Unpacking an older package over the shop is not enough.

The running version is shown in the new backend on the page “Updates” and in the system info under “Versions”, and in the classic backend under “?” › “About nuevo5”. You will also see 5.7.20 there: this is the version nuevo5 is based on. Plugins check this number.

## What is still missing or not finished

According to the [roadmap](./ROADMAP.md) (in German) and the [feature list](../FEATURELISTE.md) (in German), as of 2 January 2027:

- **nuevo5 Store:** not included yet. You install plugins as a ZIP file.
- **New backend:** You open settings of plugins with their own Ext JS code (e.g. buttons) in the classic backend; the new backend links to it there.
- **Plugins for Shopware 5:** Many have to be adapted first. The tool “Adapt plugin” helps with this; it cannot change encrypted plugins.
- **Migration:** tested with trial shops. The trial with a large real shop and on ordinary shared hosting is still to come.
- **Product exports:** The extension of the templates for Google Shopping and price comparison sites will come later.
- **DATEV export:** available, but still in progress. Check the results with your tax adviser.
- **Vouchers:** Discount promotions with a code are included. Gift vouchers as a means of payment, where the remaining balance stays on the code, will follow after the beta and before release 1.0.
- **Accessibility and search engines:** Much has been implemented; checks by hand and with real shop data are still under way.
- **Updates through the backend:** off until you switch them on on the page “Updates”. You can still install new versions by hand, the page explains the steps. A shop with a test version is offered further test versions and the finished version there, after that only finished versions. A shop with a finished version is offered test versions only if you switch on “Offer pre-releases as well”.
- **Security:** Known issues in bundled libraries are listed in [`SECURITY.md`](../SECURITY.md) (in German), section 7.1.

## Reporting bugs

1. Look in the [issues](https://github.com/HQ-GmbH/nuevo5/issues) to see whether the bug is already known.
2. If not, create a new issue with the form “Fehlerbericht / Bug report”. State the version of nuevo5, PHP and the database, the active plugins and the steps that lead to the bug.
3. **No credentials and no customer data** in text, logs and screenshots: no passwords or keys, no names, addresses, email addresses or orders of real customers. Issues are public.
4. **Never report security vulnerabilities as an issue**. Report them privately, as described in [`SECURITY.md`](../SECURITY.md) (in German, English summary at the end).

Questions belong in the [Discussions](https://github.com/HQ-GmbH/nuevo5/discussions).

## Telling us how the migration went

On request, the assistant and the migration check create a short file with versions, results for the plugins, warnings and obstacles, without the name and address of the shop, paths, credentials, customer data or order data ([file format](./umstieg-rueckmeldung.md), in German). They send nothing. You see beforehand what is in the file, can change it, and submit it by hand through the form on nuevo5.de once it is offered there. This is voluntary. How to do it: [Giving feedback](./handbuch/umstieg-von-shopware-5.en.md#giving-feedback). Successes help us too.
