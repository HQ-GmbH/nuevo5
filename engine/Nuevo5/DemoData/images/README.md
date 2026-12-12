<!--
nuevo5 – modified version of Shopware 5
Copyright (c) 2026 HQ GmbH and contributors
SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->

# Bilder der nuevo5-Demodaten

Alle Bilder in diesem Verzeichnis hat das nuevo5-Projekt selbst erzeugt, mit dem Generator
[`build/demodata/generate-images.php`](../../../../build/demodata/generate-images.php) (PHP-GD, nur geometrische
Formen; keine Schriften, keine Texte, keine Logos, keine fremden Vorlagen). Sie stehen unter derselben Lizenz wie die
übrigen eigenen Dateien des Projekts (`AGPL-3.0-only` mit der nuevo5-Plugin-Erlaubnis, SPDX
`LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception`, siehe
[`LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`](../../../../LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt)
und `license.txt`).

Neu erzeugen (Ausgabe ist deterministisch):

```bash
php build/demodata/generate-images.php
```

Verwendet werden die Bilder vom Befehl `bin/console nuevo5:demodata:install` (Katalog: `../catalog.php`).
