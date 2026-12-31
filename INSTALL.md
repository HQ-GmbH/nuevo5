<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# nuevo5 einrichten / Setting up nuevo5

## Deutsch

- **Neuer Shop** (Paket mit `-installation` im Namen): in ein leeres Verzeichnis entpacken, auch die versteckte Datei `.htaccess`. Leere Datenbank anlegen. Dann im Browser `https://<deine-domain>/recovery/install/` öffnen oder auf der Konsole `php recovery/install/index.php` aufrufen.
- **Umstieg von Shopware 5.7.20:** Paket ohne `-installation` nehmen und **nicht** entpacken. [Anleitung](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/handbuch/umstieg-von-shopware-5.md)
- **Update:** Dateien und Datenbank sichern, das Paket ohne `-installation` über die Dateien des Shops entpacken. Dann `https://<deine-domain>/recovery/update/` öffnen oder auf der Konsole `php recovery/update/index.php` aufrufen. Zugangscode: `update-assets/access-code.php`.

[Testversion: Installation, erste Schritte, bekannte Lücken](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.md) · [Systemanforderungen](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/SYSTEMANFORDERUNGEN.md) · [Lizenz](./license.txt)

## English

- **New shop** (package with `-installation` in its name): unpack it into an empty directory, including the hidden file `.htaccess`. Create an empty database. Then open `https://<your-domain>/recovery/install/` in the browser or run `php recovery/install/index.php` on the console.
- **Migration from Shopware 5.7.20:** take the package without `-installation` and do **not** unpack it. [Guide](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/handbuch/umstieg-von-shopware-5.en.md)
- **Update:** back up files and database, unpack the package without `-installation` over the files of the shop. Then open `https://<your-domain>/recovery/update/` or run `php recovery/update/index.php` on the console. Access code: `update-assets/access-code.php`.

[Test version: installation, first steps, known gaps](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md) · [System requirements](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/SYSTEMANFORDERUNGEN.en.md) · [Licence](./license.txt)
