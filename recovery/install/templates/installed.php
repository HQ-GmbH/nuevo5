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
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>nuevo5</title>
    <style>
        :root { color-scheme: light dark; }
        body { max-width: 40rem; margin: 10vh auto; padding: 0 1rem; font: 1rem/1.5 system-ui, sans-serif; }
        code { overflow-wrap: anywhere; }
    </style>
</head>
<body>
    <main>
        <h1>Der Shop ist schon installiert</h1>
        <ul>
            <li>Läuft gerade ein Update, öffne <code>recovery/update/</code>.</li>
            <li>Leitet der Shop hierher um, lege die Datei <code>recovery/install/data/install.lock</code> an.</li>
            <li>Möchtest du den Shop neu installieren, lösche die Dateien <code>recovery/install/data/install.lock</code> und <code>config.php</code>, falls vorhanden auch <code>config_production.php</code>.</li>
        </ul>
        <div lang="en">
            <h2>The shop is already installed</h2>
            <ul>
                <li>If an update is in progress, open <code>recovery/update/</code>.</li>
                <li>If the shop redirects to this page, create the file <code>recovery/install/data/install.lock</code>.</li>
                <li>If you want to install the shop again, delete the files <code>recovery/install/data/install.lock</code> and <code>config.php</code>, and <code>config_production.php</code> if it exists.</li>
            </ul>
        </div>
    </main>
</body>
</html>
