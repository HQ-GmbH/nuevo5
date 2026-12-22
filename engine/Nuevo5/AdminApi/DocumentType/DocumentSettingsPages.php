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

namespace Nuevo5\AdminApi\DocumentType;

use Nuevo5\AdminApi\Settings\SettingsPage;
use Nuevo5\AdminApi\Settings\SettingsPageProvider;

/**
 * Documents in the settings tree, instead of the mask of the classic backend.
 */
final class DocumentSettingsPages implements SettingsPageProvider
{
    public function pages(): iterable
    {
        yield new SettingsPage(
            'Document',
            ['de' => 'PDF-Belege', 'en' => 'PDF documents'],
            ['de' => 'Aussehen von Rechnung, Lieferschein, Gutschrift und Storno: Logo, Absender, Fußzeile, Ränder.', 'en' => 'What invoice, delivery note, credit and cancellation look like: logo, sender, footer, margins.'],
            'Base',
            ['de' => 'Rechnung Lieferschein Gutschrift Stornorechnung Beleg Belegerstellung Briefkopf Logo Bankverbindung Steuernummer Dokumente', 'en' => 'invoice delivery note credit cancellation document letterhead logo bank account tax number'],
            [['config', 'read']]
        );
    }
}
